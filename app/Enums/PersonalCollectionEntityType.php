<?php

namespace App\Enums;

enum PersonalCollectionEntityType: string
{
    case Copy = 'copy';
    case Image = 'image';
    case Valuation = 'valuation';
    case Translation = 'translation';
}
