<?php

use App\Models\Catalog;
use App\Models\CatalogChangeBatch;
use App\Models\CatalogChangeLog;
use App\Models\CatalogEdition;
use App\Models\Country;
use App\Models\Stamp;
use App\Models\StampChangeBatch;
use App\Models\StampChangeLog;
use App\Models\StampSeries;
use App\Models\User;

beforeEach(function () {
    config([
        'app.default_locale' => 'nl',
        'app.fallback_locale' => 'nl',
    ]);

    $this->admin = User::factory()->create([
        'is_admin' => true,
    ]);
});

/*
|--------------------------------------------------------------------------
| Onafhankelijke vertaalverwachtingen
|--------------------------------------------------------------------------
*/

dataset('http-dynamic-locales', [
    'nl' => [
        'nl',
        [
            ['catalogus gevonden', 'catalogi gevonden'],
            ['entiteit gevonden', 'entiteiten gevonden'],
            ['postzegel gevonden', 'postzegels gevonden'],
            ['serie gevonden', 'series gevonden'],
        ],
        'Onbekend type (future_country_type)',
    ],

    'en' => [
        'en',
        [
            ['catalog found', 'catalogs found'],
            ['entity found', 'entities found'],
            ['stamp found', 'stamps found'],
            ['stamp series found', 'stamp series found'],
        ],
        'Unknown type (future_country_type)',
    ],

    'de' => [
        'de',
        [
            ['Katalog gefunden', 'Kataloge gefunden'],
            ['Entität gefunden', 'Entitäten gefunden'],
            ['Briefmarke gefunden', 'Briefmarken gefunden'],
            ['Briefmarkenserie gefunden', 'Briefmarkenserien gefunden'],
        ],
        'Unbekannter Typ (future_country_type)',
    ],

    'fr' => [
        'fr',
        [
            ['catalogue trouvé', 'catalogues trouvés'],
            ['entité trouvée', 'entités trouvées'],
            ['timbre trouvé', 'timbres trouvés'],
            ['série de timbres trouvée', 'séries de timbres trouvées'],
        ],
        'Type inconnu (future_country_type)',
    ],

    'es' => [
        'es',
        [
            ['catálogo encontrado', 'catálogos encontrados'],
            ['entidad encontrada', 'entidades encontradas'],
            ['sello encontrado', 'sellos encontrados'],
            ['serie de sellos encontrada', 'series de sellos encontradas'],
        ],
        'Tipo desconocido (future_country_type)',
    ],
]);

dataset('http-dynamic-counts', [
    'nul' => [0],
    'een' => [1],
    'twee' => [2],
    'vijfentwintig' => [25],
]);

dataset('http-dynamic-counter-pages', [
    'catalogusoverzicht' => ['catalogs', 0],
    'landenoverzicht' => ['countries', 1],
    'postzegeloverzicht' => ['stamps', 2],
    'postzegelserieoverzicht' => ['series', 3],
    'postzegelseriedetail' => ['series-detail', 2],
    'bulkbewerkingspagina' => ['bulk-edit', 2],
]);

/*
|--------------------------------------------------------------------------
| Resultaattellers via daadwerkelijke HTTP-aanvragen
|--------------------------------------------------------------------------
*/

test('resultaattellers worden correct vertaald op de daadwerkelijke pagina', function (
    string $locale,
    array $translations,
    string $unknownType,
    int $count,
    string $page,
    int $translationIndex
) {
    $this->actingAs($this->admin)
        ->withSession([
            'locale' => $locale,
        ]);

    switch ($page) {
        case 'catalogs':
            for ($index = 1; $index <= $count; $index++) {
                Catalog::create([
                    'name' => 'HTTP testcatalogus '.$index,
                ]);
            }

            $url = route('backend.catalogs.index');
            break;

        case 'countries':
            Country::factory()->count($count)->create();

            $url = route('backend.countries.index');
            break;

        case 'stamps':
        case 'bulk-edit':
            $country = Country::factory()->create();

            Stamp::factory()->count($count)->create([
                'country_id' => $country->id,
            ]);

            $url = route(
                $page === 'stamps'
                    ? 'backend.stamps.index'
                    : 'backend.stamps.bulk-edit.index'
            );
            break;

        case 'series':
            $country = Country::factory()->create();

            for ($index = 1; $index <= $count; $index++) {
                StampSeries::create([
                    'country_id' => $country->id,
                    'name' => 'HTTP testserie '.$index,
                    'issue_year' => 2026,
                ]);
            }

            $url = route('backend.stamp-series.index');
            break;

        case 'series-detail':
            $country = Country::factory()->create();

            $series = StampSeries::create([
                'country_id' => $country->id,
                'name' => 'HTTP testserie detail',
                'issue_year' => 2026,
            ]);

            Stamp::factory()->count($count)->create([
                'country_id' => $country->id,
                'stamp_series_id' => $series->id,
            ]);

            $url = route('backend.stamp-series.show', $series);
            break;

        default:
            throw new LogicException('Onbekende HTTP-testpagina.');
    }

    [$singular, $plural] = $translations[$translationIndex];

    $expected = $count.' '.(
        $count === 1 ? $singular : $plural
    );

    $this->get($url)
        ->assertOk()
        ->assertSeeText($expected)
        ->assertDontSeeText(':count');

    expect(app()->getLocale())->toBe($locale);
})->with('http-dynamic-locales')
    ->with('http-dynamic-counts')
    ->with('http-dynamic-counter-pages');

/*
|--------------------------------------------------------------------------
| Onbekende landtypen
|--------------------------------------------------------------------------
*/

dataset('http-dynamic-country-pages', [
    'overzicht' => ['backend.countries.index'],
    'detail' => ['backend.countries.show'],
]);

test('een onbekend landtype krijgt een vertaalde terugvalwaarde zonder gegevenswijziging', function (
    string $locale,
    array $translations,
    string $unknownType,
    string $routeName
) {
    $country = Country::factory()->create([
        'name' => 'HTTP historisch testgebied',
        'entity_type' => 'future_country_type',
    ]);

    $originalAttributes = $country->fresh()->getAttributes();

    $url = $routeName === 'backend.countries.show'
        ? route($routeName, $country)
        : route($routeName);

    $this->actingAs($this->admin)
        ->withSession([
            'locale' => $locale,
        ])
        ->get($url)
        ->assertOk()
        ->assertSeeText($unknownType)
        ->assertSeeText('HTTP historisch testgebied')
        ->assertDontSeeText(':type');

    expect(app()->getLocale())->toBe($locale);

    expect($country->fresh()->getAttributes())
        ->toBe($originalAttributes);
})->with('http-dynamic-locales')
    ->with('http-dynamic-country-pages');

/*
|--------------------------------------------------------------------------
| Vertaalde succesmeldingen na daadwerkelijke bulkbewerkingen
|--------------------------------------------------------------------------
*/

dataset('http-dynamic-bulk-success', [
    'nl' => [
        'nl',
        '1 postzegel is succesvol gewijzigd.',
        '2 postzegels zijn succesvol gewijzigd.',
    ],

    'en' => [
        'en',
        '1 stamp has been successfully updated.',
        '2 stamps have been successfully updated.',
    ],

    'de' => [
        'de',
        '1 Briefmarke wurde erfolgreich geändert.',
        '2 Briefmarken wurden erfolgreich geändert.',
    ],

    'fr' => [
        'fr',
        '1 timbre a été modifié avec succès.',
        '2 timbres ont été modifiés avec succès.',
    ],

    'es' => [
        'es',
        'Se ha modificado correctamente 1 sello.',
        'Se han modificado correctamente 2 sellos.',
    ],
]);

test('een daadwerkelijke bulkbewerking toont de juiste vertaalde succesmelding', function (
    string $locale,
    string $singular,
    string $plural,
    int $count
) {
    $stamps = Stamp::factory()->count($count)->create([
        'designer' => 'Oorspronkelijke ontwerper',
    ]);

    $selectionKey = "stamp_bulk_selection.{$this->admin->id}";
    $operationsKey = "stamp_bulk_operations.{$this->admin->id}";
    $excludedKey = "stamp_bulk_excluded.{$this->admin->id}";

    $operations = [
        'country_operation' => 'unchanged',
        'issue_year_operation' => 'unchanged',
        'issue_date_operation' => 'unchanged',
        'stamp_series_operation' => 'unchanged',
        'face_value_operation' => 'unchanged',
        'currency_operation' => 'unchanged',
        'designer_operation' => 'set',
        'designer' => 'Nieuwe ontwerper',
        'printing_method_operation' => 'unchanged',
        'notes_operation' => 'unchanged',
        'theme_operation' => 'unchanged',
    ];

    $this->actingAs($this->admin)
        ->withSession([
            'locale' => $locale,
            $selectionKey => $stamps->modelKeys(),
            $operationsKey => $operations,
            $excludedKey => [],
        ]);

    $previewResponse = $this->get(
        route('backend.stamps.bulk-edit.preview.show')
    );

    $previewResponse->assertOk();

    $previewHash = $previewResponse->viewData('previewHash');

    expect($previewHash)->toBeString()->not->toBeEmpty();

    $expected = $count === 1 ? $singular : $plural;

    $this->post(
        route('backend.stamps.bulk-edit.apply'),
        [
            'confirmed' => '1',
            'preview_hash' => $previewHash,
        ]
    )
        ->assertRedirect(
            route('backend.stamps.bulk-edit.index')
        )
        ->assertSessionHas('success', $expected)
        ->assertSessionMissing('error')
        ->assertSessionMissing($selectionKey)
        ->assertSessionMissing($operationsKey)
        ->assertSessionMissing($excludedKey);

    $this->get(route('backend.stamps.bulk-edit.index'))
        ->assertOk()
        ->assertSeeText($expected);

    expect(app()->getLocale())->toBe($locale);

    expect(StampChangeBatch::count())->toBe(1)
        ->and(StampChangeLog::count())->toBe($count);

    $batch = StampChangeBatch::query()->sole();

    expect($batch->user_id)->toBe($this->admin->id)
        ->and($batch->operation)->toBe('bulk_edit')
        ->and($batch->stamp_count)->toBe($count)
        ->and($batch->operations)->toBe($operations);

    foreach ($stamps as $stamp) {
        expect($stamp->fresh()->designer)
            ->toBe('Nieuwe ontwerper');

        $log = $batch->logs()
            ->where('stamp_id', $stamp->id)
            ->sole();

        expect($log->old_values)->toBe([
            'designer' => 'Oorspronkelijke ontwerper',
        ])->and($log->new_values)->toBe([
            'designer' => 'Nieuwe ontwerper',
        ]);
    }
})->with('http-dynamic-bulk-success')
    ->with([1, 2]);

/*
|--------------------------------------------------------------------------
| Vertaalde terugvalwaarden in de wijzigingsgeschiedenis
|--------------------------------------------------------------------------
*/

dataset('http-dynamic-history-translations', [
    'nl' => [
        'nl',
        'Onbekende bewerking',
        'Onbekend veld',
    ],

    'en' => [
        'en',
        'Unknown operation',
        'Unknown field',
    ],

    'de' => [
        'de',
        'Unbekannter Vorgang',
        'Unbekanntes Feld',
    ],

    'fr' => [
        'fr',
        'Opération inconnue',
        'Champ inconnu',
    ],

    'es' => [
        'es',
        'Operación desconocida',
        'Campo desconocido',
    ],
]);

/*
|--------------------------------------------------------------------------
| Algemene postzegelgeschiedenis
|--------------------------------------------------------------------------
*/

test('onbekende algemene historische gegevens worden correct vertaald zonder gegevenswijziging', function (
    string $locale,
    string $operationLabel,
    string $fieldLabel,
    string $page
) {
    $operation = 'Future_Stamp_Operation_2026';
    $field = 'Future_Stamp_Field_2026';

    $description = 'Oorspronkelijke historische beschrijving';

    $oldValues = [
        $field => 'Oorspronkelijke historische waarde',
    ];

    $newValues = [
        $field => 'Nieuwe historische waarde',
    ];

    $stamp = Stamp::factory()->create([
        'name' => 'Testpostzegel historische terugvalwaarde',
    ]);

    $batch = StampChangeBatch::create([
        'user_id' => $this->admin->id,
        'user_name' => $this->admin->name,
        'operation' => $operation,
        'description' => $description,
        'stamp_count' => 1,
        'operations' => [
            $field => 'set',
        ],
    ]);

    $log = $batch->logs()->create([
        'stamp_id' => $stamp->id,
        'stamp_name' => $stamp->name,
        'old_values' => $oldValues,
        'new_values' => $newValues,
    ]);

    $originalBatchAttributes = $batch->fresh()->getAttributes();
    $originalLogAttributes = $log->fresh()->getAttributes();

    $expectedOperation = $operationLabel.' ('.$operation.')';
    $expectedField = $fieldLabel.' ('.$field.')';

    $this->actingAs($this->admin)
        ->withSession([
            'locale' => $locale,
        ]);

    $url = $page === 'index'
        ? route('backend.stamps.history.index')
        : route('backend.stamps.history.show', $batch->id);

    $response = $this->get($url);

    $response
        ->assertOk()
        ->assertSeeText($expectedOperation)
        ->assertSeeText($description);

    if ($page === 'show') {
        $response
            ->assertSeeText($expectedField)
            ->assertSeeText($oldValues[$field])
            ->assertSeeText($newValues[$field]);
    }

    expect(app()->getLocale())->toBe($locale);

    $storedBatch = $batch->fresh();
    $storedLog = $log->fresh();

    expect($storedBatch->operation)->toBe($operation)
        ->and($storedBatch->description)->toBe($description)
        ->and($storedBatch->operations)->toBe([
            $field => 'set',
        ])
        ->and($storedBatch->getAttributes())
        ->toBe($originalBatchAttributes)
        ->and($storedLog->old_values)->toBe($oldValues)
        ->and($storedLog->new_values)->toBe($newValues)
        ->and($storedLog->getAttributes())
        ->toBe($originalLogAttributes);

    expect(StampChangeBatch::count())->toBe(1)
        ->and(StampChangeLog::count())->toBe(1);
})->with('http-dynamic-history-translations')
    ->with([
        'overzicht' => 'index',
        'detail' => 'show',
    ]);

/*
|--------------------------------------------------------------------------
| Catalogusgeschiedenis
|--------------------------------------------------------------------------
*/

test('onbekende historische catalogusgegevens worden correct vertaald zonder gegevenswijziging', function (
    string $locale,
    string $operationLabel,
    string $fieldLabel,
    string $page
) {
    $operation = 'Future_Catalog_Operation_2026';
    $field = 'Future_Catalog_Field_2026';

    $description = 'Oorspronkelijke historische catalogusbeschrijving';

    $oldValues = [
        $field => 'Oorspronkelijke historische cataloguswaarde',
    ];

    $newValues = [
        $field => 'Nieuwe historische cataloguswaarde',
    ];

    $catalog = Catalog::create([
        'name' => 'Testcatalogus historische terugvalwaarde',
        'abbreviation' => 'THT',
    ]);

    $edition = CatalogEdition::create([
        'catalog_id' => $catalog->id,
        'edition_name' => 'Editie 2026',
        'edition_year' => 2026,
    ]);

    $batch = CatalogChangeBatch::create([
        'catalog_edition_id' => $edition->id,
        'user_id' => $this->admin->id,
        'user_name' => $this->admin->name,
        'operation' => $operation,
        'description' => $description,
        'catalog_name' => $catalog->name,
        'catalog_edition_name' => $edition->edition_name,
    ]);

    $log = CatalogChangeLog::create([
        'catalog_change_batch_id' => $batch->id,
        'catalog_edition_id' => $edition->id,
        'stamp_id' => null,
        'stamp_series_id' => null,
        'condition_id' => null,
        'record_type' => 'stamp_catalog_entry',
        'record_id' => 123,
        'action' => 'updated',
        'old_values' => $oldValues,
        'new_values' => $newValues,
    ]);

    $originalBatchAttributes = $batch->fresh()->getAttributes();
    $originalLogAttributes = $log->fresh()->getAttributes();

    $expectedOperation = $operationLabel.' ('.$operation.')';
    $expectedField = $fieldLabel.' ('.$field.')';

    $this->actingAs($this->admin)
        ->withSession([
            'locale' => $locale,
        ]);

    $url = $page === 'index'
        ? route('backend.catalogs.editions.history.index', [
            $catalog,
            $edition,
        ])
        : route('backend.catalogs.editions.history.show', [
            $catalog,
            $edition,
            $batch,
        ]);

    $response = $this->get($url);

    $response
        ->assertOk()
        ->assertSeeText($expectedOperation)
        ->assertSeeText($description);

    if ($page === 'show') {
        $response
            ->assertSeeText($expectedField)
            ->assertSeeText($oldValues[$field])
            ->assertSeeText($newValues[$field]);
    }

    expect(app()->getLocale())->toBe($locale);

    $storedBatch = $batch->fresh();
    $storedLog = $log->fresh();

    expect($storedBatch->operation)->toBe($operation)
        ->and($storedBatch->description)->toBe($description)
        ->and($storedBatch->catalog_name)->toBe($catalog->name)
        ->and($storedBatch->catalog_edition_name)
        ->toBe($edition->edition_name)
        ->and($storedBatch->getAttributes())
        ->toBe($originalBatchAttributes)
        ->and($storedLog->old_values)->toBe($oldValues)
        ->and($storedLog->new_values)->toBe($newValues)
        ->and($storedLog->getAttributes())
        ->toBe($originalLogAttributes);

    expect(CatalogChangeBatch::count())->toBe(1)
        ->and(CatalogChangeLog::count())->toBe(1);
})->with('http-dynamic-history-translations')
    ->with([
        'overzicht' => 'index',
        'detail' => 'show',
    ]);
