<?php

use App\Services\TimezoneConversionService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->service = new TimezoneConversionService;
});

test('beschikbare tijdzones bevatten de belangrijkste IANA tijdzones', function () {
    $timezones = $this->service->availableTimezones();

    expect($timezones)
        ->toContain('UTC')
        ->toContain('Europe/Amsterdam')
        ->toContain('Europe/London')
        ->toContain('America/New_York')
        ->toContain('Asia/Tokyo')
        ->toContain('Australia/Sydney');
});

test('beschikbare tijdzones zijn alfabetisch gesorteerd en uniek', function () {
    $timezones = $this->service->availableTimezones();

    $sorted = $timezones;

    sort($sorted, SORT_STRING);

    expect($timezones)
        ->toBe($sorted)
        ->toBe(array_values(array_unique($timezones)));
});

test('geldige IANA tijdzones worden geaccepteerd', function (string $timezone) {
    expect($this->service->isValidTimezone($timezone))
        ->toBeTrue();

    expect($this->service->validateTimezone($timezone))
        ->toBeInstanceOf(DateTimeZone::class)
        ->and($this->service->validateTimezone($timezone)->getName())
        ->toBe($timezone);
})->with([
    'UTC',
    'Europe/Amsterdam',
    'Europe/London',
    'America/New_York',
    'Asia/Tokyo',
    'Australia/Sydney',
    'Asia/Kathmandu',
]);

test('ongeldige tijdzones worden geweigerd', function (string $timezone) {
    expect($this->service->isValidTimezone($timezone))
        ->toBeFalse();

    expect(fn () => $this->service->validateTimezone($timezone))
        ->toThrow(InvalidArgumentException::class);
})->with([
    '',
    'Europe/Onbekend',
    'Amsterdam',
    'europe/amsterdam',
    ' Europe/Amsterdam',
    'Europe/Amsterdam ',
    '+01:00',
    'GMT+2',
]);

test('UTC wordt correct naar lokale tijd geconverteerd', function (
    string $utc,
    string $timezone,
    string $expected
) {
    $original = CarbonImmutable::parse($utc, 'UTC');

    $result = $this->service->toLocal(
        $original,
        $timezone
    );

    expect($result)
        ->toBeInstanceOf(CarbonImmutable::class)
        ->and($result->format('Y-m-d H:i:s'))
        ->toBe($expected)
        ->and($result->getTimestamp())
        ->toBe($original->getTimestamp())
        ->and($result->getTimezone()->getName())
        ->toBe($timezone);
})->with([
    'Amsterdam wintertijd' => [
        '2026-01-15 12:00:00',
        'Europe/Amsterdam',
        '2026-01-15 13:00:00',
    ],
    'Amsterdam zomertijd' => [
        '2026-07-15 12:00:00',
        'Europe/Amsterdam',
        '2026-07-15 14:00:00',
    ],
    'Londen wintertijd' => [
        '2026-01-15 12:00:00',
        'Europe/London',
        '2026-01-15 12:00:00',
    ],
    'Londen zomertijd' => [
        '2026-07-15 12:00:00',
        'Europe/London',
        '2026-07-15 13:00:00',
    ],
    'New York wintertijd' => [
        '2026-01-15 12:00:00',
        'America/New_York',
        '2026-01-15 07:00:00',
    ],
    'New York zomertijd' => [
        '2026-07-15 12:00:00',
        'America/New_York',
        '2026-07-15 08:00:00',
    ],
    'Tokyo' => [
        '2026-01-15 12:00:00',
        'Asia/Tokyo',
        '2026-01-15 21:00:00',
    ],
    'Sydney januari' => [
        '2026-01-15 12:00:00',
        'Australia/Sydney',
        '2026-01-15 23:00:00',
    ],
    'Sydney juli' => [
        '2026-07-15 12:00:00',
        'Australia/Sydney',
        '2026-07-15 22:00:00',
    ],
    'Kathmandu' => [
        '2026-01-15 12:00:00',
        'Asia/Kathmandu',
        '2026-01-15 17:45:00',
    ],
    'volgende kalenderdag' => [
        '2026-01-15 23:30:00',
        'Europe/Amsterdam',
        '2026-01-16 00:30:00',
    ],
    'vorige kalenderdag' => [
        '2026-01-15 02:00:00',
        'America/New_York',
        '2026-01-14 21:00:00',
    ],
    'UTC blijft UTC' => [
        '2026-01-15 12:00:00',
        'UTC',
        '2026-01-15 12:00:00',
    ],
]);

test('lokale tijd wordt correct naar UTC geconverteerd', function (
    string $local,
    string $timezone,
    string $expected
) {
    $result = $this->service->toUtc(
        $local,
        $timezone
    );

    expect($result)
        ->toBeInstanceOf(CarbonImmutable::class)
        ->and($result->format('Y-m-d H:i:s'))
        ->toBe($expected)
        ->and($result->getTimezone()->getName())
        ->toBe('UTC');
})->with([
    'Amsterdam wintertijd' => [
        '2026-01-15 13:00:00',
        'Europe/Amsterdam',
        '2026-01-15 12:00:00',
    ],
    'Amsterdam zomertijd' => [
        '2026-07-15 14:00:00',
        'Europe/Amsterdam',
        '2026-07-15 12:00:00',
    ],
    'New York wintertijd' => [
        '2026-01-15 07:00:00',
        'America/New_York',
        '2026-01-15 12:00:00',
    ],
    'New York zomertijd' => [
        '2026-07-15 08:00:00',
        'America/New_York',
        '2026-07-15 12:00:00',
    ],
    'Tokyo' => [
        '2026-01-15 21:00:00',
        'Asia/Tokyo',
        '2026-01-15 12:00:00',
    ],
    'Kathmandu' => [
        '2026-01-15 17:45:00',
        'Asia/Kathmandu',
        '2026-01-15 12:00:00',
    ],
    'vorige kalenderdag' => [
        '2026-01-16 00:30:00',
        'Europe/Amsterdam',
        '2026-01-15 23:30:00',
    ],
    'volgende kalenderdag' => [
        '2026-01-14 21:00:00',
        'America/New_York',
        '2026-01-15 02:00:00',
    ],
    'UTC blijft UTC' => [
        '2026-01-15 12:00:00',
        'UTC',
        '2026-01-15 12:00:00',
    ],
]);

test('een muteerbaar Carbon object wordt niet gewijzigd', function () {
    $original = Carbon::parse(
        '2026-07-15 12:00:00',
        'UTC'
    );

    $result = $this->service->toLocal(
        $original,
        'Europe/Amsterdam'
    );

    expect($original->format('Y-m-d H:i:s'))
        ->toBe('2026-07-15 12:00:00')
        ->and($original->getTimezone()->getName())
        ->toBe('UTC')
        ->and($result->format('Y-m-d H:i:s'))
        ->toBe('2026-07-15 14:00:00');
});

test('een dubbelzinnig lokaal tijdstip wordt geweigerd', function (
    string $local,
    string $timezone
) {
    expect(fn () => $this->service->toUtc(
        $local,
        $timezone
    ))->toThrow(
        InvalidArgumentException::class,
        'Het lokale tijdstip is dubbelzinnig in deze tijdzone.'
    );
})->with([
    'Amsterdam' => [
        '2026-10-25 02:30:00',
        'Europe/Amsterdam',
    ],
    'New York' => [
        '2026-11-01 01:30:00',
        'America/New_York',
    ],
]);

test('een niet bestaand lokaal tijdstip wordt geweigerd', function (
    string $local,
    string $timezone
) {
    expect(fn () => $this->service->toUtc(
        $local,
        $timezone
    ))->toThrow(
        InvalidArgumentException::class,
        'Het lokale tijdstip bestaat niet in deze tijdzone.'
    );
})->with([
    'Amsterdam' => [
        '2026-03-29 02:30:00',
        'Europe/Amsterdam',
    ],
    'New York' => [
        '2026-03-08 02:30:00',
        'America/New_York',
    ],
    'overgeslagen kalenderdag in Samoa' => [
        '2011-12-30 12:00:00',
        'Pacific/Apia',
    ],
]);

test('een dubbelzinnig tijdstip heeft twee mogelijke UTC interpretaties', function () {
    $candidates = $this->service->findCandidateInterpretations(
        '2026-10-25 02:30:00',
        new DateTimeZone('Europe/Amsterdam')
    );

    expect($candidates)->toBe([
        [
            'utc' => '2026-10-25 00:30:00',
            'unix_timestamp' => CarbonImmutable::parse(
                '2026-10-25 00:30:00',
                'UTC'
            )->getTimestamp(),
            'offset_seconds' => 7200,
        ],
        [
            'utc' => '2026-10-25 01:30:00',
            'unix_timestamp' => CarbonImmutable::parse(
                '2026-10-25 01:30:00',
                'UTC'
            )->getTimestamp(),
            'offset_seconds' => 3600,
        ],
    ]);
});

test('een niet bestaand tijdstip heeft geen UTC interpretaties', function () {
    $candidates = $this->service->findCandidateInterpretations(
        '2026-03-29 02:30:00',
        new DateTimeZone('Europe/Amsterdam')
    );

    expect($candidates)->toBe([]);
});

test('een normaal lokaal tijdstip heeft precies een UTC interpretatie', function () {
    $candidates = $this->service->findCandidateInterpretations(
        '2026-01-15 13:00:00',
        new DateTimeZone('Europe/Amsterdam')
    );

    expect($candidates)
        ->toHaveCount(1)
        ->and($candidates[0]['utc'])
        ->toBe('2026-01-15 12:00:00')
        ->and($candidates[0]['offset_seconds'])
        ->toBe(3600);
});

test('ongeldige lokale datums en tijden worden geweigerd', function (
    string $local
) {
    expect(fn () => $this->service->toUtc(
        $local,
        'Europe/Amsterdam'
    ))->toThrow(InvalidArgumentException::class);
})->with([
    'lege invoer' => [''],
    'alleen datum' => ['2026-01-15'],
    'ontbrekende seconden' => ['2026-01-15 12:00'],
    'verkeerde volgorde' => ['15-01-2026 12:00:00'],
    'ISO formaat' => ['2026-01-15T12:00:00'],
    'tijdzone in invoer' => ['2026-01-15 12:00:00+01:00'],
    'ongeldige maand' => ['2026-13-15 12:00:00'],
    'ongeldige dag' => ['2026-04-31 12:00:00'],
    'ongeldige schrikkeldag' => ['2026-02-29 12:00:00'],
    'ongeldig uur' => ['2026-01-15 24:00:00'],
    'ongeldige minuten' => ['2026-01-15 12:60:00'],
    'ongeldige seconden' => ['2026-01-15 12:00:60'],
    'voorloopspatie' => [' 2026-01-15 12:00:00'],
    'afsluitende spatie' => ['2026-01-15 12:00:00 '],
]);

test('een geldige schrikkeldag wordt geaccepteerd', function () {
    $result = $this->service->toUtc(
        '2028-02-29 12:00:00',
        'Europe/Amsterdam'
    );

    expect($result->format('Y-m-d H:i:s'))
        ->toBe('2028-02-29 11:00:00');
});

test('conversies weigeren een ongeldige tijdzone', function () {
    expect(fn () => $this->service->toLocal(
        CarbonImmutable::parse('2026-01-15 12:00:00', 'UTC'),
        'Europe/Onbekend'
    ))->toThrow(InvalidArgumentException::class);

    expect(fn () => $this->service->toUtc(
        '2026-01-15 12:00:00',
        'Europe/Onbekend'
    ))->toThrow(InvalidArgumentException::class);
});

test('tijdzoneconversies wijzigen de globale PHP tijdzone niet', function () {
    $originalTimezone = date_default_timezone_get();

    $this->service->toLocal(
        CarbonImmutable::parse('2026-01-15 12:00:00', 'UTC'),
        'Asia/Tokyo'
    );

    $this->service->toUtc(
        '2026-01-15 12:00:00',
        'America/New_York'
    );

    expect(date_default_timezone_get())
        ->toBe($originalTimezone);
});

test('historische IANA aliassen worden geaccepteerd indien beschikbaar', function () {
    $aliases = array_diff(
        DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),
        DateTimeZone::listIdentifiers(DateTimeZone::ALL)
    );

    foreach ($aliases as $alias) {
        expect($this->service->isValidTimezone($alias))
            ->toBeTrue();
    }

    expect($this->service->isValidTimezone('US/Eastern'))
        ->toBe(in_array(
            'US/Eastern',
            DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),
            true
        ));
});
