<?php

use App\Services\TimestampConversionService;

test('een eenduidig historisch tijdstip wordt correct geconverteerd', function (
    string $originalUtc,
    string $timezone,
    string $expectedUtc,
    int $expectedOffset
) {
    $service = new TimestampConversionService;

    $result = $service->convert(
        strtotime($originalUtc.' UTC'),
        $timezone
    );

    expect($result->originalUtc)->toBe($originalUtc)
        ->and($result->originalUnixTimestamp)->toBe(strtotime($originalUtc.' UTC'))
        ->and($result->sourceTimezone)->toBe($timezone)
        ->and($result->historicalLocalTime)->toBe($expectedUtc)
        ->and($result->historicalOffsetSeconds)->toBe($expectedOffset)
        ->and($result->proposedUtc)->toBe($expectedUtc)
        ->and($result->proposedUnixTimestamp)->toBe(strtotime($expectedUtc.' UTC'))
        ->and($result->differenceSeconds)->toBe($expectedOffset)
        ->and($result->isAmbiguous)->toBeFalse()
        ->and($result->isNonexistent)->toBeFalse()
        ->and($result->candidateInterpretations)->toBe([
            [
                'utc' => $originalUtc,
                'unix_timestamp' => strtotime($originalUtc.' UTC'),
                'offset_seconds' => $expectedOffset,
            ],
        ]);
})->with([
    'Nederlandse wintertijd' => [
        '2026-01-15 12:00:00',
        'Europe/Amsterdam',
        '2026-01-15 13:00:00',
        3600,
    ],
    'Nederlandse zomertijd' => [
        '2026-07-15 12:00:00',
        'Europe/Amsterdam',
        '2026-07-15 14:00:00',
        7200,
    ],
    'UTC zonder tijdsverschil' => [
        '2026-07-15 12:00:00',
        'UTC',
        '2026-07-15 12:00:00',
        0,
    ],
    'Negatieve offset' => [
        '2026-01-15 12:00:00',
        'America/New_York',
        '2026-01-15 07:00:00',
        -18000,
    ],
    'Offset met halve uren' => [
        '2026-01-15 12:00:00',
        'Asia/Kolkata',
        '2026-01-15 17:30:00',
        19800,
    ],
]);

test('een dubbelzinnig historisch tijdstip levert geen correctievoorstel op', function (
    string $originalUtc,
    int $expectedOffset
) {
    $service = new TimestampConversionService;

    $result = $service->convert(
        strtotime($originalUtc.' UTC'),
        'Europe/Amsterdam'
    );

    expect($result->originalUtc)->toBe($originalUtc)
        ->and($result->historicalLocalTime)->toBe('2026-10-25 02:30:00')
        ->and($result->historicalOffsetSeconds)->toBe($expectedOffset)
        ->and($result->proposedUtc)->toBeNull()
        ->and($result->proposedUnixTimestamp)->toBeNull()
        ->and($result->differenceSeconds)->toBeNull()
        ->and($result->isAmbiguous)->toBeTrue()
        ->and($result->isNonexistent)->toBeFalse()
        ->and($result->candidateInterpretations)->toBe([
            [
                'utc' => '2026-10-25 00:30:00',
                'unix_timestamp' => 1792888200,
                'offset_seconds' => 7200,
            ],
            [
                'utc' => '2026-10-25 01:30:00',
                'unix_timestamp' => 1792891800,
                'offset_seconds' => 3600,
            ],
        ]);
})->with([
    'Eerste voorkomen tijdens zomertijd' => [
        '2026-10-25 00:30:00',
        7200,
    ],
    'Tweede voorkomen tijdens wintertijd' => [
        '2026-10-25 01:30:00',
        3600,
    ],
]);

test('een ongeldige tijdzone wordt geweigerd', function (string $timezone) {
    $service = new TimestampConversionService;

    expect(fn () => $service->convert(
        strtotime('2026-01-15 12:00:00 UTC'),
        $timezone
    ))->toThrow(
        InvalidArgumentException::class,
        'Ongeldige IANA-tijdzone: '.$timezone
    );
})->with([
    'Onbekende tijdzone' => ['Europe/Onbekend'],
    'Positieve UTC-offset' => ['+01:00'],
    'Negatieve UTC-offset' => ['-05:00'],
    'Lege tijdzone' => [''],
    'Onjuiste hoofdletters' => ['europe/amsterdam'],
]);

test('de conversie verwerkt de overgang naar zomertijd correct', function () {
    $service = new TimestampConversionService;

    $before = $service->convert(
        strtotime('2026-03-29 00:59:59 UTC'),
        'Europe/Amsterdam'
    );

    $after = $service->convert(
        strtotime('2026-03-29 01:00:00 UTC'),
        'Europe/Amsterdam'
    );

    expect($before->historicalLocalTime)->toBe('2026-03-29 01:59:59')
        ->and($before->differenceSeconds)->toBe(3600)
        ->and($before->isAmbiguous)->toBeFalse()
        ->and($before->isNonexistent)->toBeFalse();

    expect($after->historicalLocalTime)->toBe('2026-03-29 03:00:00')
        ->and($after->differenceSeconds)->toBe(7200)
        ->and($after->isAmbiguous)->toBeFalse()
        ->and($after->isNonexistent)->toBeFalse();
});

test('de conversie herkent de grenzen van dubbelzinnige kloktijden', function (
    string $originalUtc,
    bool $expectedAmbiguous
) {
    $service = new TimestampConversionService;

    $result = $service->convert(
        strtotime($originalUtc.' UTC'),
        'Europe/Amsterdam'
    );

    expect($result->isAmbiguous)->toBe($expectedAmbiguous)
        ->and($result->isNonexistent)->toBeFalse()
        ->and($result->candidateInterpretations)
        ->toHaveCount($expectedAmbiguous ? 2 : 1);
})->with([
    'Vlak voor dubbelzinnigheid' => ['2026-10-24 23:59:59', false],
    'Begin eerste voorkomen' => ['2026-10-25 00:00:00', true],
    'Einde eerste voorkomen' => ['2026-10-25 00:59:59', true],
    'Begin tweede voorkomen' => ['2026-10-25 01:00:00', true],
    'Einde tweede voorkomen' => ['2026-10-25 01:59:59', true],
    'Direct na dubbelzinnigheid' => ['2026-10-25 02:00:00', false],
]);
