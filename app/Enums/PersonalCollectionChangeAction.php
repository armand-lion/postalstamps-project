<?php

namespace App\Enums;

enum PersonalCollectionChangeAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';

    public function label(): string
    {
        return match ($this) {
            self::Created => __('Aangemaakt'),
            self::Updated => __('Gewijzigd'),
            self::Deleted => __('Verwijderd'),
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Created => 'bg-green-100 text-green-800',
            self::Updated => 'bg-blue-100 text-blue-800',
            self::Deleted => 'bg-red-100 text-red-800',
        };
    }
}
