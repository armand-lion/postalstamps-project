<?php

namespace App\Enums;

enum PersonalCollectionEntityType: string
{
    case Copy = 'copy';
    case Image = 'image';
    case Valuation = 'valuation';
    case Translation = 'translation';

    public function label(): string
    {
        return match ($this) {
            self::Copy => __('Verzamelexemplaar'),
            self::Image => __('Afbeelding'),
            self::Valuation => __('Persoonlijke waardering'),
            self::Translation => __('Vertaling'),
        };
    }
}
