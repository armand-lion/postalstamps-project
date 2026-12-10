<?php

namespace App\Enums;

enum PersonalCollectionOperation: string
{
    case Create = 'create';
    case Update = 'update';
    case Delete = 'delete';

    case BulkCreate = 'bulk_create';
    case BulkUpdate = 'bulk_update';
    case BulkDelete = 'bulk_delete';

    case ImageCreate = 'image_create';
    case ImageUpdate = 'image_update';
    case ImageDelete = 'image_delete';

    case ValuationCreate = 'valuation_create';
    case ValuationUpdate = 'valuation_update';
    case ValuationDelete = 'valuation_delete';

    public function label(): string
    {
        return match ($this) {
            self::Create => __('Exemplaar toegevoegd'),
            self::Update => __('Exemplaar gewijzigd'),
            self::Delete => __('Exemplaar verwijderd'),

            self::BulkCreate => __('Exemplaren toegevoegd'),
            self::BulkUpdate => __('Exemplaren gewijzigd'),
            self::BulkDelete => __('Exemplaren verwijderd'),

            self::ImageCreate => __('Afbeelding toegevoegd'),
            self::ImageUpdate => __('Afbeelding gewijzigd'),
            self::ImageDelete => __('Afbeelding verwijderd'),

            self::ValuationCreate => __('Persoonlijke waardering toegevoegd'),
            self::ValuationUpdate => __('Persoonlijke waardering gewijzigd'),
            self::ValuationDelete => __('Persoonlijke waardering verwijderd'),
        };
    }
}
