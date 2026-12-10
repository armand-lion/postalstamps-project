<?php

use App\Enums\PersonalCollectionChangeAction;
use App\Enums\PersonalCollectionCopyType;
use App\Enums\PersonalCollectionEntityType;
use App\Enums\PersonalCollectionOperation;
use App\Models\AcquisitionMethod;
use App\Models\Collectible;
use App\Models\CollectibleType;
use App\Models\Condition;
use App\Models\Country;
use App\Models\GumCondition;
use App\Models\PersonalCollectionChangeLog;
use App\Models\Stamp;
use App\Services\PersonalCollectionHistoryPresentationService;

beforeEach(function () {
    app()->setLocale('nl');

    $this->service = app(
        PersonalCollectionHistoryPresentationService::class
    );
});

/*
|--------------------------------------------------------------------------
| Historische veldnamen
|--------------------------------------------------------------------------
*/

test('historische velden krijgen een leesbare veldnaam', function (
    string $field,
    string $expected
) {
    expect($this->service->fieldLabel($field))
        ->toBe($expected);
})->with([
    ['stamp_id', 'Postzegel'],
    ['collectible_id', 'Verzamelobject'],
    ['condition_id', 'Conditie'],
    ['quantity', 'Aantal'],
    ['acquisition_date', 'Aankoopdatum'],
    ['purchase_price', 'Aankoopprijs'],
    ['purchase_currency', 'Aankoopvaluta'],
    ['acquisition_method', 'Verkrijgingswijze'],
    ['watermark', 'Watermerk'],
    ['perforation', 'Tanding'],
    ['gum_condition', 'Gomconditie'],
    ['is_variant', 'Bijzondere variant / afwijking'],
    ['variant_description', 'Beschrijving van de afwijking'],
    ['notes', 'Opmerkingen'],
    ['path', 'Bestandspad'],
    ['image_type', 'Afbeeldingstype'],
    ['alt_text', 'Alternatieve tekst'],
    ['is_primary', 'Primaire afbeelding'],
    ['valuation_date', 'Waarderingsdatum'],
    ['value', 'Waarde'],
    ['currency', 'Valuta'],
    ['source', 'Bron'],
    ['locale', 'Taal'],
]);

test('een onbekend historisch veld krijgt een vertaalde terugval met behoud van de technische identificatiecode', function () {
    app()->setLocale('nl');

    expect($this->service->fieldLabel('future_history_field'))
        ->toBe('Onbekend veld (future_history_field)');
});

/*
|--------------------------------------------------------------------------
| Enumlabels
|--------------------------------------------------------------------------
*/

test('alle persoonlijke geschiedenisbewerkingen hebben een label', function () {
    $cases = PersonalCollectionOperation::cases();

    expect($cases)->toHaveCount(12);

    $labels = [];

    foreach ($cases as $case) {
        expect($case->label())
            ->toBeString()
            ->not->toBeEmpty()
            ->not->toBe($case->value);

        $labels[] = $case->label();
    }

    expect(array_unique($labels))->toHaveCount(12);
});

test('alle persoonlijke geschiedenisacties hebben een label', function () {
    expect(PersonalCollectionChangeAction::Created->label())
        ->toBe('Aangemaakt')
        ->and(PersonalCollectionChangeAction::Updated->label())
        ->toBe('Gewijzigd')
        ->and(PersonalCollectionChangeAction::Deleted->label())
        ->toBe('Verwijderd');
});

test('alle persoonlijke geschiedenisacties hebben een badgeklasse', function () {
    $classes = [];

    foreach (PersonalCollectionChangeAction::cases() as $case) {
        expect($case->badgeClasses())
            ->toBeString()
            ->not->toBeEmpty();

        $classes[] = $case->badgeClasses();
    }

    expect(array_unique($classes))->toHaveCount(3);
});

test('beide persoonlijke exemplaartypen hebben een eigen label', function () {
    $cases = PersonalCollectionCopyType::cases();

    expect($cases)->toHaveCount(2);

    $labels = [];

    foreach ($cases as $case) {
        expect($case->label())
            ->toBeString()
            ->not->toBeEmpty()
            ->not->toBe($case->value);

        $labels[] = $case->label();
    }

    expect(array_unique($labels))->toHaveCount(2);
});

test('alle persoonlijke geschiedenisentiteiten hebben een eigen label', function () {
    $cases = PersonalCollectionEntityType::cases();

    expect($cases)->toHaveCount(4);

    $labels = [];

    foreach ($cases as $case) {
        expect($case->label())
            ->toBeString()
            ->not->toBeEmpty()
            ->not->toBe($case->value);

        $labels[] = $case->label();
    }

    expect(array_unique($labels))->toHaveCount(4);
});

/*
|--------------------------------------------------------------------------
| Lege en gewone historische waarden
|--------------------------------------------------------------------------
*/

test('lege historische waarden worden als null weergegeven', function (
    string $field,
    mixed $value
) {
    expect($this->service->formatValue($field, $value))
        ->toBeNull();
})->with([
    ['notes', null],
    ['notes', ''],
    ['quantity', null],
    ['purchase_price', ''],
    ['acquisition_date', null],
    ['condition_id', null],
    ['is_variant', null],
    ['is_primary', ''],
    ['image_type', null],
    ['locale', ''],
]);

test('gewone historische waarden blijven behouden', function (
    string $field,
    mixed $value,
    string $expected
) {
    expect($this->service->formatValue($field, $value))
        ->toBe($expected);
})->with([
    ['quantity', 0, '0'],
    ['quantity', 1, '1'],
    ['quantity', 9999, '9999'],
    ['quantity', -1, '-1'],
    ['quantity', '0', '0'],
    ['currency', 'EUR', 'EUR'],
    ['purchase_currency', 'USD', 'USD'],
    ['watermark', 'Kroon', 'Kroon'],
    ['perforation', '12½', '12½'],
    ['source', 'Eigen waardering', 'Eigen waardering'],
    ['notes', 'Historische opmerking', 'Historische opmerking'],
    ['notes', "Regel één\nRegel twee", "Regel één\nRegel twee"],
    ['notes', '  Tekst met spaties  ', '  Tekst met spaties  '],
    ['path', 'copies/old/front.jpg', 'copies/old/front.jpg'],
    ['alt_text', 'Oude afbeelding', 'Oude afbeelding'],
    ['variant_description', 'Afwijkende kleur', 'Afwijkende kleur'],
    ['future_field', 'Onbekende waarde', 'Onbekende waarde'],
]);

test('historische html wordt niet door de presentatieservice gewijzigd', function () {
    $value = '<script>alert("historisch")</script>';

    expect($this->service->formatValue('notes', $value))
        ->toBe($value);
});

test('onbekende gestructureerde historische waarden blijven leesbaar', function () {
    $value = [
        'name' => 'Historische waarde',
        'quantity' => 0,
        'active' => false,
    ];

    $formatted = $this->service->formatValue(
        'future_field',
        $value
    );

    expect(json_decode($formatted, true))
        ->toBe($value);
});

/*
|--------------------------------------------------------------------------
| Booleans
|--------------------------------------------------------------------------
*/

test('historische booleans worden leesbaar weergegeven', function (
    string $field,
    mixed $value,
    string $expected
) {
    expect($this->service->formatValue($field, $value))
        ->toBe($expected);
})->with([
    ['is_variant', true, 'Ja'],
    ['is_variant', false, 'Nee'],
    ['is_variant', 1, 'Ja'],
    ['is_variant', 0, 'Nee'],
    ['is_variant', '1', 'Ja'],
    ['is_variant', '0', 'Nee'],
    ['is_primary', true, 'Ja'],
    ['is_primary', false, 'Nee'],
    ['is_primary', 1, 'Ja'],
    ['is_primary', 0, 'Nee'],
    ['is_primary', '1', 'Ja'],
    ['is_primary', '0', 'Nee'],
    ['is_primary', 'onbekend', 'onbekend'],
    ['is_variant', 2, '2'],
    ['future_field', true, 'Ja'],
    ['future_field', false, 'Nee'],
]);

/*
|--------------------------------------------------------------------------
| Decimale waarden
|--------------------------------------------------------------------------
*/

test('historische bedragen worden in de actieve taal weergegeven', function (
    string $locale,
    string $field,
    mixed $value,
    string $expected
) {
    app()->setLocale($locale);

    expect($this->service->formatValue($field, $value))
        ->toBe($expected);
})->with([
    ['nl', 'purchase_price', '12.50', '12,50'],
    ['nl', 'purchase_price', '0.00', '0,00'],
    ['nl', 'purchase_price', 0, '0,00'],
    ['nl', 'purchase_price', '-12.50', '-12,50'],
    ['nl', 'purchase_price', '1234.56', '1.234,56'],
    ['nl', 'value', '125.00', '125,00'],
    ['nl', 'value', '12.5', '12,50'],
    ['nl', 'value', 12, '12,00'],
    ['en', 'purchase_price', '12.50', '12.50'],
    ['en', 'purchase_price', '0.00', '0.00'],
    ['en', 'purchase_price', '1234.56', '1,234.56'],
    ['en', 'value', '-12.50', '-12.50'],
    ['en', 'value', 12, '12.00'],
]);

test('een onbekende historische bedragnotatie blijft behouden', function () {
    expect($this->service->formatValue('purchase_price', 'onbekend'))
        ->toBe('onbekend')
        ->and($this->service->formatValue('value', 'niet gewaardeerd'))
        ->toBe('niet gewaardeerd');
});

/*
|--------------------------------------------------------------------------
| Kalenderdatums
|--------------------------------------------------------------------------
*/

test('historische kalenderdatums worden zonder tijdzoneconversie weergegeven', function (
    string $field,
    string $value,
    string $expected
) {
    expect($this->service->formatValue($field, $value))
        ->toBe($expected);
})->with([
    ['acquisition_date', '2026-01-15', '15-01-2026'],
    ['acquisition_date', '2026-12-31', '31-12-2026'],
    ['acquisition_date', '1840-05-06', '06-05-1840'],
    ['acquisition_date', '2024-02-29', '29-02-2024'],
    ['valuation_date', '2026-03-29', '29-03-2026'],
    ['valuation_date', '2026-10-25', '25-10-2026'],
    ['valuation_date', '2026-01-01', '01-01-2026'],
    ['valuation_date', '2000-02-29', '29-02-2000'],
]);

test('ongeldige historische kalenderdatums worden niet stilzwijgend gecorrigeerd', function (
    string $value
) {
    expect($this->service->formatValue('acquisition_date', $value))
        ->toBe($value);
})->with([
    '2026-02-29',
    '1900-02-29',
    '2026-02-30',
    '2026-04-31',
    '2026-13-01',
    '2026-00-15',
    '2026-01-00',
    '2026-01-32',
    '15-01-2026',
    '2026-1-5',
    '2026-01-15 12:34:56',
    'onbekend',
]);

/*
|--------------------------------------------------------------------------
| Afbeeldingstypen en talen
|--------------------------------------------------------------------------
*/

test('historische afbeeldingstypen worden leesbaar weergegeven', function (
    string $value,
    string $expected
) {
    expect($this->service->formatValue('image_type', $value))
        ->toBe($expected);
})->with([
    ['front', 'Voorzijde'],
    ['back', 'Achterzijde'],
    ['detail', 'Detail'],
    ['future_image_type', 'future_image_type'],
]);

test('historische taalcodes worden leesbaar weergegeven', function (
    string $value,
    string $expected
) {
    expect($this->service->formatValue('locale', $value))
        ->toBe($expected);
})->with([
    ['nl', 'Nederlands (nl)'],
    ['en', 'Engels (en)'],
    ['de', 'Duits (de)'],
    ['fr', 'Frans (fr)'],
    ['es', 'Spaans (es)'],
    ['it', 'it'],
    ['unknown', 'unknown'],
]);

/*
|--------------------------------------------------------------------------
| Historische referentiegegevens
|--------------------------------------------------------------------------
*/

test('een bestaande postzegel wordt met naam en oorspronkelijk id weergegeven', function () {
    $stamp = Stamp::factory()->create([
        'name' => 'Historische referentiepostzegel',
    ]);

    $formatted = $this->service->formatValue(
        'stamp_id',
        $stamp->id
    );

    expect($formatted)
        ->toContain((string) $stamp->id)
        ->toContain(
            $stamp->translationWithFallback()->name
                ?? $stamp->name
        );
});

test('een bestaand verzamelobject wordt met naam en oorspronkelijk id weergegeven', function () {
    $country = Country::factory()->create();

    $type = CollectibleType::create([
        'slug' => 'fdc',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $collectible = Collectible::create([
        'collectible_type_id' => $type->id,
        'country_id' => $country->id,
        'name' => 'Historisch referentieverzamelobject',
        'issue_year' => 2026,
    ]);

    expect(
        $this->service->formatValue(
            'collectible_id',
            $collectible->id
        )
    )->toBe(
        'Historisch referentieverzamelobject ('
            .$collectible->id.')'
    );
});

test('ontbrekende numerieke referenties behouden hun oorspronkelijke id', function (
    string $field
) {
    expect($this->service->formatValue($field, 999999999))
        ->toBe('999999999');
})->with([
    'stamp_id',
    'collectible_id',
    'condition_id',
]);

test('ontbrekende slugreferenties behouden hun oorspronkelijke slug', function (
    string $field
) {
    expect(
        $this->service->formatValue(
            $field,
            'historische-onbekende-slug'
        )
    )->toBe('historische-onbekende-slug');
})->with([
    'acquisition_method',
    'gum_condition',
]);

test('ongeldige numerieke referenties blijven als oorspronkelijke tekst beschikbaar', function (
    string $field
) {
    expect(
        $this->service->formatValue(
            $field,
            'historische-referentie'
        )
    )->toBe('historische-referentie');
})->with([
    'stamp_id',
    'collectible_id',
    'condition_id',
]);

test('een gewijzigde referentienaam wordt door een nieuwe service-instantie weergegeven', function () {
    $stamp = Stamp::factory()->create([
        'name' => 'Oorspronkelijke naam',
    ]);

    $stamp->update([
        'name' => 'Actuele naam',
    ]);

    $service = new PersonalCollectionHistoryPresentationService;

    $stamp->refresh();

    expect($service->formatValue('stamp_id', $stamp->id))
        ->toContain((string) $stamp->id)
        ->toContain(
            $stamp->translationWithFallback()->name
                ?? $stamp->name
        );
});

/*
|--------------------------------------------------------------------------
| Historische wijzigingsregels
|--------------------------------------------------------------------------
*/

test('een toevoeging bevat uitsluitend nieuwe historische waarden', function () {
    $log = new PersonalCollectionChangeLog([
        'action' => PersonalCollectionChangeAction::Created,
        'old_values' => null,
        'new_values' => [
            'quantity' => 1,
            'is_variant' => false,
            'purchase_price' => '12.50',
        ],
    ]);

    expect($this->service->changeRows($log))->toBe([
        [
            'field' => 'quantity',
            'label' => 'Aantal',
            'old_value' => null,
            'new_value' => '1',
        ],
        [
            'field' => 'is_variant',
            'label' => 'Bijzondere variant / afwijking',
            'old_value' => null,
            'new_value' => 'Nee',
        ],
        [
            'field' => 'purchase_price',
            'label' => 'Aankoopprijs',
            'old_value' => null,
            'new_value' => '12,50',
        ],
    ]);
});

test('een wijziging toont de oude en nieuwe historische waarden', function () {
    $log = new PersonalCollectionChangeLog([
        'action' => PersonalCollectionChangeAction::Updated,
        'old_values' => [
            'quantity' => 1,
            'notes' => 'Oude opmerking',
        ],
        'new_values' => [
            'quantity' => 3,
            'notes' => 'Nieuwe opmerking',
        ],
    ]);

    expect($this->service->changeRows($log))->toBe([
        [
            'field' => 'quantity',
            'label' => 'Aantal',
            'old_value' => '1',
            'new_value' => '3',
        ],
        [
            'field' => 'notes',
            'label' => 'Opmerkingen',
            'old_value' => 'Oude opmerking',
            'new_value' => 'Nieuwe opmerking',
        ],
    ]);
});

test('een verwijdering bevat uitsluitend oude historische waarden', function () {
    $log = new PersonalCollectionChangeLog([
        'action' => PersonalCollectionChangeAction::Deleted,
        'old_values' => [
            'quantity' => 2,
            'notes' => 'Verwijderd exemplaar',
        ],
        'new_values' => null,
    ]);

    expect($this->service->changeRows($log))->toBe([
        [
            'field' => 'quantity',
            'label' => 'Aantal',
            'old_value' => '2',
            'new_value' => null,
        ],
        [
            'field' => 'notes',
            'label' => 'Opmerkingen',
            'old_value' => 'Verwijderd exemplaar',
            'new_value' => null,
        ],
    ]);
});

test('historische nulwaarden en booleans worden niet als ontbrekend behandeld', function () {
    $log = new PersonalCollectionChangeLog([
        'old_values' => [
            'quantity' => 0,
            'is_variant' => false,
            'purchase_price' => '0.00',
        ],
        'new_values' => [
            'quantity' => 1,
            'is_variant' => true,
            'purchase_price' => '10.00',
        ],
    ]);

    $rows = collect(
        $this->service->changeRows($log)
    )->keyBy('field');

    expect($rows['quantity']['old_value'])
        ->toBe('0')
        ->and($rows['is_variant']['old_value'])
        ->toBe('Nee')
        ->and($rows['purchase_price']['old_value'])
        ->toBe('0,00')
        ->and($rows['is_variant']['new_value'])
        ->toBe('Ja');
});

test('een historische waarde kan worden leeggemaakt', function () {
    $log = new PersonalCollectionChangeLog([
        'old_values' => [
            'notes' => 'Oorspronkelijke opmerking',
        ],
        'new_values' => [
            'notes' => null,
        ],
    ]);

    expect($this->service->changeRows($log))->toBe([
        [
            'field' => 'notes',
            'label' => 'Opmerkingen',
            'old_value' => 'Oorspronkelijke opmerking',
            'new_value' => null,
        ],
    ]);
});

test('verschillende historische veldsets worden volledig gecombineerd', function () {
    $log = new PersonalCollectionChangeLog([
        'old_values' => [
            'notes' => 'Oude opmerking',
            'quantity' => 1,
        ],
        'new_values' => [
            'quantity' => 2,
            'source' => 'Nieuwe bron',
        ],
    ]);

    $rows = $this->service->changeRows($log);

    expect(array_column($rows, 'field'))
        ->toBe(['notes', 'quantity', 'source'])
        ->and($rows[0]['new_value'])
        ->toBeNull()
        ->and($rows[2]['old_value'])
        ->toBeNull()
        ->and($rows[2]['new_value'])
        ->toBe('Nieuwe bron');
});

test('lege historische snapshots produceren geen wijzigingsregels', function (
    ?array $oldValues,
    ?array $newValues
) {
    $log = new PersonalCollectionChangeLog([
        'old_values' => $oldValues,
        'new_values' => $newValues,
    ]);

    expect($this->service->changeRows($log))
        ->toBe([]);
})->with([
    [null, null],
    [[], []],
    [null, []],
    [[], null],
]);

test('de presentatie wijzigt de oorspronkelijke historische snapshots niet', function () {
    $log = new PersonalCollectionChangeLog([
        'old_values' => [
            'quantity' => 0,
            'is_variant' => false,
            'purchase_price' => '12.50',
            'acquisition_date' => '2026-01-15',
        ],
        'new_values' => [
            'quantity' => 2,
            'is_variant' => true,
            'purchase_price' => '15.00',
            'acquisition_date' => '2026-01-16',
        ],
    ]);

    $originalAttributes = $log->getAttributes();
    $originalOldValues = $log->old_values;
    $originalNewValues = $log->new_values;

    $this->service->changeRows($log);

    expect($log->getAttributes())
        ->toBe($originalAttributes)
        ->and($log->old_values)
        ->toBe($originalOldValues)
        ->and($log->new_values)
        ->toBe($originalNewValues);
});

test('de presentatieservice wijzigt de globale tijdzone niet', function () {
    $applicationTimezone = config('app.timezone');
    $phpTimezone = date_default_timezone_get();

    $this->service->formatValue(
        'acquisition_date',
        '2026-12-31'
    );

    $this->service->formatValue(
        'valuation_date',
        '2026-01-01'
    );

    expect(config('app.timezone'))
        ->toBe($applicationTimezone)
        ->and(date_default_timezone_get())
        ->toBe($phpTimezone);
});

/*
|--------------------------------------------------------------------------
| Aanvullende referentie- en vertaaltests
|--------------------------------------------------------------------------
*/

test('bestaande historische referenties gebruiken de actieve taal', function (
    string $modelClass,
    string $field,
    bool $useSlug
) {
    config(['app.fallback_locale' => 'nl']);

    $reference = $modelClass::create([
        'slug' => 'historische-testreferentie',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $reference->translations()->createMany([
        [
            'locale' => 'nl',
            'name' => 'Nederlandse referentienaam',
        ],
        [
            'locale' => 'en',
            'name' => 'English reference name',
        ],
        [
            'locale' => 'de',
            'name' => 'Deutscher Referenzname',
        ],
        [
            'locale' => 'fr',
            'name' => 'Nom de référence français',
        ],
        [
            'locale' => 'es',
            'name' => 'Nombre de referencia español',
        ],
    ]);

    $identifier = $useSlug
        ? $reference->slug
        : $reference->id;

    $expectedTranslations = [
        'nl' => 'Nederlandse referentienaam',
        'en' => 'English reference name',
        'de' => 'Deutscher Referenzname',
        'fr' => 'Nom de référence français',
        'es' => 'Nombre de referencia español',
    ];

    foreach ($expectedTranslations as $locale => $name) {
        app()->setLocale($locale);

        expect(
            $this->service->formatValue($field, $identifier)
        )->toBe($name.' ('.$identifier.')');
    }
})->with([
    'conditie' => [
        Condition::class,
        'condition_id',
        false,
    ],
    'verkrijgingswijze' => [
        AcquisitionMethod::class,
        'acquisition_method',
        true,
    ],
    'gomconditie' => [
        GumCondition::class,
        'gum_condition',
        true,
    ],
]);

test('historische referenties gebruiken de nederlandse terugvalvertaling', function (
    string $modelClass,
    string $field,
    bool $useSlug
) {
    config(['app.fallback_locale' => 'nl']);

    $reference = $modelClass::create([
        'slug' => 'historische-terugvalreferentie',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $reference->translations()->create([
        'locale' => 'nl',
        'name' => 'Nederlandse terugvalnaam',
    ]);

    $identifier = $useSlug
        ? $reference->slug
        : $reference->id;

    foreach (['en', 'de', 'fr', 'es'] as $locale) {
        app()->setLocale($locale);

        expect(
            $this->service->formatValue($field, $identifier)
        )->toBe(
            'Nederlandse terugvalnaam ('.$identifier.')'
        );
    }
})->with([
    'conditie' => [
        Condition::class,
        'condition_id',
        false,
    ],
    'verkrijgingswijze' => [
        AcquisitionMethod::class,
        'acquisition_method',
        true,
    ],
    'gomconditie' => [
        GumCondition::class,
        'gum_condition',
        true,
    ],
]);

test('een bestaande conditie zonder vertaling toont de slug en het oorspronkelijke id', function () {
    $condition = Condition::create([
        'slug' => 'conditie-zonder-vertaling',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    expect(
        $this->service->formatValue(
            'condition_id',
            $condition->id
        )
    )->toBe(
        'conditie-zonder-vertaling ('.$condition->id.')'
    );
});

test('historische slugreferenties zonder vertaling behouden hun oorspronkelijke slug', function (
    string $modelClass,
    string $field
) {
    $reference = $modelClass::create([
        'slug' => 'referentie-zonder-vertaling',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    expect(
        $this->service->formatValue(
            $field,
            $reference->slug
        )
    )->toBe($reference->slug);
})->with([
    'verkrijgingswijze' => [
        AcquisitionMethod::class,
        'acquisition_method',
    ],
    'gomconditie' => [
        GumCondition::class,
        'gum_condition',
    ],
]);

test('inactieve referentiegegevens blijven beschikbaar voor historische weergave', function (
    string $modelClass,
    string $field,
    bool $useSlug
) {
    $reference = $modelClass::create([
        'slug' => 'inactieve-historische-referentie',
        'sort_order' => 1,
        'is_active' => false,
    ]);

    $reference->translations()->create([
        'locale' => 'nl',
        'name' => 'Inactieve historische referentie',
    ]);

    $identifier = $useSlug
        ? $reference->slug
        : $reference->id;

    expect(
        $this->service->formatValue($field, $identifier)
    )->toBe(
        'Inactieve historische referentie ('.$identifier.')'
    );
})->with([
    'conditie' => [
        Condition::class,
        'condition_id',
        false,
    ],
    'verkrijgingswijze' => [
        AcquisitionMethod::class,
        'acquisition_method',
        true,
    ],
    'gomconditie' => [
        GumCondition::class,
        'gum_condition',
        true,
    ],
]);

test('verwijderde historische referenties behouden hun oorspronkelijke identificatie', function (
    string $modelClass,
    string $field,
    bool $useSlug
) {
    $reference = $modelClass::create([
        'slug' => 'verwijderde-historische-referentie',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $identifier = $useSlug
        ? $reference->slug
        : $reference->id;

    $reference->delete();

    expect(
        $this->service->formatValue($field, $identifier)
    )->toBe((string) $identifier);
})->with([
    'conditie' => [
        Condition::class,
        'condition_id',
        false,
    ],
    'verkrijgingswijze' => [
        AcquisitionMethod::class,
        'acquisition_method',
        true,
    ],
    'gomconditie' => [
        GumCondition::class,
        'gum_condition',
        true,
    ],
]);

test('historische postzegelreferenties gebruiken de actieve taal', function () {
    config(['app.fallback_locale' => 'nl']);

    $stamp = Stamp::factory()->create([
        'name' => 'Basisnaam postzegel',
    ]);

    $translations = [
        'nl' => 'Nederlandse postzegelnaam',
        'en' => 'English stamp name',
        'de' => 'Deutscher Briefmarkenname',
        'fr' => 'Nom français du timbre',
        'es' => 'Nombre español del sello',
    ];

    foreach ($translations as $locale => $name) {
        $stamp->translations()->updateOrCreate(
            ['locale' => $locale],
            ['name' => $name]
        );
    }

    foreach ($translations as $locale => $name) {
        app()->setLocale($locale);

        expect(
            $this->service->formatValue(
                'stamp_id',
                $stamp->id
            )
        )->toBe($name.' ('.$stamp->id.')');
    }
});

test('een historische postzegelreferentie gebruikt de nederlandse terugvalvertaling', function () {
    config(['app.fallback_locale' => 'nl']);

    $stamp = Stamp::factory()->create([
        'name' => 'Basisnaam postzegel',
    ]);

    $stamp->translations()->delete();

    $stamp->translations()->create([
        'locale' => 'nl',
        'name' => 'Nederlandse terugvalnaam postzegel',
    ]);

    foreach (['en', 'de', 'fr', 'es'] as $locale) {
        app()->setLocale($locale);

        expect(
            $this->service->formatValue(
                'stamp_id',
                $stamp->id
            )
        )->toBe(
            'Nederlandse terugvalnaam postzegel ('
                .$stamp->id.')'
        );
    }
});

test('een historische postzegel zonder vertalingen gebruikt de basisnaam', function () {
    $stamp = Stamp::factory()->create([
        'name' => 'Onvertaalde postzegel',
    ]);

    $stamp->translations()->delete();

    expect(
        $this->service->formatValue(
            'stamp_id',
            $stamp->id
        )
    )->toBe(
        'Onvertaalde postzegel ('.$stamp->id.')'
    );
});

test('een verwijderde historische postzegel behoudt het oorspronkelijke id', function () {
    $stamp = Stamp::factory()->create();

    $stampId = $stamp->id;

    $stamp->delete();

    expect(
        $this->service->formatValue(
            'stamp_id',
            $stampId
        )
    )->toBe((string) $stampId);
});

test('de referentiecache onderscheidt verschillende actieve talen', function () {
    $condition = Condition::create([
        'slug' => 'historische-cache-test',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $condition->translations()->createMany([
        [
            'locale' => 'nl',
            'name' => 'Nederlandse conditie',
        ],
        [
            'locale' => 'en',
            'name' => 'English condition',
        ],
    ]);

    app()->setLocale('nl');

    expect(
        $this->service->formatValue(
            'condition_id',
            $condition->id
        )
    )->toBe(
        'Nederlandse conditie ('.$condition->id.')'
    );

    app()->setLocale('en');

    expect(
        $this->service->formatValue(
            'condition_id',
            $condition->id
        )
    )->toBe(
        'English condition ('.$condition->id.')'
    );

    app()->setLocale('nl');

    expect(
        $this->service->formatValue(
            'condition_id',
            $condition->id
        )
    )->toBe(
        'Nederlandse conditie ('.$condition->id.')'
    );
});

test('de referentiecache onderscheidt verschillende terugvaltalen', function () {
    $condition = Condition::create([
        'slug' => 'historische-fallback-cache-test',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $condition->translations()->createMany([
        [
            'locale' => 'nl',
            'name' => 'Nederlandse terugvalconditie',
        ],
        [
            'locale' => 'en',
            'name' => 'English fallback condition',
        ],
    ]);

    app()->setLocale('es');

    config(['app.fallback_locale' => 'nl']);

    expect(
        $this->service->formatValue(
            'condition_id',
            $condition->id
        )
    )->toBe(
        'Nederlandse terugvalconditie ('
            .$condition->id.')'
    );

    config(['app.fallback_locale' => 'en']);

    expect(
        $this->service->formatValue(
            'condition_id',
            $condition->id
        )
    )->toBe(
        'English fallback condition ('
            .$condition->id.')'
    );
});

test('het formatteren van historische referenties wijzigt de referentiegegevens niet', function () {
    $condition = Condition::create([
        'slug' => 'historische-integriteitstest',
        'sort_order' => 5,
        'is_active' => true,
    ]);

    $translation = $condition->translations()->create([
        'locale' => 'nl',
        'name' => 'Historische conditie',
    ]);

    $originalCondition = $condition->fresh()->getAttributes();
    $originalTranslation = $translation->fresh()->getAttributes();

    $this->service->formatValue(
        'condition_id',
        $condition->id
    );

    expect($condition->fresh()->getAttributes())
        ->toBe($originalCondition)
        ->and($translation->fresh()->getAttributes())
        ->toBe($originalTranslation);
});
