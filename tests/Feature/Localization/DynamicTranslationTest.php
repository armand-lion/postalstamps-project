<?php

use App\Models\CatalogChangeBatch;
use App\Models\PersonalCollectionChangeLog;
use App\Services\PersonalCollectionHistoryPresentationService;

beforeEach(function () {
    $this->originalLocale = app()->getLocale();

    config([
        'app.default_locale' => 'nl',
        'app.fallback_locale' => 'nl',
    ]);
});

afterEach(function () {
    app()->setLocale($this->originalLocale);
});

/*
|--------------------------------------------------------------------------
| Resultaattellers
|--------------------------------------------------------------------------
*/

dataset('dynamic-counter-translations', [
    'nl' => [
        'nl',
        [
            ['catalogus gevonden', 'catalogi gevonden'],
            ['entiteit gevonden', 'entiteiten gevonden'],
            ['postzegel gevonden', 'postzegels gevonden'],
            ['serie gevonden', 'series gevonden'],
        ],
    ],

    'en' => [
        'en',
        [
            ['catalog found', 'catalogs found'],
            ['entity found', 'entities found'],
            ['stamp found', 'stamps found'],
            ['stamp series found', 'stamp series found'],
        ],
    ],

    'de' => [
        'de',
        [
            ['Katalog gefunden', 'Kataloge gefunden'],
            ['Entität gefunden', 'Entitäten gefunden'],
            ['Briefmarke gefunden', 'Briefmarken gefunden'],
            ['Briefmarkenserie gefunden', 'Briefmarkenserien gefunden'],
        ],
    ],

    'fr' => [
        'fr',
        [
            ['catalogue trouvé', 'catalogues trouvés'],
            ['entité trouvée', 'entités trouvées'],
            ['timbre trouvé', 'timbres trouvés'],
            ['série de timbres trouvée', 'séries de timbres trouvées'],
        ],
    ],

    'es' => [
        'es',
        [
            ['catálogo encontrado', 'catálogos encontrados'],
            ['entidad encontrada', 'entidades encontradas'],
            ['sello encontrado', 'sellos encontrados'],
            ['serie de sellos encontrada', 'series de sellos encontradas'],
        ],
    ],
]);

test('resultaattellers gebruiken de juiste meervoudsvorm', function (
    string $locale,
    array $translations,
    int $count
) {
    app()->setLocale($locale);

    $keys = [
        ':count catalogus gevonden|:count catalogi gevonden',
        ':count entiteit gevonden|:count entiteiten gevonden',
        ':count stamp found|:count stamps found',
        ':count stamp series found|:count stamp series found',
    ];

    foreach ($keys as $index => $key) {
        [$singular, $plural] = $translations[$index];

        $expected = $count.' '.(
            $count === 1 ? $singular : $plural
        );

        expect(trans_choice($key, $count))
            ->toBe($expected);
    }
})->with('dynamic-counter-translations')
    ->with([0, 1, 2, 25]);

/*
|--------------------------------------------------------------------------
| Succesmeldingen bij bulkbewerkingen
|--------------------------------------------------------------------------
*/

dataset('dynamic-bulk-success-translations', [
    'nl' => [
        'nl',
        [
            0 => 'Geen postzegels gewijzigd.',
            1 => '1 postzegel is succesvol gewijzigd.',
            2 => '2 postzegels zijn succesvol gewijzigd.',
            25 => '25 postzegels zijn succesvol gewijzigd.',
        ],
    ],

    'en' => [
        'en',
        [
            0 => 'No stamps were updated.',
            1 => '1 stamp has been successfully updated.',
            2 => '2 stamps have been successfully updated.',
            25 => '25 stamps have been successfully updated.',
        ],
    ],

    'de' => [
        'de',
        [
            0 => 'Keine Briefmarken geändert.',
            1 => '1 Briefmarke wurde erfolgreich geändert.',
            2 => '2 Briefmarken wurden erfolgreich geändert.',
            25 => '25 Briefmarken wurden erfolgreich geändert.',
        ],
    ],

    'fr' => [
        'fr',
        [
            0 => 'Aucun timbre modifié.',
            1 => '1 timbre a été modifié avec succès.',
            2 => '2 timbres ont été modifiés avec succès.',
            25 => '25 timbres ont été modifiés avec succès.',
        ],
    ],

    'es' => [
        'es',
        [
            0 => 'No se ha modificado ningún sello.',
            1 => 'Se ha modificado correctamente 1 sello.',
            2 => 'Se han modificado correctamente 2 sellos.',
            25 => 'Se han modificado correctamente 25 sellos.',
        ],
    ],
]);

test('bulkbewerkingsmeldingen gebruiken de juiste meervoudsvorm', function (
    string $locale,
    array $translations,
    int $count
) {
    app()->setLocale($locale);

    expect(trans_choice(
        ':count postzegels zijn succesvol gewijzigd.',
        $count
    ))->toBe($translations[$count]);
})->with('dynamic-bulk-success-translations')
    ->with([0, 1, 2, 25]);

/*
|--------------------------------------------------------------------------
| Dynamische terugvalmeldingen
|--------------------------------------------------------------------------
*/

dataset('dynamic-fallback-translations', [
    'nl' => [
        'nl',
        'Onbekend veld',
        'Onbekende bewerking',
        'Onbekend type',
    ],

    'en' => [
        'en',
        'Unknown field',
        'Unknown operation',
        'Unknown type',
    ],

    'de' => [
        'de',
        'Unbekanntes Feld',
        'Unbekannter Vorgang',
        'Unbekannter Typ',
    ],

    'fr' => [
        'fr',
        'Champ inconnu',
        'Opération inconnue',
        'Type inconnu',
    ],

    'es' => [
        'es',
        'Campo desconocido',
        'Operación desconocida',
        'Tipo desconocido',
    ],
]);

dataset('dynamic-technical-identifiers', [
    'underscores' => ['future_catalog_value'],
    'hoofdletters' => ['Future_Catalog_Value'],
    'cijfers' => ['future_field_2026'],
    'koppeltekens' => ['future-catalog-value'],
    'unicode' => ['future_één_Über'],
]);

test('onbekende veldnamen worden vertaald zonder de identifier te wijzigen', function (
    string $locale,
    string $fieldLabel,
    string $operationLabel,
    string $typeLabel,
    string $identifier
) {
    app()->setLocale($locale);

    $service = app(
        PersonalCollectionHistoryPresentationService::class
    );

    expect($service->fieldLabel($identifier))
        ->toBe($fieldLabel.' ('.$identifier.')');
})->with('dynamic-fallback-translations')
    ->with('dynamic-technical-identifiers');

test('onbekende catalogusbewerkingen worden vertaald zonder de identifier te wijzigen', function (
    string $locale,
    string $fieldLabel,
    string $operationLabel,
    string $typeLabel,
    string $identifier
) {
    app()->setLocale($locale);

    $batch = new CatalogChangeBatch([
        'operation' => $identifier,
    ]);

    $originalAttributes = $batch->getAttributes();

    expect($batch->operationLabel())
        ->toBe($operationLabel.' ('.$identifier.')')
        ->and($batch->operation)
        ->toBe($identifier)
        ->and($batch->getAttributes())
        ->toBe($originalAttributes);
})->with('dynamic-fallback-translations')
    ->with('dynamic-technical-identifiers');

test('onbekende landtypen worden vertaald zonder de identifier te wijzigen', function (
    string $locale,
    string $fieldLabel,
    string $operationLabel,
    string $typeLabel,
    string $identifier
) {
    app()->setLocale($locale);

    expect(__('Onbekend type (:type)', [
        'type' => $identifier,
    ]))->toBe($typeLabel.' ('.$identifier.')');
})->with('dynamic-fallback-translations')
    ->with('dynamic-technical-identifiers');

/*
|--------------------------------------------------------------------------
| Bescherming van historische gegevens
|--------------------------------------------------------------------------
*/

test('vertaalde historische veldnamen wijzigen de oorspronkelijke gegevens niet', function (
    string $locale,
    string $fieldLabel,
    string $operationLabel,
    string $typeLabel
) {
    app()->setLocale($locale);

    $identifier = 'Future_Catalog_Value';

    $oldValues = [
        $identifier => 'Oorspronkelijke waarde',
    ];

    $newValues = [
        $identifier => 'Nieuwe waarde',
    ];

    $log = new PersonalCollectionChangeLog([
        'old_values' => $oldValues,
        'new_values' => $newValues,
    ]);

    $originalAttributes = $log->getAttributes();

    $service = app(
        PersonalCollectionHistoryPresentationService::class
    );

    $rows = $service->changeRows($log);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['field'])
        ->toBe($identifier)
        ->and($rows[0]['label'])
        ->toBe($fieldLabel.' ('.$identifier.')')
        ->and($rows[0]['old_value'])
        ->toBe('Oorspronkelijke waarde')
        ->and($rows[0]['new_value'])
        ->toBe('Nieuwe waarde')
        ->and($log->old_values)
        ->toBe($oldValues)
        ->and($log->new_values)
        ->toBe($newValues)
        ->and($log->getAttributes())
        ->toBe($originalAttributes);
})->with('dynamic-fallback-translations');

/*
|--------------------------------------------------------------------------
| Bekende vertaalbare labels
|--------------------------------------------------------------------------
*/

test('bekende veldnamen behouden hun bestaande vertaling', function (
    string $locale,
    string $fieldLabel,
    string $operationLabel,
    string $typeLabel
) {
    app()->setLocale($locale);

    $service = app(
        PersonalCollectionHistoryPresentationService::class
    );

    expect($service->fieldLabel('quantity'))
        ->toBe(__('Aantal'))
        ->and($service->fieldLabel('notes'))
        ->toBe(__('Opmerkingen'))
        ->and($service->fieldLabel('currency'))
        ->toBe(__('Valuta'))
        ->and($service->fieldLabel('locale'))
        ->toBe(__('Taal'));
})->with('dynamic-fallback-translations');

test('bekende catalogusbewerkingen behouden hun bestaande vertaling', function (
    string $locale,
    string $fieldLabel,
    string $operationLabel,
    string $typeLabel
) {
    app()->setLocale($locale);

    $operations = [
        'bulk_edit' => 'Bulkbewerking',
        'duplicate' => 'Cataloguseditie dupliceren',
        'stamp_create' => 'Postzegel aanmaken',
        'stamp_update' => 'Postzegel wijzigen',
        'review' => 'Cataloguswaarde controleren',
        'import_create' => 'Nieuwe cataloguseditie importeren',
        'import_merge' => 'Cataloguseditie aanvullen',
        'import_replace' => 'Cataloguseditie vervangen',
    ];

    foreach ($operations as $operation => $key) {
        $batch = new CatalogChangeBatch([
            'operation' => $operation,
        ]);

        expect($batch->operationLabel())
            ->toBe(__($key));
    }
})->with('dynamic-fallback-translations');

/*
|--------------------------------------------------------------------------
| Vertaalbare terugvalmeldingen zijn daadwerkelijk aanwezig
|--------------------------------------------------------------------------
*/

test('nieuwe terugvalmeldingen bestaan in iedere ondersteunde taal', function (
    string $locale,
    string $fieldLabel,
    string $operationLabel,
    string $typeLabel
) {
    app()->setLocale($locale);

    $translator = app('translator');

    expect($translator->hasForLocale(
        'Onbekend veld (:field)',
        $locale
    ))->toBeTrue()
        ->and($translator->hasForLocale(
            'Onbekende bewerking (:operation)',
            $locale
        ))->toBeTrue()
        ->and($translator->hasForLocale(
            'Onbekend type (:type)',
            $locale
        ))->toBeTrue();
})->with('dynamic-fallback-translations');
