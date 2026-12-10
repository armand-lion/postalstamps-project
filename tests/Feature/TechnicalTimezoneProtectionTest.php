<?php

use App\Enums\PersonalCollectionOperation;
use App\Exports\Exchange\MetadataSheet;
use App\Models\Catalog;
use App\Models\CatalogChangeBatch;
use App\Models\CatalogEdition;
use App\Models\Stamp;
use App\Models\StampChangeBatch;
use App\Models\StampCopy;
use App\Models\User;
use App\Services\UserTimezoneService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create([
        'is_admin' => true,
    ]);

    $this->user->forceFill([
        'timezone' => 'Europe/Amsterdam',
    ])->save();

    $this->actingAs($this->user);

    $this->stamp = Stamp::factory()->create();

    $this->catalog = Catalog::create([
        'name' => 'Technische UTC testcatalogus',
    ]);

    $this->edition = CatalogEdition::create([
        'catalog_id' => $this->catalog->id,
        'edition_name' => 'UTC testeditie',
        'edition_year' => 2026,
    ]);

    $this->freezeUtc = function (string $utc): void {
        $instant = CarbonImmutable::parse($utc, 'UTC');

        Carbon::setTestNow($instant);
        CarbonImmutable::setTestNow($instant);
    };

    $this->updateTimezone = function (string $timezone): void {
        Livewire::test('pages::settings.profile')
            ->set('timezone', $timezone)
            ->call('updateTimezone')
            ->assertHasNoErrors();

        $this->user->refresh();

        expect($this->user->timezone)->toBe($timezone);

        $this->actingAs($this->user);
    };

    $this->rawTimestamp = function (
        $model,
        string $field
    ): mixed {
        return DB::table($model->getTable())
            ->where($model->getKeyName(), $model->getKey())
            ->value($field);
    };

    $this->createTechnicalRecords = function (): array {
        return [
            StampCopy::create([
                'user_id' => $this->user->id,
                'stamp_id' => $this->stamp->id,
                'quantity' => 1,
            ]),

            StampChangeBatch::create([
                'user_id' => $this->user->id,
                'user_name' => $this->user->name,
                'operation' => 'bulk_edit',
                'description' => 'Technische UTC postzegelbatch',
                'stamp_count' => 1,
                'operations' => [],
            ]),

            CatalogChangeBatch::create([
                'catalog_edition_id' => $this->edition->id,
                'user_id' => $this->user->id,
                'user_name' => $this->user->name,
                'operation' => 'bulk_edit',
                'description' => 'Technische UTC catalogusbatch',
                'catalog_name' => $this->catalog->name,
                'catalog_edition_name' => $this->edition->edition_name,
            ]),

            $this->user
                ->personalCollectionChangeBatches()
                ->create([
                    'operation' => PersonalCollectionOperation::Create,
                    'description' => 'Technische UTC persoonlijke batch',
                    'copy_count' => 1,
                ]),
        ];
    };
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

dataset('technical utc protection cases', [
    'Amsterdam wintertijd' => [
        'Europe/Amsterdam',
        '2026-01-15 23:30:45',
    ],
    'Amsterdam zomertijd' => [
        'Europe/Amsterdam',
        '2026-07-15 22:30:45',
    ],
    'New York wintertijd' => [
        'America/New_York',
        '2026-01-01 02:30:45',
    ],
    'New York zomertijd' => [
        'America/New_York',
        '2026-07-15 02:30:45',
    ],
    'Tokyo jaarovergang' => [
        'Asia/Tokyo',
        '2026-12-31 23:30:45',
    ],
    'Kathmandu' => [
        'Asia/Kathmandu',
        '2026-06-15 20:30:45',
    ],
    'Honolulu' => [
        'Pacific/Honolulu',
        '2026-01-01 05:30:45',
    ],
    'Kiritimati' => [
        'Pacific/Kiritimati',
        '2026-12-31 12:30:45',
    ],
    'UTC' => [
        'UTC',
        '2026-12-31 23:30:45',
    ],
    'voor zomertijd' => [
        'Europe/Amsterdam',
        '2026-03-29 00:59:59',
    ],
    'na zomertijd' => [
        'Europe/Amsterdam',
        '2026-03-29 01:00:00',
    ],
    'eerste dubbele wintertijd' => [
        'Europe/Amsterdam',
        '2026-10-25 00:30:45',
    ],
    'tweede dubbele wintertijd' => [
        'Europe/Amsterdam',
        '2026-10-25 01:30:45',
    ],
]);

test('nieuwe technische timestamps blijven UTC na het wijzigen van de profieltimezone', function (
    string $timezone,
    string $utc
) {
    ($this->freezeUtc)($utc);

    ($this->updateTimezone)($timezone);

    $records = ($this->createTechnicalRecords)();

    foreach ($records as $record) {
        $fresh = $record->fresh();

        expect($fresh->created_at->format('Y-m-d H:i:s'))
            ->toBe($utc);

        expect($fresh->updated_at->format('Y-m-d H:i:s'))
            ->toBe($utc);

        expect($fresh->created_at->getOffset())->toBe(0);

        expect($fresh->updated_at->getOffset())->toBe(0);

        expect(substr(
            (string) ($this->rawTimestamp)($record, 'created_at'),
            0,
            19
        ))->toBe($utc);

        expect(substr(
            (string) ($this->rawTimestamp)($record, 'updated_at'),
            0,
            19
        ))->toBe($utc);
    }
})->with('technical utc protection cases');

test('exportmetadata blijft onafhankelijk van de persoonlijke tijdzone in UTC', function (
    string $timezone,
    string $utc
) {
    ($this->freezeUtc)($utc);

    ($this->updateTimezone)($timezone);

    $metadata = array_column(
        (new MetadataSheet)->array(),
        1,
        0
    );

    $expected = str_replace(' ', 'T', $utc).'+00:00';

    expect($metadata['exported_at'])->toBe($expected);

    expect(
        CarbonImmutable::parse($metadata['exported_at'])
            ->getOffset()
    )->toBe(0);

    expect($metadata['format'])
        ->toBe('postalstamps-catalog-exchange');
})->with('technical utc protection cases');

test('persoonlijke tijdzoneconversies veranderen de globale UTC instellingen niet', function (
    string $timezone,
    string $utc
) {
    ($this->freezeUtc)($utc);

    ($this->updateTimezone)($timezone);

    $service = app(UserTimezoneService::class);

    $local = $service->now($this->user->fresh());

    expect($local->getTimezone()->getName())
        ->toBe($timezone);

    expect($local->utc()->format('Y-m-d H:i:s'))
        ->toBe($utc);

    expect(config('app.timezone'))->toBe('UTC')
        ->and(date_default_timezone_get())->toBe('UTC')
        ->and(now()->getOffset())->toBe(0)
        ->and(now()->format('Y-m-d H:i:s'))->toBe($utc);
})->with('technical utc protection cases');

test('bestaande technische timestamps blijven ongewijzigd na meerdere profieltimezonewijzigingen', function () {
    ($this->freezeUtc)('2026-12-31 23:30:45');

    $records = ($this->createTechnicalRecords)();

    $snapshots = [];

    foreach ($records as $record) {
        $snapshots[] = [
            ($this->rawTimestamp)($record, 'created_at'),
            ($this->rawTimestamp)($record, 'updated_at'),
        ];
    }

    ($this->freezeUtc)('2027-01-01 12:00:00');

    foreach ([
        'America/New_York',
        'Asia/Tokyo',
        'Pacific/Kiritimati',
        'UTC',
        'Europe/Amsterdam',
    ] as $timezone) {
        ($this->updateTimezone)($timezone);

        foreach ($records as $index => $record) {
            expect(($this->rawTimestamp)($record, 'created_at'))
                ->toBe($snapshots[$index][0]);

            expect(($this->rawTimestamp)($record, 'updated_at'))
                ->toBe($snapshots[$index][1]);
        }
    }
});

test('het bijwerken van een record gebruikt UTC voor updated at', function () {
    ($this->freezeUtc)('2026-12-31 23:30:45');

    $copy = StampCopy::create([
        'user_id' => $this->user->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $createdAt = ($this->rawTimestamp)($copy, 'created_at');

    ($this->updateTimezone)('America/New_York');

    ($this->freezeUtc)('2027-01-01 02:30:45');

    $copy->quantity = 2;
    $copy->save();

    expect(($this->rawTimestamp)($copy, 'created_at'))
        ->toBe($createdAt);

    expect(substr(
        (string) ($this->rawTimestamp)($copy, 'updated_at'),
        0,
        19
    ))->toBe('2027-01-01 02:30:45');

    expect($copy->fresh()->updated_at->getOffset())
        ->toBe(0);
});

test('dezelfde exportmetadata blijft behouden wanneer alleen de profieltimezone verandert', function () {
    ($this->freezeUtc)('2026-12-31 23:30:45');

    $original = (new MetadataSheet)->array();

    foreach ([
        'America/New_York',
        'Asia/Tokyo',
        'Pacific/Honolulu',
        'Pacific/Kiritimati',
        'UTC',
        'Europe/Amsterdam',
    ] as $timezone) {
        ($this->updateTimezone)($timezone);

        expect((new MetadataSheet)->array())
            ->toBe($original);
    }
});
