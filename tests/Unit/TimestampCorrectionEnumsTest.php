<?php

use App\Enums\TimestampCorrectionClassification;
use App\Enums\TimestampCorrectionStatus;

test('de timestampcorrectieclassificaties bevatten alle vastgelegde waarden', function () {
    expect(array_column(TimestampCorrectionClassification::cases(), 'value'))
        ->toBe([
            'correction_required',
            'already_correct',
            'uncertain',
            'ambiguous',
            'excluded',
            'empty',
        ]);
});

test('de timestampcorrectiestatussen bevatten alle vastgelegde waarden', function () {
    expect(array_column(TimestampCorrectionStatus::cases(), 'value'))
        ->toBe([
            'pending',
            'approved',
            'applied',
            'skipped',
            'failed',
            'reverted',
        ]);
});
