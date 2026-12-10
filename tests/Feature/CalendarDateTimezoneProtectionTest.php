<?php

use App\Models\Catalog;
use App\Models\CatalogEdition;
use App\Models\Collectible;
use App\Models\CollectibleCopy;
use App\Models\CollectibleType;
use App\Models\Condition;
use App\Models\SeriesValuation;
use App\Models\Stamp;
use App\Models\StampCopy;
use App\Models\StampCopyValuation;
use App\Models\StampSeries;
use App\Models\StampValuation;
use App\Models\User;
use App\Models\UserCatalog;
use App\Services\UserTimezoneService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->user = User::factory()->create();

    $this->actingAs($this->user);

    $this->stamp = Stamp::factory()->create([
        'issue_year' => 1950,
    ]);

    $this->condition = Condition::create([
        'slug' => 'postfris',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->series = StampSeries::create([
        'country_id' => $this->stamp->country_id,
        'name' => 'Kalenderdatum testserie',
        'issue_year' => 1950,
    ]);

    $this->collectibleType = CollectibleType::create([
        'slug' => 'fdc',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->collectible = Collectible::create([
        'collectible_type_id' => $this->collectibleType->id,
        'country_id' => $this->stamp->country_id,
        'name' => 'Kalenderdatum testverzamelobject',
        'issue_year' => 1950,
    ]);

    $this->catalog = Catalog::create([
        'name' => 'Kalenderdatum testcatalogus',
    ]);

    $this->edition = CatalogEdition::create([
        'catalog_id' => $this->catalog->id,
        'edition_name' => 'Testeditie',
        'edition_year' => 2026,
    ]);

    $this->stampCopy = StampCopy::create([
        'user_id' => $this->user->id,
        'stamp_id' => $this->stamp->id,
        'condition_id' => $this->condition->id,
        'quantity' => 1,
    ]);

    $this->collectibleCopy = CollectibleCopy::create([
        'user_id' => $this->user->id,
        'collectible_id' => $this->collectible->id,
        'condition_id' => $this->condition->id,
        'quantity' => 1,
    ]);

    $this->userCatalog = UserCatalog::create([
        'user_id' => $this->user->id,
        'catalog_edition_id' => $this->edition->id,
    ]);

    $this->stampValuation = StampValuation::create([
        'stamp_id' => $this->stamp->id,
        'condition_id' => $this->condition->id,
        'valuation_date' => '2026-01-15',
        'value' => 25.50,
        'currency' => 'EUR',
    ]);

    $this->stampCopyValuation = StampCopyValuation::create([
        'stamp_copy_id' => $this->stampCopy->id,
        'valuation_date' => '2026-01-15',
        'value' => 25.50,
        'currency' => 'EUR',
    ]);

    $this->seriesValuation = SeriesValuation::create([
        'stamp_series_id' => $this->series->id,
        'condition_id' => $this->condition->id,
        'valuation_date' => '2026-01-15',
        'value' => 50.00,
        'currency' => 'EUR',
    ]);

    $this->calendarFields = [
        'stamp' => [$this->stamp, 'issue_date'],
        'collectible' => [$this->collectible, 'issue_date'],
        'stamp copy' => [$this->stampCopy, 'acquisition_date'],
        'collectible copy' => [$this->collectibleCopy, 'acquisition_date'],
        'user catalog' => [$this->userCatalog, 'acquisition_date'],
        'stamp valuation' => [$this->stampValuation, 'valuation_date'],
        'stamp copy valuation' => [$this->stampCopyValuation, 'valuation_date'],
        'series valuation' => [$this->seriesValuation, 'valuation_date'],
        'catalog edition' => [$this->edition, 'publication_date'],
    ];

    $this->setTimezone = function (string $timezone): void {
        $this->user->timezone = $timezone;
        $this->user->save();
    };

    $this->rawDate = function ($model, string $field): mixed {
        return DB::table($model->getTable())
            ->where($model->getKeyName(), $model->getKey())
            ->value($field);
    };
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

dataset('protected calendar models', [
    'postzegel' => ['stamp'],
    'verzamelobject' => ['collectible'],
    'persoonlijke postzegel' => ['stamp copy'],
    'persoonlijk verzamelobject' => ['collectible copy'],
    'persoonlijke catalogus' => ['user catalog'],
    'postzegelwaardering' => ['stamp valuation'],
    'persoonlijke waardering' => ['stamp copy valuation'],
    'seriewaardering' => ['series valuation'],
    'cataloguseditie' => ['catalog edition'],
]);

dataset('protected calendar dates', [
    'historische datum' => ['1840-05-06'],
    'historische schrikkeldag' => ['1904-02-29'],
    'moderne schrikkeldag' => ['2024-02-29'],
    'maandovergang' => ['2026-01-31'],
    'jaarovergang' => ['2026-12-31'],
    'nieuwjaarsdag' => ['2027-01-01'],
    'overgang zomertijd' => ['2026-03-29'],
    'overgang wintertijd' => ['2026-10-25'],
]);

dataset('calendar protection timezones', [
    'UTC' => ['UTC'],
    'Amsterdam' => ['Europe/Amsterdam'],
    'New York' => ['America/New_York'],
    'Tokyo' => ['Asia/Tokyo'],
    'Kathmandu' => ['Asia/Kathmandu'],
    'Honolulu' => ['Pacific/Honolulu'],
    'Kiritimati' => ['Pacific/Kiritimati'],
]);

test('kalenderdatumvelden behouden hun date cast', function (
    string $modelKey
) {
    [$model, $field] = $this->calendarFields[$modelKey];

    expect($model->getCasts()[$field])->toBe('date');
})->with('protected calendar models');

test('kalenderdatums blijven ongewijzigd bij verschillende persoonlijke tijdzones', function (
    string $modelKey,
    string $timezone
) {
    ($this->setTimezone)($timezone);

    [$model, $field] = $this->calendarFields[$modelKey];

    $model->forceFill([
        $field => '2026-12-31',
    ])->save();

    $rawBefore = ($this->rawDate)($model, $field);

    expect($model->fresh()->{$field}->format('Y-m-d'))
        ->toBe('2026-12-31');

    expect(substr((string) $rawBefore, 0, 10))
        ->toBe('2026-12-31');

    app(UserTimezoneService::class)->now($this->user);

    expect(($this->rawDate)($model, $field))
        ->toBe($rawBefore);

    expect(config('app.timezone'))->toBe('UTC')
        ->and(date_default_timezone_get())->toBe('UTC');
})->with('protected calendar models')
    ->with('calendar protection timezones');

test('historische datums en kalenderovergangen worden zonder verschuiving opgeslagen', function (
    string $modelKey,
    string $date
) {
    ($this->setTimezone)('America/New_York');

    [$model, $field] = $this->calendarFields[$modelKey];

    $model->forceFill([
        $field => $date,
    ])->save();

    expect($model->fresh()->{$field}->format('Y-m-d'))
        ->toBe($date);

    expect(substr(
        (string) ($this->rawDate)($model, $field),
        0,
        10
    ))->toBe($date);
})->with('protected calendar models')
    ->with('protected calendar dates');

test('het wijzigen van de persoonlijke tijdzone verandert bestaande kalenderdatums niet', function (
    string $modelKey
) {
    [$model, $field] = $this->calendarFields[$modelKey];

    $model->forceFill([
        $field => '2024-02-29',
    ])->save();

    $rawBefore = ($this->rawDate)($model, $field);

    foreach ([
        'Europe/Amsterdam',
        'America/New_York',
        'Asia/Tokyo',
        'Pacific/Kiritimati',
        'UTC',
    ] as $timezone) {
        ($this->setTimezone)($timezone);

        app(UserTimezoneService::class)->now(
            $this->user->fresh()
        );

        expect($model->fresh()->{$field}->format('Y-m-d'))
            ->toBe('2024-02-29');

        expect(($this->rawDate)($model, $field))
            ->toBe($rawBefore);
    }
})->with('protected calendar models');

test('kalenderdatums kunnen worden gewijzigd zonder tijdzoneverschuiving', function (
    string $modelKey
) {
    [$model, $field] = $this->calendarFields[$modelKey];

    ($this->setTimezone)('Pacific/Kiritimati');

    $model->forceFill([
        $field => '2026-12-31',
    ])->save();

    ($this->setTimezone)('Pacific/Honolulu');

    $model->refresh();

    $model->forceFill([
        $field => '2027-01-01',
    ])->save();

    expect($model->fresh()->{$field}->format('Y-m-d'))
        ->toBe('2027-01-01');

    expect(substr(
        (string) ($this->rawDate)($model, $field),
        0,
        10
    ))->toBe('2027-01-01');
})->with('protected calendar models');

test('optionele kalenderdatums kunnen leeg blijven en worden leeggemaakt', function (
    string $modelKey
) {
    [$model, $field] = $this->calendarFields[$modelKey];

    ($this->setTimezone)('America/New_York');

    $model->forceFill([
        $field => null,
    ])->save();

    expect($model->fresh()->{$field})->toBeNull();

    expect(($this->rawDate)($model, $field))->toBeNull();

    $model->forceFill([
        $field => '2026-12-31',
    ])->save();

    expect($model->fresh()->{$field}->format('Y-m-d'))
        ->toBe('2026-12-31');

    ($this->setTimezone)('Asia/Tokyo');

    $model->forceFill([
        $field => null,
    ])->save();

    expect($model->fresh()->{$field})->toBeNull();

    expect(($this->rawDate)($model, $field))->toBeNull();
})->with([
    'stamp',
    'collectible',
    'stamp copy',
    'collectible copy',
    'user catalog',
    'catalog edition',
]);

test('de lokale kalenderdatum mag afwijken zonder bestaande kalenderdatums te wijzigen', function (
    string $modelKey
) {
    [$model, $field] = $this->calendarFields[$modelKey];

    $instant = CarbonImmutable::parse(
        '2026-12-31 23:30:00',
        'UTC'
    );

    Carbon::setTestNow($instant);
    CarbonImmutable::setTestNow($instant);

    ($this->setTimezone)('Europe/Amsterdam');

    $model->forceFill([
        $field => '2026-12-31',
    ])->save();

    expect(
        app(UserTimezoneService::class)->today($this->user)
    )->toBe('2027-01-01');

    expect($model->fresh()->{$field}->format('Y-m-d'))
        ->toBe('2026-12-31');

    expect(now()->format('Y-m-d'))
        ->toBe('2026-12-31');
})->with('protected calendar models');
