<?php

namespace App\Services;

use App\Enums\PersonalCollectionOperation;
use App\Models\CollectibleCopy;
use App\Models\CollectibleCopyImage;
use App\Models\Stamp;
use App\Models\StampCopy;
use App\Models\StampCopyImage;
use App\Models\StampImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class ImageManagementService
{
    public function __construct(
        private readonly PersonalCollectionChangeHistoryService $historyService
    ) {}

    /**
     * Geef de centrale validatieregels voor afbeeldingen terug.
     *
     * @return array<string, array<int, string>>
     */
    public function validationRules(
        bool $imageRequired = true,
        bool $typeRequired = true
    ): array {
        return [
            'image' => [
                $imageRequired ? 'required' : 'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'image_type' => [
                $typeRequired ? 'required' : 'required_with:image',
                'nullable',
                'in:front,back,detail',
            ],
            'alt_text' => [
                'nullable',
                'string',
                'max:255',
            ],
        ];
    }

    /**
     * Bepaal de opslagdisk voor een afbeelding.
     */
    public function disk(
        Stamp|StampCopy|CollectibleCopy $owner
    ): string {
        return $owner instanceof Stamp
            ? 'public'
            : 'personal-images';
    }

    /**
     * Bepaal de opslagmap voor een afbeelding.
     */
    public function directory(
        Stamp|StampCopy|CollectibleCopy $owner
    ): string {
        if ($owner instanceof Stamp) {
            $owner->loadMissing('country');

            return 'stamps/'
                .$owner->country->slug.'/'
                .$owner->issue_year;
        }

        if ($owner instanceof StampCopy) {
            $owner->loadMissing('stamp.country');

            return 'stamp-copies/'
                .$owner->stamp->country->slug.'/'
                .$owner->stamp->issue_year.'/'
                .$owner->id;
        }

        $owner->loadMissing('collectible.country');

        return 'collectible-copies/'
            .$owner->collectible->country->slug.'/'
            .$owner->collectible->issue_year.'/'
            .$owner->id;
    }

    /**
     * Sla een afbeeldingsbestand op.
     */
    public function storeFile(
        UploadedFile $file,
        Stamp|StampCopy|CollectibleCopy $owner
    ): string {
        $path = $file->store(
            $this->directory($owner),
            $this->disk($owner)
        );

        if ($path === false) {
            throw ValidationException::withMessages([
                'image' => __(
                    'De afbeelding kon niet worden opgeslagen. Probeer het opnieuw.'
                ),
            ]);
        }

        return $path;
    }

    /**
     * Verwijder een afbeeldingsbestand op een veilige manier.
     */
    public function deleteFile(
        string $path,
        string $diskName = 'public'
    ): void {
        try {
            $disk = Storage::disk($diskName);

            if (! $disk->exists($path)) {
                return;
            }

            if (! $disk->delete($path)) {
                Log::warning(
                    'Afbeeldingsbestand kon niet worden verwijderd.',
                    ['path' => $path]
                );
            }
        } catch (Throwable $exception) {
            Log::error(
                'Fout bij het verwijderen van een afbeeldingsbestand.',
                [
                    'path' => $path,
                    'exception' => $exception->getMessage(),
                ]
            );
        }
    }

    /**
     * Verwijder een afbeeldingsbestand na een succesvolle transactie.
     */
    public function deleteFileAfterCommit(
        string $path,
        string $diskName = 'public'
    ): void {
        DB::afterCommit(function () use ($path, $diskName): void {
            $this->deleteFile($path, $diskName);
        });
    }

    /**
     * Registreer een opgeslagen afbeelding bij het bijbehorende object.
     */
    public function createImage(
        Stamp|StampCopy|CollectibleCopy $owner,
        string $path,
        string $imageType,
        ?string $altText = null
    ): StampImage|StampCopyImage|CollectibleCopyImage {
        return $owner->images()->create([
            'path' => $path,
            'image_type' => $imageType,
            'alt_text' => $altText,
            'is_primary' => false,
        ]);
    }

    /**
     * Sla een afbeelding op en registreer deze bij het object.
     */
    public function uploadImage(
        Stamp|StampCopy|CollectibleCopy $owner,
        UploadedFile $file,
        string $imageType,
        ?string $altText = null
    ): StampImage|StampCopyImage|CollectibleCopyImage {
        $path = null;

        try {
            return DB::transaction(function () use (
                $owner,
                $file,
                $imageType,
                $altText,
                &$path
            ): StampImage|StampCopyImage|CollectibleCopyImage {
                $lockedOwner = $owner->newQuery()
                    ->whereKey($owner->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $path = $this->storeFile($file, $lockedOwner);

                $image = $this->createImage(
                    $lockedOwner,
                    $path,
                    $imageType,
                    $altText
                );

                if (! $image->exists) {
                    throw new \RuntimeException(
                        __('De afbeelding kon niet worden geregistreerd.')
                    );
                }

                if (
                    $lockedOwner instanceof StampCopy ||
                    $lockedOwner instanceof CollectibleCopy
                ) {
                    $batch = $this->historyService->createBatch(
                        $lockedOwner->user()->firstOrFail(),
                        PersonalCollectionOperation::ImageCreate
                    );

                    $image->refresh();

                    $this->historyService->recordCreation(
                        $batch,
                        $lockedOwner,
                        $image
                    );

                    $this->historyService->finalizeBatch($batch);
                }

                return $image;
            });
        } catch (Throwable $exception) {
            if ($path !== null) {
                $this->deleteFile($path, $this->disk($owner));
            }

            throw $exception;
        }
    }

    /**
     * Wijzig afbeeldingsgegevens en vervang eventueel het bestand.
     */
    public function updateImage(
        Stamp|StampCopy|CollectibleCopy $owner,
        StampImage|StampCopyImage|CollectibleCopyImage $image,
        string $imageType,
        ?string $altText = null,
        ?UploadedFile $file = null
    ): void {
        $newPath = null;

        try {
            DB::transaction(function () use (
                $owner,
                $image,
                $imageType,
                $altText,
                $file,
                &$newPath
            ): void {
                // Vergrendel eerst het bovenliggende object.
                $lockedOwner = $owner->newQuery()
                    ->whereKey($owner->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                // Vergrendel vervolgens het bijbehorende afbeeldingsrecord.
                $lockedImage = $lockedOwner->images()
                    ->whereKey($image->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $oldPath = $lockedImage->path;

                $before = (
                    $lockedOwner instanceof StampCopy ||
                    $lockedOwner instanceof CollectibleCopy
                ) ? $this->historyService->snapshot($lockedImage) : [];

                $attributes = [
                    'image_type' => $imageType,
                    'alt_text' => $altText,
                ];

                // Sla indien nodig een nieuw afbeeldingsbestand op.
                if ($file !== null) {
                    $newPath = $this->storeFile($file, $lockedOwner);

                    $attributes['path'] = $newPath;
                }

                // Werk de afbeeldingsgegevens bij.
                if (! $lockedImage->update($attributes)) {
                    throw new \RuntimeException(
                        __('De afbeeldingsgegevens konden niet worden bijgewerkt.')
                    );
                }

                // Registreer uitsluitend wijzigingen aan persoonlijke afbeeldingen.
                if (
                    $lockedOwner instanceof StampCopy ||
                    $lockedOwner instanceof CollectibleCopy
                ) {
                    $batch = $this->historyService->createBatch(
                        $lockedOwner->user()->firstOrFail(),
                        PersonalCollectionOperation::ImageUpdate
                    );

                    $lockedImage->refresh();

                    $this->historyService->recordUpdate(
                        $batch,
                        $lockedOwner,
                        $lockedImage,
                        $before
                    );

                    $this->historyService->finalizeBatch($batch);
                }

                // Verwijder het oude bestand pas na een succesvolle transactie.
                if ($newPath !== null) {
                    $this->deleteFileAfterCommit(
                        $oldPath,
                        $this->disk($lockedOwner)
                    );
                }
            });
        } catch (Throwable $exception) {
            // Ruim het nieuwe bestand op wanneer de transactie mislukt.
            if ($newPath !== null) {
                $this->deleteFile(
                    $newPath,
                    $this->disk($owner)
                );
            }

            throw $exception;
        }
    }

    /**
     * Verwijder een afbeelding en ruim het bestand na de commit op.
     */
    public function deleteImage(
        StampImage|StampCopyImage|CollectibleCopyImage $image
    ): void {
        DB::transaction(function () use ($image): void {
            // Bepaal de relatie met het bovenliggende object.
            $ownerRelation = match (true) {
                $image instanceof StampImage => $image->stamp(),
                $image instanceof StampCopyImage => $image->stampCopy(),
                $image instanceof CollectibleCopyImage => $image->collectibleCopy(),
            };

            // Vergrendel eerst het bovenliggende object.
            $lockedOwner = $ownerRelation
                ->lockForUpdate()
                ->firstOrFail();

            // Vergrendel vervolgens het bijbehorende afbeeldingsrecord.
            $lockedImage = $lockedOwner->images()
                ->whereKey($image->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $path = $lockedImage->path;

            $batch = null;

            // Registreer uitsluitend persoonlijke afbeeldingen.
            if (
                $lockedOwner instanceof StampCopy ||
                $lockedOwner instanceof CollectibleCopy
            ) {
                $batch = $this->historyService->createBatch(
                    $lockedOwner->user()->firstOrFail(),
                    PersonalCollectionOperation::ImageDelete
                );

                $this->historyService->recordDeletion(
                    $batch,
                    $lockedOwner,
                    $lockedImage
                );
            }

            if (! $lockedImage->delete()) {
                throw new \RuntimeException(
                    __('De afbeelding kon niet worden verwijderd.')
                );
            }

            if ($batch !== null) {
                $this->historyService->finalizeBatch($batch);
            }

            // Verwijder het bestand pas na een succesvolle transactie.
            $this->deleteFileAfterCommit(
                $path,
                $this->disk($lockedOwner)
            );
        });
    }
}
