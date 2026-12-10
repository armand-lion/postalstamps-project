<?php

use App\Models\Catalog;
use App\Models\CatalogChangeBatch;
use App\Models\CatalogEdition;
use App\Models\Stamp;
use App\Models\StampChangeBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('nl');

    $this->admin = User::factory()->create([
        'name' => 'Beheerder tijdzonegeschiedenis',
        'is_admin' => true,
    ]);

    $this->admin->timezone = 'America/New_York';
    $this->admin->save();

    $this->user = User::factory()->create([
        'name' => 'Gebruiker tijdzonegeschiedenis',
        'is_admin' => false,
    ]);

    $this->user->timezone = 'Europe/Amsterdam';
    $this->user->save();

    $this->stamp = Stamp::factory()->create([
        'name' => 'Testpostzegel tijdzonegeschiedenis',
    ]);

    $this->catalog = Catalog::create([
        'name' => 'Testcatalogus tijdzonegeschiedenis',
        'abbreviation' => 'TTG',
    ]);

    $this->edition = CatalogEdition::create([
        'catalog_id' => $this->catalog->id,
        'edition_name' => 'Editie 2026',
        'edition_year' => 2026,
    ]);

    $this->createHistoryBatches = function (
        string $utcTimestamp,
        string $description = 'Testbewerking tijdzonegeschiedenis'
    ): array {
        $stampBatch = StampChangeBatch::create([
            'user_id' => $this->admin->id,
            'user_name' => $this->admin->name,
            'operation' => 'bulk_edit',
            'description' => $description,
            'stamp_count' => 1,
            'operations' => [
                'designer_operation' => 'set',
                'designer' => 'Nieuwe ontwerper',
            ],
        ]);

        $stampBatch->forceFill([
            'created_at' => $utcTimestamp,
            'updated_at' => $utcTimestamp,
        ])->save();

        $stampBatch->logs()->create([
            'stamp_id' => $this->stamp->id,
            'stamp_name' => $this->stamp->name,
            'old_values' => [
                'designer' => 'Oude ontwerper',
            ],
            'new_values' => [
                'designer' => 'Nieuwe ontwerper',
            ],
        ]);

        $catalogBatch = CatalogChangeBatch::create([
            'catalog_edition_id' => $this->edition->id,
            'user_id' => $this->admin->id,
            'user_name' => $this->admin->name,
            'operation' => 'bulk_edit',
            'description' => $description,
            'catalog_name' => $this->catalog->name,
            'catalog_edition_name' => $this->edition->edition_name,
        ]);

        $catalogBatch->forceFill([
            'created_at' => $utcTimestamp,
            'updated_at' => $utcTimestamp,
        ])->save();

        $catalogBatch->logs()->create([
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

        return [
            'stamp' => $stampBatch,
            'catalog' => $catalogBatch,
        ];
    };

    $this->historyRoutes = function (array $batches): array {
        return [
            'stamp_index' => route(
                'backend.stamps.history.index'
            ),

            'stamp_show' => route(
                'backend.stamps.history.show',
                $batches['stamp']->id
            ),

            'catalog_index' => route(
                'backend.catalogs.editions.history.index',
                [
                    $this->catalog,
                    $this->edition,
                ]
            ),

            'catalog_show' => route(
                'backend.catalogs.editions.history.show',
                [
                    $this->catalog,
                    $this->edition,
                    $batches['catalog'],
                ]
            ),
        ];
    };
});

/*
|--------------------------------------------------------------------------
| Tijdzonedataset
|--------------------------------------------------------------------------
*/

dataset('history display timezones', [
    'Amsterdam wintertijd' => [
        'Europe/Amsterdam',
        '2026-01-15 12:34:56',
        '15-01-2026 13:34:56',
        '+01:00',
    ],

    'Amsterdam zomertijd' => [
        'Europe/Amsterdam',
        '2026-07-15 12:34:56',
        '15-07-2026 14:34:56',
        '+02:00',
    ],

    'New York wintertijd' => [
        'America/New_York',
        '2026-01-15 12:34:56',
        '15-01-2026 07:34:56',
        '-05:00',
    ],

    'New York zomertijd' => [
        'America/New_York',
        '2026-07-15 12:34:56',
        '15-07-2026 08:34:56',
        '-04:00',
    ],

    'Tokyo' => [
        'Asia/Tokyo',
        '2026-01-15 12:34:56',
        '15-01-2026 21:34:56',
        '+09:00',
    ],

    'UTC' => [
        'UTC',
        '2026-01-15 12:34:56',
        '15-01-2026 12:34:56',
        '+00:00',
    ],

    'Kolkata halve uur offset' => [
        'Asia/Kolkata',
        '2026-01-15 12:34:56',
        '15-01-2026 18:04:56',
        '+05:30',
    ],

    'Kathmandu kwartier offset' => [
        'Asia/Kathmandu',
        '2026-01-15 12:34:56',
        '15-01-2026 18:19:56',
        '+05:45',
    ],

    'overgang naar volgende dag' => [
        'Europe/Amsterdam',
        '2026-01-15 23:34:56',
        '16-01-2026 00:34:56',
        '+01:00',
    ],

    'overgang naar vorige dag' => [
        'America/New_York',
        '2026-01-15 02:34:56',
        '14-01-2026 21:34:56',
        '-05:00',
    ],

    'overgang naar volgend jaar' => [
        'Europe/Amsterdam',
        '2026-12-31 23:34:56',
        '01-01-2027 00:34:56',
        '+01:00',
    ],

    'overgang naar vorig jaar' => [
        'America/New_York',
        '2026-01-01 02:34:56',
        '31-12-2025 21:34:56',
        '-05:00',
    ],

    'vlak voor zomertijd' => [
        'Europe/Amsterdam',
        '2026-03-29 00:59:59',
        '29-03-2026 01:59:59',
        '+01:00',
    ],

    'begin zomertijd' => [
        'Europe/Amsterdam',
        '2026-03-29 01:00:00',
        '29-03-2026 03:00:00',
        '+02:00',
    ],

    'dubbelzinnig tijdstip zomertijd' => [
        'Europe/Amsterdam',
        '2026-10-25 00:30:00',
        '25-10-2026 02:30:00',
        '+02:00',
    ],

    'dubbelzinnig tijdstip wintertijd' => [
        'Europe/Amsterdam',
        '2026-10-25 01:30:00',
        '25-10-2026 02:30:00',
        '+01:00',
    ],
]);

/*
|--------------------------------------------------------------------------
| Postzegelgeschiedenis
|--------------------------------------------------------------------------
*/

test(
    'het postzegelgeschiedenisoverzicht gebruikt de persoonlijke tijdzone',
    function (
        string $timezone,
        string $utcTimestamp,
        string $localTimestamp,
        string $offset
    ) {
        $this->user->timezone = $timezone;
        $this->user->save();

        $batches = ($this->createHistoryBatches)($utcTimestamp);
        $routes = ($this->historyRoutes)($batches);

        $machineTimestamp = str_replace(
            ' ',
            'T',
            $utcTimestamp
        ).'.000000Z';

        $this->actingAs($this->user)
            ->get($routes['stamp_index'])
            ->assertOk()
            ->assertSee(
                '>'.substr($localTimestamp, 0, 16).'</time>',
                false
            )
            ->assertSee(
                'datetime="'.$machineTimestamp.'"',
                false
            )
            ->assertSee(
                'title="'.$timezone.' (UTC'.$offset.')"',
                false
            );
    }
)->with('history display timezones');

test(
    'de postzegelgeschiedenisdetailpagina gebruikt de persoonlijke tijdzone',
    function (
        string $timezone,
        string $utcTimestamp,
        string $localTimestamp,
        string $offset
    ) {
        $this->user->timezone = $timezone;
        $this->user->save();

        $batches = ($this->createHistoryBatches)($utcTimestamp);
        $routes = ($this->historyRoutes)($batches);

        $machineTimestamp = str_replace(
            ' ',
            'T',
            $utcTimestamp
        ).'.000000Z';

        $this->actingAs($this->user)
            ->get($routes['stamp_show'])
            ->assertOk()
            ->assertSee(
                '>'.$localTimestamp.'</time>',
                false
            )
            ->assertSee(
                'datetime="'.$machineTimestamp.'"',
                false
            )
            ->assertSee(
                'title="'.$timezone.' (UTC'.$offset.')"',
                false
            )
            ->assertSee('Oude ontwerper')
            ->assertSee('Nieuwe ontwerper');
    }
)->with('history display timezones');

/*
|--------------------------------------------------------------------------
| Catalogusgeschiedenis
|--------------------------------------------------------------------------
*/

test(
    'het catalogusgeschiedenisoverzicht gebruikt de persoonlijke tijdzone',
    function (
        string $timezone,
        string $utcTimestamp,
        string $localTimestamp,
        string $offset
    ) {
        $this->user->timezone = $timezone;
        $this->user->save();

        $batches = ($this->createHistoryBatches)($utcTimestamp);
        $routes = ($this->historyRoutes)($batches);

        $machineTimestamp = str_replace(
            ' ',
            'T',
            $utcTimestamp
        ).'.000000Z';

        $this->actingAs($this->user)
            ->get($routes['catalog_index'])
            ->assertOk()
            ->assertSee(
                '>'.substr($localTimestamp, 0, 16).'</time>',
                false
            )
            ->assertSee(
                'datetime="'.$machineTimestamp.'"',
                false
            )
            ->assertSee(
                'title="'.$timezone.' (UTC'.$offset.')"',
                false
            );
    }
)->with('history display timezones');

test(
    'de catalogusgeschiedenisdetailpagina gebruikt de persoonlijke tijdzone',
    function (
        string $timezone,
        string $utcTimestamp,
        string $localTimestamp,
        string $offset
    ) {
        $this->user->timezone = $timezone;
        $this->user->save();

        $batches = ($this->createHistoryBatches)($utcTimestamp);
        $routes = ($this->historyRoutes)($batches);

        $machineTimestamp = str_replace(
            ' ',
            'T',
            $utcTimestamp
        ).'.000000Z';

        $this->actingAs($this->user)
            ->get($routes['catalog_show'])
            ->assertOk()
            ->assertSee(
                '>'.$localTimestamp.'</time>',
                false
            )
            ->assertSee(
                'datetime="'.$machineTimestamp.'"',
                false
            )
            ->assertSee(
                'title="'.$timezone.' (UTC'.$offset.')"',
                false
            )
            ->assertSee('Catalogusnummer')
            ->assertSee('100')
            ->assertSee('105');
    }
)->with('history display timezones');

/*
|--------------------------------------------------------------------------
| Gebruikersisolatie en autorisatie
|--------------------------------------------------------------------------
*/

test('alle geschiedenisviews gebruiken de tijdzone van de bezoeker en niet die van de uitvoerder', function () {
    $batches = ($this->createHistoryBatches)(
        '2026-01-15 12:34:56'
    );

    $routes = ($this->historyRoutes)($batches);

    $this->actingAs($this->user);

    foreach ($routes as $page => $url) {
        $expected = str_ends_with($page, '_show')
            ? '15-01-2026 13:34:56'
            : '15-01-2026 13:34';

        $this->get($url)
            ->assertOk()
            ->assertSee('>'.$expected.'</time>', false)
            ->assertSee(
                'title="Europe/Amsterdam (UTC+01:00)"',
                false
            )
            ->assertDontSee(
                'title="America/New_York (UTC-05:00)"',
                false
            );
    }
});

test('beheerders zien de geschiedenis in hun eigen persoonlijke tijdzone', function () {
    $batches = ($this->createHistoryBatches)(
        '2026-01-15 12:34:56'
    );

    $routes = ($this->historyRoutes)($batches);

    $this->actingAs($this->admin);

    foreach ($routes as $page => $url) {
        $expected = str_ends_with($page, '_show')
            ? '15-01-2026 07:34:56'
            : '15-01-2026 07:34';

        $this->get($url)
            ->assertOk()
            ->assertSee('>'.$expected.'</time>', false)
            ->assertSee(
                'title="America/New_York (UTC-05:00)"',
                false
            )
            ->assertSee($this->admin->name);
    }
});

test('gewone gebruikers zien geen historische beheerdersgegevens door de tijdzoneweergave', function () {
    $batches = ($this->createHistoryBatches)(
        '2026-01-15 12:34:56'
    );

    $routes = ($this->historyRoutes)($batches);

    $this->actingAs($this->user);

    foreach ($routes as $url) {
        $this->get($url)
            ->assertOk()
            ->assertDontSee($this->admin->name)
            ->assertSee(
                'title="Europe/Amsterdam (UTC+01:00)"',
                false
            );
    }
});

test('verschillende gebruikers zien hetzelfde historische tijdstip in hun eigen tijdzone', function () {
    $batches = ($this->createHistoryBatches)(
        '2026-01-15 12:34:56'
    );

    $routes = ($this->historyRoutes)($batches);

    $otherUser = User::factory()->create([
        'is_admin' => false,
    ]);

    $otherUser->timezone = 'Asia/Tokyo';
    $otherUser->save();

    foreach ($routes as $page => $url) {
        $amsterdam = str_ends_with($page, '_show')
            ? '15-01-2026 13:34:56'
            : '15-01-2026 13:34';

        $tokyo = str_ends_with($page, '_show')
            ? '15-01-2026 21:34:56'
            : '15-01-2026 21:34';

        $this->actingAs($this->user)
            ->get($url)
            ->assertOk()
            ->assertSee('>'.$amsterdam.'</time>', false)
            ->assertSee(
                'datetime="2026-01-15T12:34:56.000000Z"',
                false
            );

        $this->actingAs($otherUser)
            ->get($url)
            ->assertOk()
            ->assertSee('>'.$tokyo.'</time>', false)
            ->assertSee(
                'datetime="2026-01-15T12:34:56.000000Z"',
                false
            );
    }

    expect($this->user->fresh()->timezone)
        ->toBe('Europe/Amsterdam')
        ->and($otherUser->fresh()->timezone)
        ->toBe('Asia/Tokyo');
});

test('een gewijzigde persoonlijke tijdzone wordt toegepast op alle geschiedenisviews', function () {
    $batches = ($this->createHistoryBatches)(
        '2026-01-15 12:34:56'
    );

    $routes = ($this->historyRoutes)($batches);

    $this->actingAs($this->user);

    foreach ($routes as $url) {
        $this->get($url)
            ->assertOk()
            ->assertSee(
                'title="Europe/Amsterdam (UTC+01:00)"',
                false
            );
    }

    $this->user->timezone = 'Asia/Tokyo';
    $this->user->save();

    $this->actingAs($this->user->fresh());

    foreach ($routes as $page => $url) {
        $expected = str_ends_with($page, '_show')
            ? '15-01-2026 21:34:56'
            : '15-01-2026 21:34';

        $this->get($url)
            ->assertOk()
            ->assertSee('>'.$expected.'</time>', false)
            ->assertSee(
                'title="Asia/Tokyo (UTC+09:00)"',
                false
            )
            ->assertDontSee(
                'title="Europe/Amsterdam (UTC+01:00)"',
                false
            );
    }
});

test('niet ingelogde bezoekers hebben geen toegang tot de geschiedenisviews', function () {
    $batches = ($this->createHistoryBatches)(
        '2026-01-15 12:34:56'
    );

    $routes = ($this->historyRoutes)($batches);

    foreach ($routes as $url) {
        $this->get($url)
            ->assertRedirect(route('login'));
    }
});

/*
|--------------------------------------------------------------------------
| Database-integriteit
|--------------------------------------------------------------------------
*/

test('de persoonlijke tijdzoneweergave wijzigt geen historische databasewaarden', function () {
    $utcTimestamp = '2026-12-31 23:34:56';

    $batches = ($this->createHistoryBatches)($utcTimestamp);
    $routes = ($this->historyRoutes)($batches);

    $stampBefore = $batches['stamp']->fresh()->getRawOriginal();
    $catalogBefore = $batches['catalog']->fresh()->getRawOriginal();

    $stampLogsBefore = $batches['stamp']->logs()
        ->orderBy('id')
        ->get()
        ->map(fn ($log) => $log->getRawOriginal())
        ->all();

    $catalogLogsBefore = $batches['catalog']->logs()
        ->orderBy('id')
        ->get()
        ->map(fn ($log) => $log->getRawOriginal())
        ->all();

    $this->actingAs($this->user);

    foreach ($routes as $url) {
        $this->get($url)->assertOk();
    }

    expect($batches['stamp']->fresh()->getRawOriginal())
        ->toBe($stampBefore)
        ->and($batches['catalog']->fresh()->getRawOriginal())
        ->toBe($catalogBefore);

    expect(
        $batches['stamp']->logs()
            ->orderBy('id')
            ->get()
            ->map(fn ($log) => $log->getRawOriginal())
            ->all()
    )->toBe($stampLogsBefore);

    expect(
        $batches['catalog']->logs()
            ->orderBy('id')
            ->get()
            ->map(fn ($log) => $log->getRawOriginal())
            ->all()
    )->toBe($catalogLogsBefore);

    $this->assertDatabaseHas('stamp_change_batches', [
        'id' => $batches['stamp']->id,
        'created_at' => $utcTimestamp,
        'updated_at' => $utcTimestamp,
    ]);

    $this->assertDatabaseHas('catalog_change_batches', [
        'id' => $batches['catalog']->id,
        'created_at' => $utcTimestamp,
        'updated_at' => $utcTimestamp,
    ]);
});

test('de geschiedenisweergave wijzigt de globale applicatietijdzone niet', function () {
    $batches = ($this->createHistoryBatches)(
        '2026-01-15 12:34:56'
    );

    $routes = ($this->historyRoutes)($batches);

    $originalApplicationTimezone = config('app.timezone');
    $originalPhpTimezone = date_default_timezone_get();

    expect($originalApplicationTimezone)->toBe('UTC');

    $this->actingAs($this->user);

    foreach ($routes as $url) {
        $this->get($url)->assertOk();

        expect(config('app.timezone'))
            ->toBe($originalApplicationTimezone)
            ->and(date_default_timezone_get())
            ->toBe($originalPhpTimezone);
    }
});

/*
|--------------------------------------------------------------------------
| Chronologische sortering
|--------------------------------------------------------------------------
*/

test('de geschiedenis blijft chronologisch gesorteerd tijdens de overgang naar wintertijd', function () {
    $earlier = ($this->createHistoryBatches)(
        '2026-10-25 00:45:00',
        'Eerdere historische bewerking'
    );

    $later = ($this->createHistoryBatches)(
        '2026-10-25 01:15:00',
        'Latere historische bewerking'
    );

    $routes = ($this->historyRoutes)($later);

    $this->actingAs($this->user);

    $stampResponse = $this->get($routes['stamp_index'])
        ->assertOk()
        ->assertSeeInOrder([
            'datetime="2026-10-25T01:15:00.000000Z"',
            'datetime="2026-10-25T00:45:00.000000Z"',
        ], false)
        ->assertSeeInOrder([
            'Latere historische bewerking',
            'Eerdere historische bewerking',
        ]);

    expect(
        $stampResponse->viewData('batches')->pluck('id')->all()
    )->toBe([
        $later['stamp']->id,
        $earlier['stamp']->id,
    ]);

    $catalogResponse = $this->get($routes['catalog_index'])
        ->assertOk()
        ->assertSeeInOrder([
            'datetime="2026-10-25T01:15:00.000000Z"',
            'datetime="2026-10-25T00:45:00.000000Z"',
        ], false)
        ->assertSeeInOrder([
            'Latere historische bewerking',
            'Eerdere historische bewerking',
        ]);

    expect(
        $catalogResponse->viewData('batches')->pluck('id')->all()
    )->toBe([
        $later['catalog']->id,
        $earlier['catalog']->id,
    ]);

    foreach ([$stampResponse, $catalogResponse] as $response) {
        $response
            ->assertSeeInOrder([
                '>25-10-2026 02:15</time>',
                '>25-10-2026 02:45</time>',
            ], false)
            ->assertSee(
                'title="Europe/Amsterdam (UTC+01:00)"',
                false
            )
            ->assertSee(
                'title="Europe/Amsterdam (UTC+02:00)"',
                false
            );
    }
});

test('geschiedenisbatches met hetzelfde tijdstip behouden de bestaande ID-sortering', function () {
    $first = ($this->createHistoryBatches)(
        '2026-01-15 12:34:56',
        'Eerste historische bewerking'
    );

    $second = ($this->createHistoryBatches)(
        '2026-01-15 12:34:56',
        'Tweede historische bewerking'
    );

    $routes = ($this->historyRoutes)($second);

    $this->actingAs($this->user);

    $stampResponse = $this->get($routes['stamp_index'])
        ->assertOk();

    expect(
        $stampResponse->viewData('batches')->pluck('id')->all()
    )->toBe([
        $second['stamp']->id,
        $first['stamp']->id,
    ]);

    $catalogResponse = $this->get($routes['catalog_index'])
        ->assertOk();

    expect(
        $catalogResponse->viewData('batches')->pluck('id')->all()
    )->toBe([
        $second['catalog']->id,
        $first['catalog']->id,
    ]);
});
