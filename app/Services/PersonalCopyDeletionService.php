<?php

namespace App\Services;

use App\Enums\PersonalCollectionOperation;
use App\Models\CollectibleCopy;
use App\Models\StampCopy;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PersonalCopyDeletionService
{
    public function __construct(
        private readonly ImageManagementService $imageManagement,
        private readonly PersonalCollectionChangeHistoryService $historyService
    ) {}

    public function delete(
        StampCopy|CollectibleCopy $copy,
        User $user
    ): void {
        DB::transaction(function () use ($copy, $user): void {
            $lockedCopy = $copy->newQuery()
                ->whereKey($copy->getKey())
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $batch = $this->historyService->createBatch(
                $user,
                PersonalCollectionOperation::Delete
            );

            // Registreer de afbeeldingen voordat deze worden verwijderd.
            $images = $lockedCopy->images()
                ->lockForUpdate()
                ->get();

            $paths = $images->pluck('path')
                ->unique()
                ->values()
                ->all();

            foreach ($images as $image) {
                $this->historyService->recordDeletion(
                    $batch,
                    $lockedCopy,
                    $image
                );
            }

            // Registreer de meertalige variant beschrijvingen.
            $translations = $lockedCopy->translations()
                ->lockForUpdate()
                ->get();

            foreach ($translations as $translation) {
                $this->historyService->recordDeletion(
                    $batch,
                    $lockedCopy,
                    $translation
                );
            }

            // Persoonlijke waarderingen zijn momenteel alleen
            // beschikbaar voor postzegelexemplaren.
            if ($lockedCopy instanceof StampCopy) {
                $valuations = $lockedCopy->valuations()
                    ->lockForUpdate()
                    ->get();

                foreach ($valuations as $valuation) {
                    $this->historyService->recordDeletion(
                        $batch,
                        $lockedCopy,
                        $valuation
                    );
                }
            }

            // Registreer het persoonlijke exemplaar zelf.
            $this->historyService->recordDeletion(
                $batch,
                $lockedCopy,
                $lockedCopy
            );

            if (! $lockedCopy->delete()) {
                throw new RuntimeException(
                    __('Het persoonlijke verzamelexemplaar kon niet worden verwijderd.')
                );
            }

            $this->historyService->finalizeBatch($batch);

            foreach ($paths as $path) {
                $this->imageManagement->deleteFileAfterCommit(
                    $path,
                    $this->imageManagement->disk($lockedCopy)
                );
            }
        });
    }
}
