<?php

namespace App\Enums;

enum TimestampCorrectionClassification: string
{
    case CorrectionRequired = 'correction_required';
    case AlreadyCorrect = 'already_correct';
    case Uncertain = 'uncertain';
    case Ambiguous = 'ambiguous';
    case Excluded = 'excluded';
    case Empty = 'empty';
}
