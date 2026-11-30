<?php

namespace App\Http\Controllers\Backend;

use App\Enums\PersonalCollectionOperation;
use App\Http\Controllers\Controller;
use App\Models\StampCopy;
use App\Models\StampCopyValuation;
use App\Services\PersonalCollectionChangeHistoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StampCopyValuationController extends Controller
{
    /**
     * Store a newly created valuation.
     */
    public function store(
        Request $request,
        StampCopy $stampCopy,
        PersonalCollectionChangeHistoryService $historyService
    ): RedirectResponse {
        // Alleen de eigenaar mag persoonlijke waarderingen toevoegen.
        abort_unless(
            $stampCopy->user_id === $request->user()->id,
            404
        );

        $validated = $request->validate([
            'valuation_date' => ['required', 'date'],
            'value' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'source' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string'],
        ]);

        $user = $request->user();

        DB::transaction(function () use (
            $user,
            $stampCopy,
            $validated,
            $historyService
        ) {
            $lockedCopy = $user->stampCopies()
                ->whereKey($stampCopy->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $batch = $historyService->createBatch(
                $user,
                PersonalCollectionOperation::ValuationCreate
            );

            $valuation = $lockedCopy->valuations()->create($validated);

            if (! $valuation->exists) {
                throw new RuntimeException(
                    'De persoonlijke waardering kon niet worden aangemaakt.'
                );
            }

            $valuation->refresh();

            $historyService->recordCreation(
                $batch,
                $lockedCopy,
                $valuation
            );

            $historyService->finalizeBatch($batch);
        });

        return redirect()
            ->route('backend.stamp-copies.show', $stampCopy)
            ->with('success', __('Waardering succesvol toegevoegd.'));
    }

    /**
     * Update an existing valuation.
     */
    public function update(
        Request $request,
        StampCopy $stampCopy,
        StampCopyValuation $valuation,
        PersonalCollectionChangeHistoryService $historyService
    ): RedirectResponse {
        // Alleen de eigenaar mag persoonlijke waarderingen wijzigen.
        abort_unless(
            $stampCopy->user_id === $request->user()->id,
            404
        );

        // Controleer of de waardering bij dit postzegelexemplaar hoort.
        abort_unless(
            $valuation->stamp_copy_id === $stampCopy->id,
            404
        );

        $validated = $request->validate([
            'valuation_date' => ['required', 'date'],
            'value' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'source' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string'],
        ]);

        $user = $request->user();

        DB::transaction(function () use (
            $user,
            $stampCopy,
            $valuation,
            $validated,
            $historyService
        ) {
            $lockedCopy = $user->stampCopies()
                ->whereKey($stampCopy->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedValuation = $lockedCopy->valuations()
                ->whereKey($valuation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $batch = $historyService->createBatch(
                $user,
                PersonalCollectionOperation::ValuationUpdate
            );

            $before = $historyService->snapshot($lockedValuation);

            if (! $lockedValuation->update($validated)) {
                throw new RuntimeException(
                    'De persoonlijke waardering kon niet worden bijgewerkt.'
                );
            }

            $lockedValuation->refresh();

            $historyService->recordUpdate(
                $batch,
                $lockedCopy,
                $lockedValuation,
                $before
            );

            $historyService->finalizeBatch($batch);
        });

        return redirect()
            ->route('backend.stamp-copies.show', $stampCopy)
            ->with('success', __('Waardering succesvol bijgewerkt.'));
    }

    /**
     * Remove an existing valuation.
     */
    public function destroy(
        Request $request,
        StampCopy $stampCopy,
        StampCopyValuation $valuation,
        PersonalCollectionChangeHistoryService $historyService
    ): RedirectResponse {
        // Alleen de eigenaar mag persoonlijke waarderingen verwijderen.
        abort_unless(
            $stampCopy->user_id === $request->user()->id,
            404
        );

        // Controleer of de waardering bij dit postzegelexemplaar hoort.
        abort_unless(
            $valuation->stamp_copy_id === $stampCopy->id,
            404
        );

        $user = $request->user();

        DB::transaction(function () use (
            $user,
            $stampCopy,
            $valuation,
            $historyService
        ) {
            $lockedCopy = $user->stampCopies()
                ->whereKey($stampCopy->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedValuation = $lockedCopy->valuations()
                ->whereKey($valuation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $batch = $historyService->createBatch(
                $user,
                PersonalCollectionOperation::ValuationDelete
            );

            $historyService->recordDeletion(
                $batch,
                $lockedCopy,
                $lockedValuation
            );

            if (! $lockedValuation->delete()) {
                throw new RuntimeException(
                    'De persoonlijke waardering kon niet worden verwijderd.'
                );
            }

            $historyService->finalizeBatch($batch);
        });

        return redirect()
            ->route('backend.stamp-copies.edit', $stampCopy)
            ->with('success', __('Waardering succesvol verwijderd.'));
    }
}
