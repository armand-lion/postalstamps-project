<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\CollectibleCopy;
use App\Models\CollectibleCopyImage;
use App\Services\ImageManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CollectibleCopyImageController extends Controller
{
    public function show(
        Request $request,
        CollectibleCopy $collectibleCopy,
        CollectibleCopyImage $image
    ): StreamedResponse {
        // Alleen de eigenaar mag afbeeldingen bekijken.
        abort_unless(
            $collectibleCopy->user_id === $request->user()->id,
            404
        );

        // Controleer of de afbeelding bij dit exemplaar hoort.
        abort_unless(
            $image->collectible_copy_id === $collectibleCopy->id,
            404
        );

        $disk = Storage::disk('personal-images');

        // Controleer of het afbeeldingsbestand bestaat.
        abort_unless($disk->exists($image->path), 404);

        return $disk->response(
            $image->path,
            null,
            [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    public function store(
        Request $request,
        CollectibleCopy $collectibleCopy,
        ImageManagementService $imageManagement
    ): RedirectResponse {
        // Alleen de eigenaar mag afbeeldingen toevoegen.
        abort_unless(
            $collectibleCopy->user_id === $request->user()->id,
            404
        );

        $validated = $request->validate(
            $imageManagement->validationRules()
        );

        $imageManagement->uploadImage(
            $collectibleCopy,
            $validated['image'],
            $validated['image_type'],
            $validated['alt_text'] ?? null
        );

        return redirect()
            ->route('backend.collectible-copies.edit', $collectibleCopy)
            ->with('success', __('De afbeelding is succesvol geüpload.'));
    }

    public function update(
        Request $request,
        CollectibleCopy $collectibleCopy,
        CollectibleCopyImage $image,
        ImageManagementService $imageManagement
    ): RedirectResponse {
        // Alleen de eigenaar mag afbeeldingen wijzigen.
        abort_unless(
            $collectibleCopy->user_id === $request->user()->id,
            404
        );

        // Controleer of de afbeelding bij dit exemplaar hoort.
        abort_unless(
            $image->collectible_copy_id === $collectibleCopy->id,
            404
        );

        $validated = $request->validate(
            $imageManagement->validationRules(
                imageRequired: false
            )
        );

        $imageManagement->updateImage(
            $collectibleCopy,
            $image,
            $validated['image_type'],
            array_key_exists('alt_text', $validated)
                ? $validated['alt_text']
                : $image->alt_text,
            $validated['image'] ?? null
        );

        return redirect()
            ->route('backend.collectible-copies.edit', $collectibleCopy)
            ->with('success', __('De afbeeldingsgegevens zijn bijgewerkt.'));
    }

    public function destroy(
        CollectibleCopy $collectibleCopy,
        CollectibleCopyImage $image,
        ImageManagementService $imageManagement
    ): RedirectResponse {
        // Alleen de eigenaar mag afbeeldingen verwijderen.
        abort_unless(
            $collectibleCopy->user_id === auth()->id(),
            404
        );

        // Controleer of de afbeelding bij dit exemplaar hoort.
        abort_unless(
            $image->collectible_copy_id === $collectibleCopy->id,
            404
        );

        $imageManagement->deleteImage($image);

        return redirect()
            ->route('backend.collectible-copies.edit', $collectibleCopy)
            ->with('success', __('De afbeelding is succesvol verwijderd.'));
    }
}
