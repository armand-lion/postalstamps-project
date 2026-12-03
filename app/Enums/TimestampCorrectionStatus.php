<?php

namespace App\Enums;

enum TimestampCorrectionStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Applied = 'applied';
    case Skipped = 'skipped';
    case Failed = 'failed';
    case Reverted = 'reverted';
}
