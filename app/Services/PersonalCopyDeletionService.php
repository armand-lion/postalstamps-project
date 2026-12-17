<?php

namespace App\Services;

use App\Enums\PersonalCollectionOperation;
use App\Models\CollectibleCopy;
use App\Models\PersonalCollectionChangeBatch;
use App\Models\StampCopy;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class PersonalCopyDeletionService
{
    public function __construct(
        private readonly ImageManagementService $imageManagement,
        private readonly PersonalCollectionChangeHistoryService $historyService
    ) {}

    /**
     * Verwijder één persoonlijk postzegel- of verzamelexemplaar.
     */
    public function delete(
        StampCopy|CollectibleCopy $copy,
        User $user
    ): void {
        $this->deleteCopies(
            [$copy],
            $user,
            PersonalCollectionOperation::Delete
        );
    }

    /**
     * Verwijder meerdere persoonlijke exemplaren.
     *
     * Zowel StampCopy als CollectibleCopy zijn toegestaan.
     *
     * @param  array<int, StampCopy|CollectibleCopy>  $copies
     */
    public function deleteMany(
        array $copies,
        User $user
    ): void {
        $this->deleteCopies(
            $copies,
            $user,
            PersonalCollectionOperation::BulkDelete
        );
    }

    /**
     * Verwijder persoonlijke exemplaren binnen één transactie.
     *
     * @param  array<int, StampCopy|CollectibleCopy>  $copies
     */
    private function deleteCopies(
        array $copies,
        User $user,
        PersonalCollectionOperation $operation
    ): void {
        if ($copies === []) {
            throw new InvalidArgumentException(
                __('Er zijn geen persoonlijke exemplaren geselecteerd.')
            );
        }

        DB::transaction(function () use (
            $copies,
            $user,
            $operation
        ): void {
            // Vergrendel en controleer alle geselecteerde exemplaren.
            $lockedCopies = $this->lockCopies($copies, $user);

            // Maak één gezamenlijke geschiedenisbatch.
            $batch = $this->historyService->createBatch(
                $user,
                $operation
            );

            // Verwijder alle geselecteerde exemplaren binnen dezelfde batch.
            $this->deleteLockedCopies(
                $lockedCopies,
                $batch
            );

            // Rond de gezamenlijke geschiedenisregistratie af.
            $this->historyService->finalizeBatch($batch);
        });
    }

    /**
     * Vergrendel alle geselecteerde exemplaren.
     *
     * De exemplaren worden per modeltype en ID in vaste volgorde
     * opgehaald om onnodige deadlocks te beperken.
     *
     * @param  array<int, mixed>  $copies
     * @return Collection<int, StampCopy|CollectibleCopy>
     */
    private function lockCopies(
        array $copies,
        User $user
    ): Collection {
        $stampIds = [];
        $collectibleIds = [];

        foreach ($copies as $copy) {
            if (
                ! $copy instanceof StampCopy &&
                ! $copy instanceof CollectibleCopy
            ) {
                throw new InvalidArgumentException(
                    __('Een geselecteerd exemplaar heeft een ongeldig type.')
                );
            }

            if (! $copy->exists || $copy->getKey() === null) {
                throw new InvalidArgumentException(
                    __('Een geselecteerd exemplaar bestaat niet.')
                );
            }

            if ($copy instanceof StampCopy) {
                $stampIds[] = (int) $copy->getKey();
            } else {
                $collectibleIds[] = (int) $copy->getKey();
            }
        }

        $stampIds = array_values(array_unique($stampIds));
        $collectibleIds = array_values(array_unique($collectibleIds));

        sort($stampIds, SORT_NUMERIC);
        sort($collectibleIds, SORT_NUMERIC);

        // Vergrendel eerst de postzegelexemplaren.
        $stampCopies = StampCopy::query()
            ->where('user_id', $user->id)
            ->whereIn('id', $stampIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        // Controleer of alle geselecteerde postzegelexemplaren bestaan
        // en daadwerkelijk bij de ingelogde gebruiker horen.
        if ($stampCopies->count() !== count($stampIds)) {
            throw (new ModelNotFoundException)
                ->setModel(StampCopy::class);
        }

        // Vergrendel vervolgens de verzamelexemplaren.
        $collectibleCopies = CollectibleCopy::query()
            ->where('user_id', $user->id)
            ->whereIn('id', $collectibleIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        // Controleer of alle geselecteerde verzamelexemplaren bestaan
        // en daadwerkelijk bij de ingelogde gebruiker horen.
        if ($collectibleCopies->count() !== count($collectibleIds)) {
            throw (new ModelNotFoundException)
                ->setModel(CollectibleCopy::class);
        }

        return $stampCopies->concat($collectibleCopies);
    }

    /**
     * Verwijder alle vergrendelde exemplaren en hun bijbehorende gegevens.
     *
     * @param  Collection<int, StampCopy|CollectibleCopy>  $copies
     */
    private function deleteLockedCopies(
        Collection $copies,
        PersonalCollectionChangeBatch $batch
    ): void {
        /** @var array<string, array<string, true>> $filesToDelete */
        $filesToDelete = [];

        foreach ($copies as $copy) {
            // Verwijder en registreer alle persoonlijke afbeeldingen.
            $images = $copy->images()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($images as $image) {
                $this->historyService->recordDeletion(
                    $batch,
                    $copy,
                    $image
                );

                $disk = $this->imageManagement->disk($copy);

                $filesToDelete[$disk][$image->path] = true;
            }

            // Verwijder en registreer alle vertalingen.
            $translations = $copy->translations()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($translations as $translation) {
                $this->historyService->recordDeletion(
                    $batch,
                    $copy,
                    $translation
                );
            }

            // Persoonlijke waarderingen zijn alleen beschikbaar
            // voor postzegelexemplaren.
            if ($copy instanceof StampCopy) {
                $valuations = $copy->valuations()
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($valuations as $valuation) {
                    $this->historyService->recordDeletion(
                        $batch,
                        $copy,
                        $valuation
                    );
                }
            }

            // Registreer het persoonlijke exemplaar zelf.
            $this->historyService->recordDeletion(
                $batch,
                $copy,
                $copy
            );

            // Verwijder het persoonlijke exemplaar.
            if (! $copy->delete()) {
                throw new RuntimeException(
                    __('Het persoonlijke verzamelexemplaar kon niet worden verwijderd.')
                );
            }
        }

        // Verwijder afbeeldingsbestanden uitsluitend na een succesvolle commit.
        foreach ($filesToDelete as $disk => $paths) {
            foreach (array_keys($paths) as $path) {
                $this->imageManagement->deleteFileAfterCommit(
                    $path,
                    $disk
                );
            }
        }
    }
}
