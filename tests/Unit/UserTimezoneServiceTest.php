<?php

use App\Models\User;
use App\Services\TimezoneConversionService;
use App\Services\UserTimezoneService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->service = new UserTimezoneService(
        new TimezoneConversionService
    );
});

test('een nieuwe gebruiker heeft Amsterdam als standaard tijdzone', function () {
    $user = new User;

    expect($user->timezone)
        ->toBe('Europe/Amsterdam')
        ->and($this->service->resolveTimezone($user)->getName())
        ->toBe('Europe/Amsterdam');
});

test('de persoonlijke tijdzone van een gebruiker wordt correct bepaald', function (
    string $timezone
) {
    $user = new User;
    $user->timezone = $timezone;

    $result = $this->service->resolveTimezone($user);

    expect($result)
        ->toBeInstanceOf(DateTimeZone::class)
        ->and($result->getName())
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

test('een ongeldige persoonlijke tijdzone wordt door alle methoden geweigerd', function (
    string $timezone
) {
    $user = new User;
    $user->timezone = $timezone;

    $dateTime = CarbonImmutable::parse(
        '2026-07-15 12:00:00',
        'UTC'
    );

    expect(fn () => $this->service->resolveTimezone($user))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $this->service->toLocal($dateTime, $user))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $this->service->toUtc(
        '2026-07-15 12:00:00',
        $user
    ))->toThrow(InvalidArgumentException::class);

    expect(fn () => $this->service->format($dateTime, $user))
        ->toThrow(InvalidArgumentException::class);
})->with([
    '',
    'Europe/Onbekend',
    'Amsterdam',
    'europe/amsterdam',
    ' Europe/Amsterdam',
    'Europe/Amsterdam ',
    '+01:00',
]);

test('UTC wordt correct naar de persoonlijke tijdzone geconverteerd', function (
    string $utc,
    string $timezone,
    string $expected
) {
    $user = new User;
    $user->timezone = $timezone;

    $original = CarbonImmutable::parse($utc, 'UTC');

    $result = $this->service->toLocal($original, $user);

    expect($result)
        ->toBeInstanceOf(CarbonImmutable::class)
        ->and($result->format('Y-m-d H:i:s'))
        ->toBe($expected)
        ->and($result->getTimezone()->getName())
        ->toBe($timezone)
        ->and($result->getTimestamp())
        ->toBe($original->getTimestamp());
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
        '2026-07-15 12:00:00',
        'Asia/Tokyo',
        '2026-07-15 21:00:00',
    ],
    'Sydney' => [
        '2026-07-15 12:00:00',
        'Australia/Sydney',
        '2026-07-15 22:00:00',
    ],
    'Kathmandu' => [
        '2026-07-15 12:00:00',
        'Asia/Kathmandu',
        '2026-07-15 17:45:00',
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
        '2026-07-15 12:00:00',
        'UTC',
        '2026-07-15 12:00:00',
    ],
]);

test('persoonlijke lokale tijd wordt correct naar UTC geconverteerd', function (
    string $local,
    string $timezone,
    string $expected
) {
    $user = new User;
    $user->timezone = $timezone;

    $result = $this->service->toUtc($local, $user);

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
        '2026-07-15 21:00:00',
        'Asia/Tokyo',
        '2026-07-15 12:00:00',
    ],
    'Kathmandu' => [
        '2026-07-15 17:45:00',
        'Asia/Kathmandu',
        '2026-07-15 12:00:00',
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
        '2026-07-15 12:00:00',
        'UTC',
        '2026-07-15 12:00:00',
    ],
]);

test('een datumobject met een andere brontijdzone wordt correct geconverteerd', function () {
    $user = new User;
    $user->timezone = 'Asia/Tokyo';

    $original = CarbonImmutable::parse(
        '2026-07-15 14:00:00',
        'Europe/Amsterdam'
    );

    $result = $this->service->toLocal($original, $user);

    expect($result->format('Y-m-d H:i:s'))
        ->toBe('2026-07-15 21:00:00')
        ->and($result->getTimestamp())
        ->toBe($original->getTimestamp());
});

test('een muteerbaar datumobject wordt niet gewijzigd', function () {
    $user = new User;
    $user->timezone = 'Europe/Amsterdam';

    $original = Carbon::parse(
        '2026-07-15 12:00:00',
        'UTC'
    );

    $result = $this->service->toLocal($original, $user);

    expect($original->format('Y-m-d H:i:s'))
        ->toBe('2026-07-15 12:00:00')
        ->and($original->getTimezone()->getName())
        ->toBe('UTC')
        ->and($result)
        ->toBeInstanceOf(CarbonImmutable::class)
        ->and($result->format('Y-m-d H:i:s'))
        ->toBe('2026-07-15 14:00:00');
});

test('een datumobject behoudt zijn microseconden bij lokale conversie', function () {
    $user = new User;
    $user->timezone = 'Europe/Amsterdam';

    $original = CarbonImmutable::parse(
        '2026-07-15 12:00:00.123456',
        'UTC'
    );

    $result = $this->service->toLocal($original, $user);

    expect($result->format('Y-m-d H:i:s.u'))
        ->toBe('2026-07-15 14:00:00.123456')
        ->and($original->format('Y-m-d H:i:s.u'))
        ->toBe('2026-07-15 12:00:00.123456');
});

test('een dubbelzinnig persoonlijk lokaal tijdstip wordt geweigerd', function (
    string $local,
    string $timezone
) {
    $user = new User;
    $user->timezone = $timezone;

    expect(fn () => $this->service->toUtc($local, $user))
        ->toThrow(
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

test('een niet bestaand persoonlijk lokaal tijdstip wordt geweigerd', function (
    string $local,
    string $timezone
) {
    $user = new User;
    $user->timezone = $timezone;

    expect(fn () => $this->service->toUtc($local, $user))
        ->toThrow(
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

test('ongeldige persoonlijke lokale datums en tijden worden geweigerd', function (
    string $local
) {
    $user = new User;

    expect(fn () => $this->service->toUtc($local, $user))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'lege invoer' => [''],
    'alleen datum' => ['2026-07-15'],
    'ontbrekende seconden' => ['2026-07-15 12:00'],
    'ISO formaat' => ['2026-07-15T12:00:00'],
    'tijdzone in invoer' => ['2026-07-15 12:00:00+02:00'],
    'ongeldige kalenderdatum' => ['2026-02-29 12:00:00'],
    'ongeldig uur' => ['2026-07-15 24:00:00'],
]);

test('een persoonlijke timestamp wordt met het standaardformaat weergegeven', function () {
    $user = new User;

    $dateTime = CarbonImmutable::parse(
        '2026-07-15 12:30:45',
        'UTC'
    );

    expect($this->service->format($dateTime, $user))
        ->toBe('2026-07-15 14:30:45');
});

test('een persoonlijke timestamp ondersteunt aangepaste weergaveformaten', function (
    string $format,
    string $expected
) {
    $user = new User;
    $user->timezone = 'Europe/Amsterdam';

    $dateTime = CarbonImmutable::parse(
        '2026-07-15 12:30:45',
        'UTC'
    );

    expect($this->service->format($dateTime, $user, $format))
        ->toBe($expected);
})->with([
    'standaardformaat' => [
        'Y-m-d H:i:s',
        '2026-07-15 14:30:45',
    ],
    'Nederlandse datum en tijd' => [
        'd-m-Y H:i:s',
        '15-07-2026 14:30:45',
    ],
    'zonder seconden' => [
        'd-m-Y H:i',
        '15-07-2026 14:30',
    ],
    'alleen tijd' => [
        'H:i',
        '14:30',
    ],
    'tijdzoneafkorting' => [
        'Y-m-d H:i:s T',
        '2026-07-15 14:30:45 CEST',
    ],
    'tijdzoneoffset' => [
        'Y-m-d H:i:s P',
        '2026-07-15 14:30:45 +02:00',
    ],
    'IANA tijdzone' => [
        'Y-m-d H:i:s e',
        '2026-07-15 14:30:45 Europe/Amsterdam',
    ],
]);

test('formattering houdt rekening met de persoonlijke wintertijd', function () {
    $user = new User;

    $dateTime = CarbonImmutable::parse(
        '2026-01-15 12:30:45',
        'UTC'
    );

    expect($this->service->format(
        $dateTime,
        $user,
        'Y-m-d H:i:s T P'
    ))->toBe('2026-01-15 13:30:45 CET +01:00');
});

test('formattering wijzigt een muteerbaar datumobject niet', function () {
    $user = new User;

    $original = Carbon::parse(
        '2026-07-15 12:30:45',
        'UTC'
    );

    $result = $this->service->format($original, $user);

    expect($result)
        ->toBe('2026-07-15 14:30:45')
        ->and($original->format('Y-m-d H:i:s'))
        ->toBe('2026-07-15 12:30:45')
        ->and($original->getTimezone()->getName())
        ->toBe('UTC');
});

test('verschillende gebruikers behouden hun eigen persoonlijke tijdzone', function () {
    $amsterdamUser = new User;
    $amsterdamUser->timezone = 'Europe/Amsterdam';

    $newYorkUser = new User;
    $newYorkUser->timezone = 'America/New_York';

    $tokyoUser = new User;
    $tokyoUser->timezone = 'Asia/Tokyo';

    $dateTime = CarbonImmutable::parse(
        '2026-07-15 12:00:00',
        'UTC'
    );

    expect($this->service->format($dateTime, $amsterdamUser))
        ->toBe('2026-07-15 14:00:00')
        ->and($this->service->format($dateTime, $newYorkUser))
        ->toBe('2026-07-15 08:00:00')
        ->and($this->service->format($dateTime, $tokyoUser))
        ->toBe('2026-07-15 21:00:00')
        ->and($this->service->format($dateTime, $amsterdamUser))
        ->toBe('2026-07-15 14:00:00');
});

test('verschillende gebruikers kunnen hetzelfde lokale tijdstip naar verschillende UTC tijdstippen converteren', function () {
    $amsterdamUser = new User;
    $amsterdamUser->timezone = 'Europe/Amsterdam';

    $newYorkUser = new User;
    $newYorkUser->timezone = 'America/New_York';

    $local = '2026-07-15 12:00:00';

    expect($this->service->toUtc(
        $local,
        $amsterdamUser
    )->format('Y-m-d H:i:s'))
        ->toBe('2026-07-15 10:00:00')
        ->and($this->service->toUtc(
            $local,
            $newYorkUser
        )->format('Y-m-d H:i:s'))
        ->toBe('2026-07-15 16:00:00');
});

test('een gewijzigde persoonlijke tijdzone wordt onmiddellijk toegepast', function () {
    $user = new User;
    $user->timezone = 'Europe/Amsterdam';

    $dateTime = CarbonImmutable::parse(
        '2026-07-15 12:00:00',
        'UTC'
    );

    expect($this->service->format($dateTime, $user))
        ->toBe('2026-07-15 14:00:00');

    $user->timezone = 'Asia/Tokyo';

    expect($this->service->resolveTimezone($user)->getName())
        ->toBe('Asia/Tokyo')
        ->and($this->service->format($dateTime, $user))
        ->toBe('2026-07-15 21:00:00')
        ->and($this->service->toUtc(
            '2026-07-15 21:00:00',
            $user
        )->format('Y-m-d H:i:s'))
        ->toBe('2026-07-15 12:00:00');
});

test('persoonlijke tijdzoneconversies wijzigen de globale PHP tijdzone niet', function () {
    $originalTimezone = date_default_timezone_get();

    $user = new User;
    $user->timezone = 'Asia/Tokyo';

    $dateTime = CarbonImmutable::parse(
        '2026-07-15 12:00:00',
        'UTC'
    );

    $this->service->resolveTimezone($user);

    $this->service->toLocal($dateTime, $user);

    $this->service->toUtc(
        '2026-07-15 21:00:00',
        $user
    );

    $this->service->format($dateTime, $user);

    expect(date_default_timezone_get())
        ->toBe($originalTimezone);
});

test('persoonlijke tijdzoneconversies wijzigen het gebruikersmodel niet', function () {
    $user = new User;
    $user->timezone = 'Europe/Amsterdam';

    $originalAttributes = $user->getAttributes();
    $originalDirty = $user->getDirty();

    $dateTime = CarbonImmutable::parse(
        '2026-07-15 12:00:00',
        'UTC'
    );

    $this->service->resolveTimezone($user);

    $this->service->toLocal($dateTime, $user);

    $this->service->toUtc(
        '2026-07-15 14:00:00',
        $user
    );

    $this->service->format($dateTime, $user);

    expect($user->getAttributes())
        ->toBe($originalAttributes)
        ->and($user->getDirty())
        ->toBe($originalDirty)
        ->and($user->exists)
        ->toBeFalse();
});

test('een persoonlijke tijdzoneconversie kan verliesvrij worden teruggedraaid', function (
    string $timezone
) {
    $user = new User;
    $user->timezone = $timezone;

    $original = CarbonImmutable::parse(
        '2026-07-15 12:30:45',
        'UTC'
    );

    $local = $this->service->toLocal($original, $user);

    $result = $this->service->toUtc(
        $local->format('Y-m-d H:i:s'),
        $user
    );

    expect($result->getTimestamp())
        ->toBe($original->getTimestamp())
        ->and($result->format('Y-m-d H:i:s'))
        ->toBe($original->format('Y-m-d H:i:s'))
        ->and($result->getTimezone()->getName())
        ->toBe('UTC');
})->with([
    'UTC',
    'Europe/Amsterdam',
    'Europe/London',
    'America/New_York',
    'Asia/Tokyo',
    'Australia/Sydney',
    'Asia/Kathmandu',
]);

test('het huidige persoonlijke tijdstip en de lokale datum worden correct bepaald', function (
    string $utc,
    string $timezone,
    string $expected
) {
    $user = new User;
    $user->timezone = $timezone;

    $frozenTime = CarbonImmutable::parse($utc, 'UTC');

    CarbonImmutable::setTestNow($frozenTime);

    try {
        $result = $this->service->now($user);

        expect($result)
            ->toBeInstanceOf(CarbonImmutable::class)
            ->and($result->format('Y-m-d H:i:s'))
            ->toBe($expected)
            ->and($result->getTimezone()->getName())
            ->toBe($timezone)
            ->and($result->getTimestamp())
            ->toBe($frozenTime->getTimestamp())
            ->and($this->service->today($user))
            ->toBe(substr($expected, 0, 10));
    } finally {
        CarbonImmutable::setTestNow();
    }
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
        '2026-07-15 12:00:00',
        'Asia/Tokyo',
        '2026-07-15 21:00:00',
    ],
    'Kathmandu' => [
        '2026-07-15 12:00:00',
        'Asia/Kathmandu',
        '2026-07-15 17:45:00',
    ],
    'Adelaide wintertijd' => [
        '2026-07-15 12:00:00',
        'Australia/Adelaide',
        '2026-07-15 21:30:00',
    ],
    'UTC' => [
        '2026-07-15 12:00:00',
        'UTC',
        '2026-07-15 12:00:00',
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
    'volgende kalendermaand' => [
        '2026-01-31 23:30:00',
        'Europe/Amsterdam',
        '2026-02-01 00:30:00',
    ],
    'vorige kalendermaand' => [
        '2026-02-01 02:00:00',
        'America/New_York',
        '2026-01-31 21:00:00',
    ],
    'volgend kalenderjaar' => [
        '2026-12-31 23:30:00',
        'Europe/Amsterdam',
        '2027-01-01 00:30:00',
    ],
    'vorig kalenderjaar' => [
        '2027-01-01 02:00:00',
        'America/New_York',
        '2026-12-31 21:00:00',
    ],
    'schrikkeldag' => [
        '2028-02-28 23:30:00',
        'Europe/Amsterdam',
        '2028-02-29 00:30:00',
    ],
    'vlak voor overgang naar zomertijd' => [
        '2026-03-29 00:59:59',
        'Europe/Amsterdam',
        '2026-03-29 01:59:59',
    ],
    'direct na overgang naar zomertijd' => [
        '2026-03-29 01:00:00',
        'Europe/Amsterdam',
        '2026-03-29 03:00:00',
    ],
    'eerste voorkomen dubbelzinnig wintertijdstip' => [
        '2026-10-25 00:30:00',
        'Europe/Amsterdam',
        '2026-10-25 02:30:00',
    ],
    'tweede voorkomen dubbelzinnig wintertijdstip' => [
        '2026-10-25 01:30:00',
        'Europe/Amsterdam',
        '2026-10-25 02:30:00',
    ],
]);

test('het huidige persoonlijke tijdstip behoudt zijn microseconden', function () {
    $user = new User;

    CarbonImmutable::setTestNow(
        CarbonImmutable::parse(
            '2026-07-15 12:30:45.123456',
            'UTC'
        )
    );

    try {
        expect($this->service->now($user)->format('Y-m-d H:i:s.u'))
            ->toBe('2026-07-15 14:30:45.123456');
    } finally {
        CarbonImmutable::setTestNow();
    }
});

test('verschillende gebruikers kunnen tegelijkertijd een verschillende lokale datum hebben', function () {
    $amsterdamUser = new User;
    $amsterdamUser->timezone = 'Europe/Amsterdam';

    $newYorkUser = new User;
    $newYorkUser->timezone = 'America/New_York';

    $tokyoUser = new User;
    $tokyoUser->timezone = 'Asia/Tokyo';

    CarbonImmutable::setTestNow(
        CarbonImmutable::parse(
            '2026-12-31 23:30:00',
            'UTC'
        )
    );

    try {
        expect($this->service->today($amsterdamUser))
            ->toBe('2027-01-01')
            ->and($this->service->today($newYorkUser))
            ->toBe('2026-12-31')
            ->and($this->service->today($tokyoUser))
            ->toBe('2027-01-01')
            ->and($this->service->today($amsterdamUser))
            ->toBe('2027-01-01');
    } finally {
        CarbonImmutable::setTestNow();
    }
});

test('een gewijzigde persoonlijke tijdzone wordt onmiddellijk toegepast op de huidige datum', function () {
    $user = new User;
    $user->timezone = 'Europe/Amsterdam';

    CarbonImmutable::setTestNow(
        CarbonImmutable::parse(
            '2026-12-31 23:30:00',
            'UTC'
        )
    );

    try {
        expect($this->service->today($user))
            ->toBe('2027-01-01');

        $user->timezone = 'America/New_York';

        expect($this->service->today($user))
            ->toBe('2026-12-31')
            ->and($this->service->now($user)->format('H:i:s'))
            ->toBe('18:30:00');
    } finally {
        CarbonImmutable::setTestNow();
    }
});

test('een ongeldige persoonlijke tijdzone wordt ook bij now en today geweigerd', function (
    string $timezone
) {
    $user = new User;
    $user->timezone = $timezone;

    expect(fn () => $this->service->now($user))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $this->service->today($user))
        ->toThrow(InvalidArgumentException::class);
})->with([
    '',
    'Europe/Onbekend',
    'Amsterdam',
    'europe/amsterdam',
    ' Europe/Amsterdam',
    'Europe/Amsterdam ',
    '+01:00',
]);

test('now en today wijzigen de globale PHP tijdzone niet', function () {
    $originalTimezone = date_default_timezone_get();

    $user = new User;
    $user->timezone = 'Asia/Tokyo';

    $this->service->now($user);
    $this->service->today($user);

    expect(date_default_timezone_get())
        ->toBe($originalTimezone);
});

test('now en today wijzigen het gebruikersmodel niet', function () {
    $user = new User;
    $user->timezone = 'Asia/Tokyo';

    $originalAttributes = $user->getAttributes();
    $originalDirty = $user->getDirty();

    $this->service->now($user);
    $this->service->today($user);

    expect($user->getAttributes())
        ->toBe($originalAttributes)
        ->and($user->getDirty())
        ->toBe($originalDirty)
        ->and($user->exists)
        ->toBeFalse();
});

test('now en today behouden het oorspronkelijke gesimuleerde UTC tijdstip', function () {
    $user = new User;
    $user->timezone = 'Asia/Tokyo';

    $frozenTime = CarbonImmutable::parse(
        '2026-12-31 23:30:00.123456',
        'UTC'
    );

    CarbonImmutable::setTestNow($frozenTime);

    try {
        $this->service->now($user);
        $this->service->today($user);

        expect(CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u'))
            ->toBe('2026-12-31 23:30:00.123456')
            ->and($frozenTime->getTimezone()->getName())
            ->toBe('UTC')
            ->and($frozenTime->format('Y-m-d H:i:s.u'))
            ->toBe('2026-12-31 23:30:00.123456');
    } finally {
        CarbonImmutable::setTestNow();
    }
});
