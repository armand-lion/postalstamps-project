<?php

namespace App\Enums;

enum PersonalCollectionCopyType: string
{
    case StampCopy = 'stamp_copy';
    case CollectibleCopy = 'collectible_copy';

    public function label(): string
    {
        return match ($this) {
            self::StampCopy => __('Persoonlijke postzegel'),
            self::CollectibleCopy => __('Persoonlijk verzamelobject'),
        };
    }
}
