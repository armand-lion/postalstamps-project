<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PersonalCopyBulkSelectionService;
use App\Services\PersonalCopyDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class PersonalCopyBulkController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Persoonlijke postzegelexemplaren
    |--------------------------------------------------------------------------
    */

    /**
     * Voeg persoonlijke postzegelexemplaren toe aan de selectie.
     */
    public function selectStampCopies(
        Request $request,
        PersonalCopyBulkSelectionService $selectionService
    ): RedirectResponse {
        $validated = $request->validate([
            'stamp_copy_ids' => [
                'required',
                'array',
                'min:1',
            ],
            'stamp_copy_ids.*' => [
                'required',
                'integer',
                'min:1',
                'distinct',
            ],
        ]);

        return $this->updateSelection(
            fn () => $selectionService->addStampCopies(
                (int) $request->user()->id,
                $validated['stamp_copy_ids']
            ),
            'stamp_copy_ids'
        );
    }

    /**
     * Verwijder persoonlijke postzegelexemplaren uit de selectie.
     */
    public function deselectStampCopies(
        Request $request,
        PersonalCopyBulkSelectionService $selectionService
    ): RedirectResponse {
        $validated = $request->validate([
            'stamp_copy_ids' => [
                'required',
                'array',
                'min:1',
            ],
            'stamp_copy_ids.*' => [
                'required',
                'integer',
                'min:1',
                'distinct',
            ],
        ]);

        return $this->updateSelection(
            fn () => $selectionService->removeStampCopies(
                (int) $request->user()->id,
                $validated['stamp_copy_ids']
            ),
            'stamp_copy_ids'
        );
    }

    /**
     * Verwijder alle geselecteerde persoonlijke postzegelexemplaren.
     */
    public function destroyStampCopies(
        Request $request,
        PersonalCopyBulkSelectionService $selectionService,
        PersonalCopyDeletionService $deletionService
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $selectedIds = $selectionService->getSelectedStampCopyIds(
            (int) $user->id
        );

        if ($selectedIds === []) {
            throw ValidationException::withMessages([
                'selection' => __(
                    'Er zijn geen postzegelexemplaren geselecteerd.'
                ),
            ]);
        }

        // Haal uitsluitend exemplaren van de ingelogde gebruiker op.
        $copies = $user->stampCopies()
            ->whereIn('id', $selectedIds)
            ->orderBy('id')
            ->get();

        if ($copies->count() !== count($selectedIds)) {
            throw ValidationException::withMessages([
                'selection' => __(
                    'Een of meerdere geselecteerde postzegelexemplaren zijn niet meer beschikbaar. Probeer het opnieuw.'
                ),
            ]);
        }

        // Verwijder alle exemplaren binnen één gezamenlijke batch.
        $deletionService->deleteMany(
            $copies->all(),
            $user
        );

        // Wis de selectie uitsluitend na een succesvolle verwijdering.
        $selectionService->clearStampCopies(
            (int) $user->id
        );

        return redirect()
            ->route('backend.stamp-copies.index')
            ->with(
                'success',
                __(
                    ':count persoonlijke postzegelexemplaren zijn succesvol verwijderd.',
                    ['count' => $copies->count()]
                )
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Persoonlijke verzamelexemplaren
    |--------------------------------------------------------------------------
    */

    /**
     * Voeg persoonlijke verzamelexemplaren toe aan de selectie.
     */
    public function selectCollectibleCopies(
        Request $request,
        PersonalCopyBulkSelectionService $selectionService
    ): RedirectResponse {
        $validated = $request->validate([
            'collectible_copy_ids' => [
                'required',
                'array',
                'min:1',
            ],
            'collectible_copy_ids.*' => [
                'required',
                'integer',
                'min:1',
                'distinct',
            ],
        ]);

        return $this->updateSelection(
            fn () => $selectionService->addCollectibleCopies(
                (int) $request->user()->id,
                $validated['collectible_copy_ids']
            ),
            'collectible_copy_ids'
        );
    }

    /**
     * Verwijder persoonlijke verzamelexemplaren uit de selectie.
     */
    public function deselectCollectibleCopies(
        Request $request,
        PersonalCopyBulkSelectionService $selectionService
    ): RedirectResponse {
        $validated = $request->validate([
            'collectible_copy_ids' => [
                'required',
                'array',
                'min:1',
            ],
            'collectible_copy_ids.*' => [
                'required',
                'integer',
                'min:1',
                'distinct',
            ],
        ]);

        return $this->updateSelection(
            fn () => $selectionService->removeCollectibleCopies(
                (int) $request->user()->id,
                $validated['collectible_copy_ids']
            ),
            'collectible_copy_ids'
        );
    }

    /**
     * Verwijder alle geselecteerde persoonlijke verzamelexemplaren.
     */
    public function destroyCollectibleCopies(
        Request $request,
        PersonalCopyBulkSelectionService $selectionService,
        PersonalCopyDeletionService $deletionService
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $selectedIds = $selectionService->getSelectedCollectibleCopyIds(
            (int) $user->id
        );

        if ($selectedIds === []) {
            throw ValidationException::withMessages([
                'selection' => __(
                    'Er zijn geen verzamelexemplaren geselecteerd.'
                ),
            ]);
        }

        // Haal uitsluitend exemplaren van de ingelogde gebruiker op.
        $copies = $user->collectibleCopies()
            ->whereIn('id', $selectedIds)
            ->orderBy('id')
            ->get();

        if ($copies->count() !== count($selectedIds)) {
            throw ValidationException::withMessages([
                'selection' => __(
                    'Een of meerdere geselecteerde verzamelexemplaren zijn niet meer beschikbaar. Probeer het opnieuw.'
                ),
            ]);
        }

        // Verwijder alle exemplaren binnen één gezamenlijke batch.
        $deletionService->deleteMany(
            $copies->all(),
            $user
        );

        // Wis de selectie uitsluitend na een succesvolle verwijdering.
        $selectionService->clearCollectibleCopies(
            (int) $user->id
        );

        return redirect()
            ->route('backend.collectible-copies.index')
            ->with(
                'success',
                __(
                    ':count persoonlijke verzamelexemplaren zijn succesvol verwijderd.',
                    ['count' => $copies->count()]
                )
            );
    }

    /**
     * Voer een selectieactie uit en vertaal eigendomsfouten
     * naar reguliere validatiefouten.
     */
    private function updateSelection(
        callable $callback,
        string $field
    ): RedirectResponse {
        try {
            $callback();
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                $field => $exception->getMessage(),
            ]);
        }

        return back();
    }
}
