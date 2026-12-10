<?php

use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

test('de lokale datetime component toont het tijdstip in de persoonlijke tijdzone', function (
    string $timezone,
    string $utc,
    string $expected,
    string $offset
) {
    $user = User::factory()->create();
    $user->timezone = $timezone;
    $user->save();

    $this->actingAs($user);

    $value = CarbonImmutable::parse($utc, 'UTC');

    $html = Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $value]
    );

    expect($html)
        ->toContain('<time')
        ->toContain($expected)
        ->toContain(
            'datetime="'.$value->format('Y-m-d\TH:i:s.u\Z').'"'
        )
        ->toContain(
            'title="'.$timezone.' (UTC'.$offset.')"'
        )
        ->toContain('</time>');
})->with([
    'Amsterdam wintertijd' => [
        'Europe/Amsterdam',
        '2026-01-15 12:30:45',
        '15-01-2026 13:30:45',
        '+01:00',
    ],
    'Amsterdam zomertijd' => [
        'Europe/Amsterdam',
        '2026-07-15 12:30:45',
        '15-07-2026 14:30:45',
        '+02:00',
    ],
    'New York wintertijd' => [
        'America/New_York',
        '2026-01-15 12:30:45',
        '15-01-2026 07:30:45',
        '-05:00',
    ],
    'New York zomertijd' => [
        'America/New_York',
        '2026-07-15 12:30:45',
        '15-07-2026 08:30:45',
        '-04:00',
    ],
    'Tokyo' => [
        'Asia/Tokyo',
        '2026-07-15 12:30:45',
        '15-07-2026 21:30:45',
        '+09:00',
    ],
    'Kathmandu' => [
        'Asia/Kathmandu',
        '2026-07-15 12:30:45',
        '15-07-2026 18:15:45',
        '+05:45',
    ],
    'Adelaide' => [
        'Australia/Adelaide',
        '2026-07-15 12:30:45',
        '15-07-2026 22:00:45',
        '+09:30',
    ],
    'UTC' => [
        'UTC',
        '2026-07-15 12:30:45',
        '15-07-2026 12:30:45',
        '+00:00',
    ],
    'volgende kalenderdag' => [
        'Europe/Amsterdam',
        '2026-01-15 23:30:00',
        '16-01-2026 00:30:00',
        '+01:00',
    ],
    'vorige kalenderdag' => [
        'America/New_York',
        '2026-01-15 02:00:00',
        '14-01-2026 21:00:00',
        '-05:00',
    ],
    'volgend kalenderjaar' => [
        'Europe/Amsterdam',
        '2026-12-31 23:30:00',
        '01-01-2027 00:30:00',
        '+01:00',
    ],
    'vorig kalenderjaar' => [
        'America/New_York',
        '2027-01-01 02:00:00',
        '31-12-2026 21:00:00',
        '-05:00',
    ],
]);

test('de lokale datetime component ondersteunt aangepaste weergaveformaten', function (
    string $format,
    string $expected
) {
    $user = User::factory()->create();

    $this->actingAs($user);

    $value = CarbonImmutable::parse(
        '2026-07-15 12:30:45',
        'UTC'
    );

    $html = Blade::render(
        '<x-datetime.local :value="$value" :format="$format" />',
        [
            'value' => $value,
            'format' => $format,
        ]
    );

    expect($html)
        ->toContain('>'.$expected.'</time>')
        ->toContain('datetime="2026-07-15T12:30:45.000000Z"');
})->with([
    'zonder seconden' => [
        'd-m-Y H:i',
        '15-07-2026 14:30',
    ],
    'met seconden' => [
        'd-m-Y H:i:s',
        '15-07-2026 14:30:45',
    ],
    'alleen tijd' => [
        'H:i',
        '14:30',
    ],
    'ISO datum en tijd' => [
        'Y-m-d H:i:s',
        '2026-07-15 14:30:45',
    ],
    'met UTC offset' => [
        'd-m-Y H:i:s P',
        '15-07-2026 14:30:45 +02:00',
    ],
]);

test('de lokale datetime component toont een standaard placeholder bij een ontbrekend tijdstip', function () {
    $this->actingAs(User::factory()->create());

    $html = Blade::render(
        '<x-datetime.local :value="null" />'
    );

    expect(trim($html))
        ->toBe('—')
        ->and($html)
        ->not->toContain('<time');
});

test('de lokale datetime component ondersteunt een aangepaste placeholder', function () {
    $this->actingAs(User::factory()->create());

    $html = Blade::render(
        '<x-datetime.local :value="null" placeholder="Onbekend" />'
    );

    expect(trim($html))
        ->toBe('Onbekend')
        ->and($html)
        ->not->toContain('<time');
});

test('de lokale datetime component ondersteunt een ontbrekende value eigenschap', function () {
    $this->actingAs(User::factory()->create());

    $html = Blade::render('<x-datetime.local />');

    expect(trim($html))->toBe('—');
});

test('de lokale datetime component ondersteunt aanvullende HTML attributen', function () {
    $this->actingAs(User::factory()->create());

    $value = CarbonImmutable::parse(
        '2026-07-15 12:30:45',
        'UTC'
    );

    $html = Blade::render(
        '<x-datetime.local
            :value="$value"
            class="font-medium text-zinc-900"
            id="history-timestamp"
            data-testid="local-datetime"
        />',
        ['value' => $value]
    );

    expect($html)
        ->toContain('class="font-medium text-zinc-900"')
        ->toContain('id="history-timestamp"')
        ->toContain('data-testid="local-datetime"')
        ->toContain('15-07-2026 14:30:45');
});

test('de lokale datetime component behoudt microseconden in het machineleesbare tijdstip', function () {
    $this->actingAs(User::factory()->create());

    $value = CarbonImmutable::parse(
        '2026-07-15 12:30:45.123456',
        'UTC'
    );

    $html = Blade::render(
        '<x-datetime.local :value="$value" format="d-m-Y H:i:s.u" />',
        ['value' => $value]
    );

    expect($html)
        ->toContain('15-07-2026 14:30:45.123456')
        ->toContain('datetime="2026-07-15T12:30:45.123456Z"');
});

test('de lokale datetime component verwerkt een datumobject met een andere brontijdzone', function () {
    $user = User::factory()->create();
    $user->timezone = 'Asia/Tokyo';
    $user->save();

    $this->actingAs($user);

    $value = CarbonImmutable::parse(
        '2026-07-15 14:30:45',
        'Europe/Amsterdam'
    );

    $html = Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $value]
    );

    expect($html)
        ->toContain('15-07-2026 21:30:45')
        ->toContain('datetime="2026-07-15T12:30:45.000000Z"')
        ->toContain('title="Asia/Tokyo (UTC+09:00)"');
});

test('de lokale datetime component wijzigt een muteerbaar datumobject niet', function () {
    $this->actingAs(User::factory()->create());

    $value = Carbon::parse(
        '2026-07-15 12:30:45.123456',
        'UTC'
    );

    $html = Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $value]
    );

    expect($html)
        ->toContain('15-07-2026 14:30:45')
        ->and($value->format('Y-m-d H:i:s.u'))
        ->toBe('2026-07-15 12:30:45.123456')
        ->and($value->getTimezone()->getName())
        ->toBe('UTC');
});

test('de lokale datetime component maakt onderscheid tussen dubbelzinnige wintertijdstippen', function () {
    $this->actingAs(User::factory()->create());

    $first = CarbonImmutable::parse(
        '2026-10-25 00:30:00',
        'UTC'
    );

    $second = CarbonImmutable::parse(
        '2026-10-25 01:30:00',
        'UTC'
    );

    $firstHtml = Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $first]
    );

    $secondHtml = Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $second]
    );

    expect($firstHtml)
        ->toContain('25-10-2026 02:30:00')
        ->toContain('datetime="2026-10-25T00:30:00.000000Z"')
        ->toContain('title="Europe/Amsterdam (UTC+02:00)"')
        ->and($secondHtml)
        ->toContain('25-10-2026 02:30:00')
        ->toContain('datetime="2026-10-25T01:30:00.000000Z"')
        ->toContain('title="Europe/Amsterdam (UTC+01:00)"');
});

test('de lokale datetime component verwerkt de overgang naar zomertijd correct', function () {
    $this->actingAs(User::factory()->create());

    $before = CarbonImmutable::parse(
        '2026-03-29 00:59:59',
        'UTC'
    );

    $after = CarbonImmutable::parse(
        '2026-03-29 01:00:00',
        'UTC'
    );

    $beforeHtml = Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $before]
    );

    $afterHtml = Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $after]
    );

    expect($beforeHtml)
        ->toContain('29-03-2026 01:59:59')
        ->toContain('title="Europe/Amsterdam (UTC+01:00)"')
        ->and($afterHtml)
        ->toContain('29-03-2026 03:00:00')
        ->toContain('title="Europe/Amsterdam (UTC+02:00)"');
});

test('de lokale datetime component gebruikt de tijdzone van de gebruiker die de pagina bekijkt', function () {
    $amsterdamUser = User::factory()->create();
    $amsterdamUser->timezone = 'Europe/Amsterdam';
    $amsterdamUser->save();

    $newYorkUser = User::factory()->create();
    $newYorkUser->timezone = 'America/New_York';
    $newYorkUser->save();

    $value = CarbonImmutable::parse(
        '2026-07-15 12:30:45',
        'UTC'
    );

    $this->actingAs($amsterdamUser);

    $amsterdamHtml = Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $value]
    );

    $this->actingAs($newYorkUser);

    $newYorkHtml = Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $value]
    );

    $this->actingAs($amsterdamUser);

    $repeatedHtml = Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $value]
    );

    expect($amsterdamHtml)
        ->toContain('15-07-2026 14:30:45')
        ->toContain('datetime="2026-07-15T12:30:45.000000Z"')
        ->and($newYorkHtml)
        ->toContain('15-07-2026 08:30:45')
        ->toContain('datetime="2026-07-15T12:30:45.000000Z"')
        ->and($repeatedHtml)
        ->toBe($amsterdamHtml);
});

test('de lokale datetime component past een gewijzigde persoonlijke tijdzone onmiddellijk toe', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $value = CarbonImmutable::parse(
        '2026-07-15 12:30:45',
        'UTC'
    );

    $originalHtml = Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $value]
    );

    $user->timezone = 'Asia/Tokyo';
    $user->save();

    $updatedHtml = Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $value]
    );

    expect($originalHtml)
        ->toContain('15-07-2026 14:30:45')
        ->and($updatedHtml)
        ->toContain('15-07-2026 21:30:45')
        ->toContain('title="Asia/Tokyo (UTC+09:00)"');
});

test('de lokale datetime component wijzigt de globale applicatietijdzone niet', function () {
    $user = User::factory()->create();
    $user->timezone = 'Asia/Tokyo';
    $user->save();

    $this->actingAs($user);

    $originalPhpTimezone = date_default_timezone_get();
    $originalAppTimezone = config('app.timezone');

    $value = CarbonImmutable::parse(
        '2026-07-15 12:30:45',
        'UTC'
    );

    Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $value]
    );

    expect(date_default_timezone_get())
        ->toBe($originalPhpTimezone)
        ->and(config('app.timezone'))
        ->toBe($originalAppTimezone);
});

test('de lokale datetime component wijzigt de opgeslagen gebruikersgegevens niet', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $originalAttributes = $user->fresh()->getAttributes();

    $value = CarbonImmutable::parse(
        '2026-07-15 12:30:45',
        'UTC'
    );

    Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $value]
    );

    expect($user->fresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('de lokale datetime component weigert een ongeldige persoonlijke tijdzone', function () {
    $user = User::factory()->create();
    $user->timezone = 'Europe/Onbekend';

    $this->actingAs($user);

    $value = CarbonImmutable::parse(
        '2026-07-15 12:30:45',
        'UTC'
    );

    expect(fn () => Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $value]
    ))->toThrow(
        ViewException::class,
        'Ongeldige IANA-tijdzone'
    );
});

test('de lokale datetime component toont zonder gebruiker geen stilzwijgende tijdzone fallback', function () {
    $value = CarbonImmutable::parse(
        '2026-07-15 12:30:45',
        'UTC'
    );

    expect(fn () => Blade::render(
        '<x-datetime.local :value="$value" />',
        ['value' => $value]
    ))->toThrow(ViewException::class);
});

test('de lokale datetime component kan zonder gebruiker een lege waarde weergeven', function () {
    $html = Blade::render(
        '<x-datetime.local :value="null" />'
    );

    expect(trim($html))->toBe('—');
});

test('de lokale datetime component ontsnapt HTML in een aangepaste placeholder', function () {
    $this->actingAs(User::factory()->create());

    $html = Blade::render(
        '<x-datetime.local :value="null" :placeholder="$placeholder" />',
        ['placeholder' => '<strong>Onbekend</strong>']
    );

    expect($html)
        ->toContain('&lt;strong&gt;Onbekend&lt;/strong&gt;')
        ->not->toContain('<strong>');
});
