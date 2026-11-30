<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Stamp;
use App\Models\StampImage;
use App\Services\ImageManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StampImageController extends Controller
{
    public function store(
        Request $request,
        Stamp $stamp,
        ImageManagementService $imageManagement
    ): RedirectResponse {
        $validated = $request->validate(
            $imageManagement->validationRules()
        );

        $imageManagement->uploadImage(
            $stamp,
            $validated['image'],
            $validated['image_type'],
            $validated['alt_text'] ?? null
        );

        return redirect()
            ->route('backend.stamps.edit', $stamp)
            ->with(
                'success',
                __('De afbeelding is succesvol geüpload.')
            );
    }

    public function update(
        Request $request,
        Stamp $stamp,
        StampImage $image,
        ImageManagementService $imageManagement
    ): RedirectResponse {
        abort_unless($image->stamp_id === $stamp->id, 404);

        $validated = $request->validate(
            $imageManagement->validationRules(
                imageRequired: false
            )
        );

        $imageManagement->updateImage(
            $stamp,
            $image,
            $validated['image_type'],
            array_key_exists('alt_text', $validated)
                ? $validated['alt_text']
                : $image->alt_text,
            $validated['image'] ?? null
        );

        return redirect()
            ->route('backend.stamps.edit', $stamp)
            ->with(
                'success',
                __('De afbeeldingsgegevens zijn bijgewerkt.')
            );
    }

    public function destroy(
        Stamp $stamp,
        StampImage $image,
        ImageManagementService $imageManagement
    ): RedirectResponse {
        abort_unless($image->stamp_id === $stamp->id, 404);

        $imageManagement->deleteImage($image);

        return redirect()
            ->route('backend.stamps.edit', $stamp)
            ->with(
                'success',
                __('De afbeelding is succesvol verwijderd.')
            );
    }
}
