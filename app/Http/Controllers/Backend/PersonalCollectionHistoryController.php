<?php

namespace App\Http\Controllers\Backend;

use App\Enums\PersonalCollectionCopyType;
use App\Http\Controllers\Controller;
use App\Models\CollectibleCopy;
use App\Models\PersonalCollectionChangeBatch;
use App\Models\StampCopy;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class PersonalCollectionHistoryController extends Controller
{
    /**
     * Toon de persoonlijke wijzigingsgeschiedenis van de gebruiker.
     */
    public function index(Request $request): View
    {
        $batches = $request->user()
            ->personalCollectionChangeBatches()
            ->withCount('logs')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('backend.personal-collection.history.index', [
            'batches' => $batches,
        ]);
    }

    /**
     * Toon alle wijzigingen binnen een persoonlijke wijzigingsbatch.
     */
    public function show(Request $request, int $batch): View
    {
        $historyBatch = $request->user()
            ->personalCollectionChangeBatches()
            ->withCount('logs')
            ->findOrFail($batch);

        $logs = $historyBatch->logs()
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        return view('backend.personal-collection.history.show', [
            'batch' => $historyBatch,
            'logs' => $logs,
        ]);
    }

    /**
     * Toon de wijzigingsgeschiedenis van een persoonlijk postzegelexemplaar.
     */
    public function stampCopyHistory(
        Request $request,
        StampCopy $stampCopy
    ): View {
        abort_unless(
            $stampCopy->user_id === $request->user()->id,
            404
        );

        $batches = $this->getCopyHistoryBatches(
            $request->user(),
            PersonalCollectionCopyType::StampCopy,
            $stampCopy->id
        );

        return view('backend.personal-collection.history.copy', [
            'copy' => $stampCopy,
            'copyType' => PersonalCollectionCopyType::StampCopy,
            'batches' => $batches,
        ]);
    }

    /**
     * Toon de wijzigingsgeschiedenis van een overig persoonlijk verzamelexemplaar.
     */
    public function collectibleCopyHistory(
        Request $request,
        CollectibleCopy $collectibleCopy
    ): View {
        abort_unless(
            $collectibleCopy->user_id === $request->user()->id,
            404
        );

        $batches = $this->getCopyHistoryBatches(
            $request->user(),
            PersonalCollectionCopyType::CollectibleCopy,
            $collectibleCopy->id
        );

        return view('backend.personal-collection.history.copy', [
            'copy' => $collectibleCopy,
            'copyType' => PersonalCollectionCopyType::CollectibleCopy,
            'batches' => $batches,
        ]);
    }

    /**
     * Haal de wijzigingsbatches van een specifiek persoonlijk exemplaar op.
     *
     * @return LengthAwarePaginator<int, PersonalCollectionChangeBatch>
     */
    private function getCopyHistoryBatches(
        User $user,
        PersonalCollectionCopyType $copyType,
        int $copyId
    ): LengthAwarePaginator {
        return $user->personalCollectionChangeBatches()
            ->whereHas('logs', function ($query) use ($copyType, $copyId) {
                $query
                    ->where('copy_type', $copyType->value)
                    ->where('copy_id', $copyId);
            })
            ->withCount([
                'logs' => function ($query) use ($copyType, $copyId) {
                    $query
                        ->where('copy_type', $copyType->value)
                        ->where('copy_id', $copyId);
                },
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();
    }
}
