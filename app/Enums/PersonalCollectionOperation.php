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
}
