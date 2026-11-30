{{-- Centrale thumbnailweergave --}}
@if ($imageUrl)
    <a href="{{ $detailUrl }}">
        <img src="{{ $imageUrl }}" alt="{{ $altText ?? '' }}" class="h-15 w-15 rounded object-contain" loading="lazy">
    </a>
@else
    <span class="text-neutral-400">—</span>
@endif
