<?php

use App\Enums\PersonalCollectionChangeAction;
use App\Enums\PersonalCollectionCopyType;
use App\Enums\PersonalCollectionEntityType;
use App\Enums\PersonalCollectionOperation;
use App\Models\Catalog;
use App\Models\CatalogChangeBatch;
use App\Models\CatalogEdition;
use App\Models\Collectible;
use App\Models\CollectibleCopy;
use App\Models\CollectibleType;
use App\Models\Condition;
use App\Models\Stamp;
use App\Models\StampChangeBatch;
use App\Models\StampCopy;
use App\Models\User;
use App\Services\UserTimezoneService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Js;
use Livewire\Livewire;

beforeEach(function () {
    app()->setLocale('nl');

    $this->user = User::factory()->create([
        'is_admin' => true,
    ]);

    $this->user->forceFill([
        'timezone' => 'Europe/Amsterdam',
    ])->save();

    $this->otherUser = User::factory()->create();

    $this->otherUser->forceFill([
        'timezone' => 'Asia/Tokyo',
    ])->save();

    $this->actingAs($this->user);

    $this->stamp = Stamp::factory()->create([
        'name' => 'Integratie testpostzegel',
        'issue_year' => 1950,
        'issue_date' => '1950-06-15',
    ]);

    $this->condition = Condition::create([
        'slug' => 'postfris',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->stampCopy = StampCopy::create([
        'user_id' => $this->user->id,
        'stamp_id' => $this->stamp->id,
        'condition_id' => $this->condition->id,
        'quantity' => 1,
        'acquisition_date' => '2024-02-29',
    ]);

    $type = CollectibleType::create([
        'slug' => 'fdc',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->collectible = Collectible::create([
        'collectible_type_id' => $type->id,
        'country_id' => $this->stamp->country_id,
        'name' => 'Integratie testverzamelobject',
        'issue_year' => 1950,
        'issue_date' => '1950-06-15',
    ]);

    $this->collectibleCopy = CollectibleCopy::create([
        'user_id' => $this->user->id,
        'collectible_id' => $this->collectible->id,
        'condition_id' => $this->condition->id,
        'quantity' => 1,
        'acquisition_date' => '2024-02-29',
    ]);

    $this->catalog = Catalog::create([
        'name' => 'Integratie testcatalogus',
    ]);

    $this->edition = CatalogEdition::create([
        'catalog_id' => $this->catalog->id,
        'edition_name' => 'Editie 2026',
        'edition_year' => 2026,
        'publication_date' => '2026-12-31',
    ]);

    $this->utcTimestamp = '2026-12-31 23:30:45';

    $instant = CarbonImmutable::parse(
        $this->utcTimestamp,
        'UTC'
    );

    Carbon::setTestNow($instant);
    CarbonImmutable::setTestNow($instant);

    $this->stampBatch = StampChangeBatch::create([
        'user_id' => $this->user->id,
        'user_name' => $this->user->name,
        'operation' => 'bulk_edit',
        'description' => 'Integratie postzegelgeschiedenis',
        'stamp_count' => 1,
        'operations' => [
            'designer_operation' => 'set',
            'designer' => 'Nieuwe ontwerper',
        ],
    ]);

    $this->stampBatch->logs()->create([
        'stamp_id' => $this->stamp->id,
        'stamp_name' => $this->stamp->name,
        'old_values' => [
            'designer' => 'Oude ontwerper',
        ],
        'new_values' => [
            'designer' => 'Nieuwe ontwerper',
        ],
    ]);

    $this->catalogBatch = CatalogChangeBatch::create([
        'catalog_edition_id' => $this->edition->id,
        'user_id' => $this->user->id,
        'user_name' => $this->user->name,
        'operation' => 'bulk_edit',
        'description' => 'Integratie catalogusgeschiedenis',
        'catalog_name' => $this->catalog->name,
        'catalog_edition_name' => $this->edition->edition_name,
    ]);

    $this->catalogBatch->logs()->create([
        'catalog_edition_id' => $this->edition->id,
        'stamp_id' => $this->stamp->id,
        'record_type' => 'stamp_catalog_entry',
        'record_id' => 123,
        'action' => 'updated',
        'old_values' => [
            'catalog_number' => '100',
        ],
        'new_values' => [
            'catalog_number' => '105',
        ],
    ]);

    $this->personalBatch = $this->user
        ->personalCollectionChangeBatches()
        ->create([
            'operation' => PersonalCollectionOperation::BulkUpdate,
            'description' => 'Integratie persoonlijke geschiedenis',
            'copy_count' => 2,
        ]);

    $this->personalBatch->logs()->create([
        'copy_type' => PersonalCollectionCopyType::StampCopy,
        'copy_id' => $this->stampCopy->id,
        'object_id' => $this->stamp->id,
        'object_name' => $this->stamp->name,
        'entity_type' => PersonalCollectionEntityType::Copy,
        'entity_id' => $this->stampCopy->id,
        'action' => PersonalCollectionChangeAction::Updated,
        'old_values' => [
            'acquisition_date' => '2026-12-31',
        ],
        'new_values' => [
            'acquisition_date' => '2027-01-01',
        ],
    ]);

    $this->personalBatch->logs()->create([
        'copy_type' => PersonalCollectionCopyType::CollectibleCopy,
        'copy_id' => $this->collectibleCopy->id,
        'object_id' => $this->collectible->id,
        'object_name' => $this->collectible->name,
        'entity_type' => PersonalCollectionEntityType::Copy,
        'entity_id' => $this->collectibleCopy->id,
        'action' => PersonalCollectionChangeAction::Updated,
        'old_values' => [
            'quantity' => 1,
        ],
        'new_values' => [
            'quantity' => 2,
        ],
    ]);

    $this->historyPages = [
        'stamp index' => [
            route('backend.stamps.history.index'),
            false,
        ],
        'stamp show' => [
            route(
                'backend.stamps.history.show',
                $this->stampBatch->id
            ),
            true,
        ],
        'catalog index' => [
            route('backend.catalogs.editions.history.index', [
                $this->catalog,
                $this->edition,
            ]),
            false,
        ],
        'catalog show' => [
            route('backend.catalogs.editions.history.show', [
                $this->catalog,
                $this->edition,
                $this->catalogBatch,
            ]),
            true,
        ],
        'personal index' => [
            route('backend.personal-collection.history.index'),
            false,
        ],
        'personal show' => [
            route(
                'backend.personal-collection.history.show',
                $this->personalBatch->id
            ),
            true,
        ],
        'stamp copy' => [
            route(
                'backend.stamp-copies.history.index',
                $this->stampCopy
            ),
            false,
        ],
        'collectible copy' => [
            route(
                'backend.collectible-copies.history.index',
                $this->collectibleCopy
            ),
            false,
        ],
    ];

    $this->updateTimezone = function (string $timezone): void {
        Livewire::test('pages::settings.profile')
            ->set('timezone', $timezone)
            ->call('updateTimezone')
            ->assertHasNoErrors();

        $this->user->refresh();

        expect($this->user->timezone)->toBe($timezone);

        $this->actingAs($this->user);
    };
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

dataset('personal timezone integration pages', [
    'postzegelgeschiedenis overzicht' => ['stamp index'],
    'postzegelgeschiedenis detail' => ['stamp show'],
    'catalogusgeschiedenis overzicht' => ['catalog index'],
    'catalogusgeschiedenis detail' => ['catalog show'],
    'persoonlijke geschiedenis overzicht' => ['personal index'],
    'persoonlijke geschiedenis detail' => ['personal show'],
    'persoonlijk postzegelexemplaar' => ['stamp copy'],
    'persoonlijk verzamelexemplaar' => ['collectible copy'],
]);

test('een gewijzigde profieltimezone werkt direct door in geschiedenispaginas', function (
    string $page
) {
    [$url, $showSeconds] = $this->historyPages[$page];

    $amsterdam = $showSeconds
        ? '01-01-2027 00:30:45'
        : '01-01-2027 00:30';

    $newYork = $showSeconds
        ? '31-12-2026 18:30:45'
        : '31-12-2026 18:30';

    $this->get($url)
        ->assertOk()
        ->assertSee($amsterdam)
        ->assertSee('Europe/Amsterdam (UTC+01:00)');

    ($this->updateTimezone)('America/New_York');

    $this->get($url)
        ->assertOk()
        ->assertSee($newYork)
        ->assertSee('America/New_York (UTC-05:00)')
        ->assertDontSee($amsterdam);

    ($this->updateTimezone)('Europe/Amsterdam');

    $this->get($url)
        ->assertOk()
        ->assertSee($amsterdam)
        ->assertDontSee($newYork);
})->with('personal timezone integration pages');

test('de profieltimezone bepaalt de beginmaand van een lege datumkiezer', function () {
    $renderPicker = fn () => Blade::render(
        '<x-forms.date-picker name="issue_date" />'
    );

    $amsterdam = $renderPicker();

    expect($amsterdam)
        ->toContain('currentMonth: 0')
        ->toContain('currentYear: 2027');

    ($this->updateTimezone)('America/New_York');

    $newYork = $renderPicker();

    expect($newYork)
        ->toContain('currentMonth: 11')
        ->toContain('currentYear: 2026');
});

test('de profieltimezone bepaalt de standaarddatum van een nieuwe persoonlijke waardering', function () {
    $url = route(
        'backend.stamp-copies.edit',
        $this->stampCopy
    );

    $this->get($url)
        ->assertOk()
        ->assertSee(
            Js::from('2027-01-01')->toHtml(),
            false
        );

    ($this->updateTimezone)('America/New_York');

    $this->get($url)
        ->assertOk()
        ->assertSee(
            Js::from('2026-12-31')->toHtml(),
            false
        )
        ->assertDontSee(
            Js::from('2027-01-01')->toHtml(),
            false
        );
});

test('een profieltimezonewijziging verandert geen historische kalenderdatums', function () {
    ($this->updateTimezone)('America/New_York');

    expect($this->stamp->fresh()->issue_date->format('Y-m-d'))
        ->toBe('1950-06-15')
        ->and($this->collectible->fresh()->issue_date->format('Y-m-d'))
        ->toBe('1950-06-15')
        ->and($this->stampCopy->fresh()->acquisition_date->format('Y-m-d'))
        ->toBe('2024-02-29')
        ->and($this->collectibleCopy->fresh()->acquisition_date->format('Y-m-d'))
        ->toBe('2024-02-29')
        ->and($this->edition->fresh()->publication_date->format('Y-m-d'))
        ->toBe('2026-12-31');

    $this->get($this->historyPages['personal show'][0])
        ->assertOk()
        ->assertSee('31-12-2026')
        ->assertSee('01-01-2027');
});

test('de profieltimezone verandert geen bestaande geschiedenisgegevens', function () {
    $batches = [
        $this->stampBatch,
        $this->catalogBatch,
        $this->personalBatch,
    ];

    $snapshots = [];

    foreach ($batches as $batch) {
        $snapshots[] = [
            $batch->fresh()->getAttributes(),
            $batch->logs()->orderBy('id')->get()->toArray(),
        ];
    }

    ($this->updateTimezone)('America/New_York');

    foreach ($this->historyPages as [$url]) {
        $this->get($url)->assertOk();
    }

    foreach ($batches as $index => $batch) {
        expect($batch->fresh()->getAttributes())
            ->toBe($snapshots[$index][0]);

        expect($batch->logs()->orderBy('id')->get()->toArray())
            ->toBe($snapshots[$index][1]);
    }
});

test('een profieltimezonewijziging blijft beperkt tot de ingelogde gebruiker', function () {
    $otherBefore = $this->otherUser->fresh()->getAttributes();

    ($this->updateTimezone)('America/New_York');

    expect($this->otherUser->fresh()->getAttributes())
        ->toBe($otherBefore);

    $service = app(UserTimezoneService::class);

    expect($service->today($this->user->fresh()))
        ->toBe('2026-12-31');

    expect($service->today($this->otherUser->fresh()))
        ->toBe('2027-01-01');

    $this->actingAs($this->otherUser->fresh());

    $this->get(
        $this->historyPages['personal show'][0]
    )->assertNotFound();
});

test('een ongeldige profieltimezone verandert de bestaande tijdweergave niet', function () {
    Livewire::test('pages::settings.profile')
        ->set('timezone', 'Invalid/Timezone')
        ->call('updateTimezone')
        ->assertHasErrors(['timezone']);

    expect($this->user->fresh()->timezone)
        ->toBe('Europe/Amsterdam');

    $this->actingAs($this->user->fresh());

    $this->get($this->historyPages['personal show'][0])
        ->assertOk()
        ->assertSee('01-01-2027 00:30:45');
});

test('het wijzigen en herstellen van de profieltimezone laat de applicatietijdzone intact', function () {
    foreach ([
        'America/New_York',
        'Asia/Tokyo',
        'UTC',
        'Europe/Amsterdam',
    ] as $timezone) {
        ($this->updateTimezone)($timezone);

        expect(config('app.timezone'))->toBe('UTC')
            ->and(date_default_timezone_get())->toBe('UTC')
            ->and(now()->format('Y-m-d H:i:s'))
            ->toBe($this->utcTimestamp);
    }
});
