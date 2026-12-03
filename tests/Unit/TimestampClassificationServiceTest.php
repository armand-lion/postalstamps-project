<?php

use App\Data\TimestampCorrection\TimestampHistoricalEvidence;
use App\Data\TimestampCorrection\TimestampInventoryItem;
use App\Enums\TimestampCorrectionClassification;
use App\Services\TimestampClassificationService;
use App\Services\TimestampConversionService;
use App\Services\TimestampEvidenceVerificationService;

function classificationInventoryItem(): TimestampInventoryItem
{
    return new TimestampInventoryItem(
        'mysql',
        'postzegels_test',
        'stamps',
        ['id' => '1'],
        'created_at',
        '2026-01-15 11:00:00',
        1768474800,
    );
}

function classificationService(): TimestampClassificationService
{
    return new TimestampClassificationService(
        new TimestampConversionService,
        new TimestampEvidenceVerificationService,
    );
}

test('een lege timestamp wordt als empty geclassificeerd', function () {
    $service = new TimestampClassificationService(
        new TimestampConversionService,
        new TimestampEvidenceVerificationService,
    );

    $item = new TimestampInventoryItem(
        'mysql',
        'postzegels_test',
        'stamps',
        ['id' => '1'],
        'created_at',
        null,
        null,
    );

    $result = $service->classify($item);

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::Empty)
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->isAmbiguous)->toBeFalse();
});

function classificationServiceWithVerifiedEvidence(): TimestampClassificationService
{
    $verificationService = new class extends TimestampEvidenceVerificationService
    {
        public function verify(TimestampHistoricalEvidence $historicalEvidence): bool
        {
            return true;
        }
    };

    return new TimestampClassificationService(
        new TimestampConversionService,
        $verificationService,
    );
}

function classificationHistoricalEvidence(
    TimestampInventoryItem $item,
    string $verifiedUtc = '2026-01-15 12:00:00',
    int $verifiedUnixTimestamp = 1768478400,
    string $reliability = 'conclusive',
    bool $identityPassed = true,
    array $chronologyChecks = [],
    array $contradictions = [],
    array $limitations = [],
): TimestampHistoricalEvidence {
    return new TimestampHistoricalEvidence(
        $item,
        $verifiedUtc,
        $verifiedUnixTimestamp,
        [
            [
                'type' => 'test_source',
                'reference' => 'test-001',
                'reliability' => $reliability,
                'finding' => 'Fictief historisch bewijs',
                'supports' => ['verified_timestamp'],
                'limitations' => [],
            ],
        ],
        [
            [
                'type' => 'record_identity',
                'reference' => 'test-001',
                'finding' => 'Controle van de recordidentiteit',
                'passed' => $identityPassed,
            ],
        ],
        $chronologyChecks,
        $contradictions,
        $limitations,
    );
}

test('een timestamp zonder historische tijdzone en bewijs wordt als uncertain geclassificeerd', function () {
    $result = classificationService()->classify(
        classificationInventoryItem(),
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::Uncertain)
        ->and($result->sourceTimezone)->toBeNull()
        ->and($result->historicalLocalTime)->toBeNull()
        ->and($result->historicalOffsetSeconds)->toBeNull()
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->isAmbiguous)->toBeFalse();
});

test('een timestamp met wintertijd zonder historisch bewijs blijft uncertain', function () {
    $result = classificationService()->classify(
        classificationInventoryItem(),
        'Europe/Amsterdam',
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::Uncertain)
        ->and($result->sourceTimezone)->toBe('Europe/Amsterdam')
        ->and($result->historicalLocalTime)->toBe('2026-01-15 12:00:00')
        ->and($result->historicalOffsetSeconds)->toBe(3600)
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->isAmbiguous)->toBeFalse()
        ->and($result->evidence['candidate_interpretations'][0]['proposed_utc'])
        ->toBe('2026-01-15 12:00:00')
        ->and($result->evidence['candidate_interpretations'][0]['difference_seconds'])
        ->toBe(3600);
});

test('een timestamp met zomertijd zonder historisch bewijs blijft uncertain', function () {
    $item = new TimestampInventoryItem(
        'mysql',
        'postzegels_test',
        'stamps',
        ['id' => '1'],
        'created_at',
        '2026-07-15 11:00:00',
        1784113200,
    );

    $result = classificationService()->classify(
        $item,
        'Europe/Amsterdam',
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::Uncertain)
        ->and($result->sourceTimezone)->toBe('Europe/Amsterdam')
        ->and($result->historicalLocalTime)->toBe('2026-07-15 13:00:00')
        ->and($result->historicalOffsetSeconds)->toBe(7200)
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->isAmbiguous)->toBeFalse()
        ->and($result->evidence['candidate_interpretations'][0]['proposed_utc'])
        ->toBe('2026-07-15 13:00:00')
        ->and($result->evidence['candidate_interpretations'][0]['difference_seconds'])
        ->toBe(7200);
});

test('een timestamp met UTC zonder historisch bewijs blijft uncertain', function () {
    $result = classificationService()->classify(
        classificationInventoryItem(),
        'UTC',
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::Uncertain)
        ->and($result->sourceTimezone)->toBe('UTC')
        ->and($result->historicalLocalTime)->toBe('2026-01-15 11:00:00')
        ->and($result->historicalOffsetSeconds)->toBe(0)
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->isAmbiguous)->toBeFalse()
        ->and($result->evidence['candidate_interpretations'][0]['proposed_utc'])
        ->toBe('2026-01-15 11:00:00')
        ->and($result->evidence['candidate_interpretations'][0]['difference_seconds'])
        ->toBe(0);
});

test('een dubbelzinnige historische kloktijd wordt als ambiguous geclassificeerd', function () {
    $item = new TimestampInventoryItem(
        'mysql',
        'postzegels_test',
        'stamps',
        ['id' => '1'],
        'created_at',
        '2026-10-25 01:30:00',
        1792891800,
    );

    $result = classificationService()->classify(
        $item,
        'Europe/Amsterdam',
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::Ambiguous)
        ->and($result->sourceTimezone)->toBe('Europe/Amsterdam')
        ->and($result->historicalLocalTime)->toBe('2026-10-25 02:30:00')
        ->and($result->historicalOffsetSeconds)->toBe(3600)
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->isAmbiguous)->toBeTrue()
        ->and($result->evidence['candidate_interpretations'])->toHaveCount(2)
        ->and($result->evidence['candidate_interpretations'][0]['unix_timestamp'])
        ->toBe(1792888200)
        ->and($result->evidence['candidate_interpretations'][1]['unix_timestamp'])
        ->toBe(1792891800);
});

test('een ongeldige historische tijdzone wordt geweigerd', function () {
    expect(fn () => classificationService()->classify(
        classificationInventoryItem(),
        'Europe/Onbekend',
    ))->toThrow(
        InvalidArgumentException::class,
        'Ongeldige IANA-tijdzone: Europe/Onbekend',
    );
});

test('historisch bewijs zonder onafhankelijke verificatie blijft uncertain', function () {
    $item = classificationInventoryItem();
    $evidence = classificationHistoricalEvidence($item);

    $result = classificationService()->classify(
        $item,
        null,
        $evidence,
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::Uncertain)
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->isAmbiguous)->toBeFalse()
        ->and($result->evidence['sources'])->toBe($evidence->sources)
        ->and($result->evidence['candidate_interpretations'][0]['utc'])
        ->toBe('2026-01-15 12:00:00')
        ->and($result->evidence['candidate_interpretations'][0]['unix_timestamp'])
        ->toBe(1768478400)
        ->and($result->evidence['candidate_interpretations'][0]['independently_verified'])
        ->toBeFalse();
});

test('niet-geverifieerd historisch bewijs met een tijdzone blijft uncertain', function () {
    $item = classificationInventoryItem();
    $evidence = classificationHistoricalEvidence($item);

    $result = classificationService()->classify(
        $item,
        'Europe/Amsterdam',
        $evidence,
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::Uncertain)
        ->and($result->sourceTimezone)->toBe('Europe/Amsterdam')
        ->and($result->historicalLocalTime)->toBe('2026-01-15 12:00:00')
        ->and($result->historicalOffsetSeconds)->toBe(3600)
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->isAmbiguous)->toBeFalse()
        ->and($result->evidence['candidate_interpretations'])->toHaveCount(2)
        ->and($result->evidence['candidate_interpretations'][0]['independently_verified'])
        ->toBeFalse()
        ->and($result->evidence['candidate_interpretations'][1]['independently_verified'])
        ->toBeFalse()
        ->and($result->evidence['candidate_interpretations'][1]['difference_seconds'])
        ->toBe(3600);
});

test('een dubbelzinnige kloktijd met historisch bewijs blijft ambiguous', function () {
    $item = new TimestampInventoryItem(
        'mysql',
        'postzegels_test',
        'stamps',
        ['id' => '1'],
        'created_at',
        '2026-10-25 01:30:00',
        1792891800,
    );

    $evidence = classificationHistoricalEvidence(
        $item,
        '2026-10-25 02:30:00',
        1792895400,
    );

    $result = classificationService()->classify(
        $item,
        'Europe/Amsterdam',
        $evidence,
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::Ambiguous)
        ->and($result->isAmbiguous)->toBeTrue()
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->evidence['sources'])->toBe($evidence->sources)
        ->and($result->evidence['candidate_interpretations'])->toHaveCount(3)
        ->and($result->evidence['candidate_interpretations'][0]['unix_timestamp'])
        ->toBe(1792888200)
        ->and($result->evidence['candidate_interpretations'][1]['unix_timestamp'])
        ->toBe(1792891800)
        ->and($result->evidence['candidate_interpretations'][2]['unix_timestamp'])
        ->toBe(1792895400)
        ->and($result->evidence['candidate_interpretations'][2]['independently_verified'])
        ->toBeFalse();
});

test('historisch bewijs voor een ander record wordt geweigerd', function () {
    $item = classificationInventoryItem();

    $otherItem = new TimestampInventoryItem(
        'mysql',
        'postzegels_test',
        'stamps',
        ['id' => '2'],
        'created_at',
        '2026-01-15 11:00:00',
        1768474800,
    );

    $evidence = classificationHistoricalEvidence($otherItem);

    expect(fn () => classificationService()->classify(
        $item,
        null,
        $evidence,
    ))->toThrow(
        InvalidArgumentException::class,
        'De historische bewijsvoering hoort niet bij de oorspronkelijke timestamp.',
    );
});

test('historisch bewijs met een afwijkende grote record-ID wordt geweigerd', function () {
    $item = new TimestampInventoryItem(
        'mysql',
        'postzegels_test',
        'stamps',
        ['id' => '18446744073709551614'],
        'created_at',
        '2026-01-15 11:00:00',
        1768474800,
    );

    $otherItem = new TimestampInventoryItem(
        'mysql',
        'postzegels_test',
        'stamps',
        ['id' => '18446744073709551615'],
        'created_at',
        '2026-01-15 11:00:00',
        1768474800,
    );

    $evidence = classificationHistoricalEvidence($otherItem);

    expect(fn () => classificationService()->classify(
        $item,
        null,
        $evidence,
    ))->toThrow(
        InvalidArgumentException::class,
        'De historische bewijsvoering hoort niet bij de oorspronkelijke timestamp.',
    );
});

test('historisch bewijs met identieke recordgegevens in afzonderlijke DTOs wordt geaccepteerd', function () {
    $item = classificationInventoryItem();
    $otherItem = clone $item;

    $evidence = classificationHistoricalEvidence($otherItem);

    $result = classificationService()->classify(
        $item,
        null,
        $evidence,
    );

    expect($item === $otherItem)->toBeFalse()
        ->and($result->classification)
        ->toBe(TimestampCorrectionClassification::Uncertain)
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->evidence['sources'])->toBe($evidence->sources);
});

test('historisch bewijs voor een afwijkende oorspronkelijke timestamp wordt geweigerd', function () {
    $item = classificationInventoryItem();

    $otherItem = new TimestampInventoryItem(
        'mysql',
        'postzegels_test',
        'stamps',
        ['id' => '1'],
        'created_at',
        '2026-01-15 11:00:01',
        1768474801,
    );

    $evidence = classificationHistoricalEvidence($otherItem);

    expect(fn () => classificationService()->classify(
        $item,
        null,
        $evidence,
    ))->toThrow(
        InvalidArgumentException::class,
        'De historische bewijsvoering hoort niet bij de oorspronkelijke timestamp.',
    );
});

test('een onafhankelijk geverifieerde afwijkende timestamp vereist correctie', function () {
    $item = classificationInventoryItem();
    $evidence = classificationHistoricalEvidence($item);

    $result = classificationServiceWithVerifiedEvidence()->classify(
        $item,
        null,
        $evidence,
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::CorrectionRequired)
        ->and($result->proposedUtc)->toBe('2026-01-15 12:00:00')
        ->and($result->proposedUnixTimestamp)->toBe(1768478400)
        ->and($result->differenceSeconds)->toBe(3600)
        ->and($result->isAmbiguous)->toBeFalse()
        ->and($result->evidence['sources'])->toBe($evidence->sources)
        ->and($result->evidence['assessment']['independently_verified'])
        ->toBeTrue();
});

test('een onafhankelijk geverifieerde correcte timestamp wordt als already correct geclassificeerd', function () {
    $item = classificationInventoryItem();

    $evidence = classificationHistoricalEvidence(
        $item,
        '2026-01-15 11:00:00',
        1768474800,
    );

    $result = classificationServiceWithVerifiedEvidence()->classify(
        $item,
        null,
        $evidence,
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::AlreadyCorrect)
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->isAmbiguous)->toBeFalse()
        ->and($result->evidence['sources'])->toBe($evidence->sources)
        ->and($result->evidence['assessment']['independently_verified'])
        ->toBeTrue();
});

test('tegenstrijdige historische bewijsvoering blokkeert een correctie', function () {
    $item = classificationInventoryItem();

    $evidence = classificationHistoricalEvidence(
        $item,
        contradictions: [
            'Een tweede bewijsbron vermeldt een afwijkend tijdstip.',
        ],
    );

    $result = classificationServiceWithVerifiedEvidence()->classify(
        $item,
        null,
        $evidence,
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::Uncertain)
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->isAmbiguous)->toBeFalse()
        ->and($result->evidence['contradictions'])
        ->toBe($evidence->contradictions)
        ->and($result->evidence['candidate_interpretations'][0]['independently_verified'])
        ->toBeFalse();
});

test('een negatieve identiteitscontrole blokkeert een correctie', function () {
    $item = classificationInventoryItem();

    $evidence = classificationHistoricalEvidence(
        $item,
        identityPassed: false,
    );

    $result = classificationServiceWithVerifiedEvidence()->classify(
        $item,
        null,
        $evidence,
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::Uncertain)
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->isAmbiguous)->toBeFalse()
        ->and($result->evidence['identity_checks'])
        ->toBe($evidence->identityChecks)
        ->and($result->evidence['candidate_interpretations'][0]['independently_verified'])
        ->toBeFalse();
});

test('een negatieve chronologiecontrole blokkeert een correctie', function () {
    $item = classificationInventoryItem();

    $evidence = classificationHistoricalEvidence(
        $item,
        chronologyChecks: [
            [
                'type' => 'timestamp_order',
                'reference' => 'test-001',
                'finding' => 'Het aanmaaktijdstip ligt na het wijzigingstijdstip.',
                'passed' => false,
            ],
        ],
    );

    $result = classificationServiceWithVerifiedEvidence()->classify(
        $item,
        null,
        $evidence,
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::Uncertain)
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->isAmbiguous)->toBeFalse()
        ->and($result->evidence['chronology_checks'])
        ->toBe($evidence->chronologyChecks)
        ->and($result->evidence['candidate_interpretations'][0]['independently_verified'])
        ->toBeFalse();
});

test('onvoldoende betrouwbare historische bewijsvoering blokkeert een correctie', function (string $reliability) {
    $item = classificationInventoryItem();

    $evidence = classificationHistoricalEvidence(
        $item,
        reliability: $reliability,
    );

    $result = classificationServiceWithVerifiedEvidence()->classify(
        $item,
        null,
        $evidence,
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::Uncertain)
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->isAmbiguous)->toBeFalse()
        ->and($result->evidence['sources'][0]['reliability'])
        ->toBe($reliability)
        ->and($result->evidence['candidate_interpretations'][0]['independently_verified'])
        ->toBeFalse();
})->with([
    'strong',
    'supporting',
    'insufficient',
    'context-dependent',
]);

test('een dubbelzinnige historische kloktijd blokkeert een correctie ondanks succesvolle verificatie', function () {
    $item = new TimestampInventoryItem(
        'mysql',
        'postzegels_test',
        'stamps',
        ['id' => '1'],
        'created_at',
        '2026-10-25 01:30:00',
        1792891800,
    );

    $evidence = classificationHistoricalEvidence(
        $item,
        '2026-10-25 02:30:00',
        1792895400,
    );

    $result = classificationServiceWithVerifiedEvidence()->classify(
        $item,
        'Europe/Amsterdam',
        $evidence,
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::Ambiguous)
        ->and($result->isAmbiguous)->toBeTrue()
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->evidence['candidate_interpretations'])->toHaveCount(3)
        ->and($result->evidence['candidate_interpretations'][2]['independently_verified'])
        ->toBeFalse();
});

test('een geverifieerd tijdstip buiten het MariaDB-timestampbereik wordt geweigerd', function (
    string $verifiedUtc,
    int $verifiedUnixTimestamp,
) {
    $item = classificationInventoryItem();

    $evidence = classificationHistoricalEvidence(
        $item,
        $verifiedUtc,
        $verifiedUnixTimestamp,
    );

    expect(fn () => classificationServiceWithVerifiedEvidence()->classify(
        $item,
        null,
        $evidence,
    ))->toThrow(
        InvalidArgumentException::class,
        'Het geverifieerde tijdstip valt buiten het ondersteunde MariaDB-timestampbereik.',
    );
})->with([
    'ondergrens' => ['1970-01-01 00:00:00', 0],
    'bovengrens' => ['2038-01-19 03:14:08', 2147483648],
]);

test('een geverifieerd tijdstip op de grens van het MariaDB-timestampbereik wordt geaccepteerd', function (
    string $verifiedUtc,
    int $verifiedUnixTimestamp,
) {
    $item = classificationInventoryItem();

    $evidence = classificationHistoricalEvidence(
        $item,
        $verifiedUtc,
        $verifiedUnixTimestamp,
    );

    $result = classificationServiceWithVerifiedEvidence()->classify(
        $item,
        null,
        $evidence,
    );

    expect($result->classification)
        ->toBe(TimestampCorrectionClassification::CorrectionRequired)
        ->and($result->proposedUtc)->toBe($verifiedUtc)
        ->and($result->proposedUnixTimestamp)->toBe($verifiedUnixTimestamp)
        ->and($result->differenceSeconds)
        ->toBe($verifiedUnixTimestamp - $item->originalUnixTimestamp)
        ->and($result->isAmbiguous)->toBeFalse();
})->with([
    'ondergrens' => ['1970-01-01 00:00:01', 1],
    'bovengrens' => ['2038-01-19 03:14:07', 2147483647],
]);
