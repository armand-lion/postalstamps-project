<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\StampCopy;
use App\Models\StampCopyImage;
use App\Services\ImageManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StampCopyImageController extends Controller
{
    public function show(
        Request $request,
        StampCopy $stampCopy,
        StampCopyImage $image
    ): StreamedResponse {
        // Alleen de eigenaar mag afbeeldingen bekijken.
        abort_unless(
            $stampCopy->user_id === $request->user()->id,
            404
        );

        // Controleer of de afbeelding bij dit exemplaar hoort.
        abort_unless($image->stamp_copy_id === $stampCopy->id, 404);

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
        StampCopy $stampCopy,
        ImageManagementService $imageManagement
    ): RedirectResponse {
        // Alleen de eigenaar mag afbeeldingen toevoegen.
        abort_unless(
            $stampCopy->user_id === $request->user()->id,
            404
        );

        $validated = $request->validate(
            $imageManagement->validationRules()
        );

        $imageManagement->uploadImage(
            $stampCopy,
            $validated['image'],
            $validated['image_type'],
            $validated['alt_text'] ?? null
        );

        return redirect()
            ->route('backend.stamp-copies.edit', $stampCopy)
            ->with('success', __('De afbeelding is succesvol geüpload.'));
    }

    public function update(
        Request $request,
        StampCopy $stampCopy,
        StampCopyImage $image,
        ImageManagementService $imageManagement
    ): RedirectResponse {
        // Alleen de eigenaar mag afbeeldingen wijzigen.
        abort_unless(
            $stampCopy->user_id === $request->user()->id,
            404
        );

        // Controleer of de afbeelding bij dit exemplaar hoort.
        abort_unless($image->stamp_copy_id === $stampCopy->id, 404);

        $validated = $request->validate(
            $imageManagement->validationRules(
                imageRequired: false
            )
        );

        $imageManagement->updateImage(
            $stampCopy,
            $image,
            $validated['image_type'],
            array_key_exists('alt_text', $validated)
                ? $validated['alt_text']
                : $image->alt_text,
            $validated['image'] ?? null
        );

        return redirect()
            ->route('backend.stamp-copies.edit', $stampCopy)
            ->with('success', __('De afbeeldingsgegevens zijn bijgewerkt.'));
    }

    public function destroy(
        StampCopy $stampCopy,
        StampCopyImage $image,
        ImageManagementService $imageManagement
    ): RedirectResponse {
        // Alleen de eigenaar mag afbeeldingen verwijderen.
        abort_unless(
            $stampCopy->user_id === auth()->id(),
            404
        );

        // Controleer of de afbeelding bij dit exemplaar hoort.
        abort_unless($image->stamp_copy_id === $stampCopy->id, 404);

        $imageManagement->deleteImage($image);

        return redirect()
            ->route('backend.stamp-copies.edit', $stampCopy)
            ->with('success', __('De afbeelding is succesvol verwijderd.'));
    }
}
