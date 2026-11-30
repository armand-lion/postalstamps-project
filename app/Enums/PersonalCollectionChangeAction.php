<?php

namespace App\Enums;

enum PersonalCollectionChangeAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
}
