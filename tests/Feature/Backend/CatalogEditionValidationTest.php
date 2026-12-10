<?php

use App\Models\Catalog;
use App\Models\CatalogEdition;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

beforeEach(function () {
    app()->setLocale('nl');

    $this->admin = User::factory()->create([
        'is_admin' => true,
    ]);

    $this->actingAs($this->admin);

    $this->catalog = Catalog::create([
        'name' => 'Testcatalogus validatie',
        'abbreviation' => 'TCV',
    ]);

    $this->edition = CatalogEdition::create([
        'catalog_id' => $this->catalog->id,
        'edition_name' => 'Editie 2026',
        'edition_year' => 2026,
        'publication_date' => '2026-12-10',
        'currency' => 'EUR',
        'notes' => 'Oorspronkelijke opmerkingen.',
    ]);

    $this->createComponent = fn () => Livewire::test(
        'backend.catalog-editions.create-catalog-edition',
        ['catalog' => $this->catalog]
    );

    $this->editComponent = fn () => Livewire::test(
        'backend.catalog-editions.edit-catalog-edition',
        [
            'catalog' => $this->catalog,
            'edition' => $this->edition->fresh(),
        ]
    );

    $this->parseHtml = function (string $html): DOMXPath {
        $previous = libxml_use_internal_errors(true);

        try {
            $document = new DOMDocument;

            $document->loadHTML(
                '<?xml encoding="UTF-8">'.$html,
                LIBXML_NONET
            );

            return new DOMXPath($document);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    };

    $this->summaryQuery =
        '//div[@role="alert" and contains(@class, "bg-red-50")]';

    $this->formQuery = '//form[@*[name()="wire:submit" and .="save"]]';

    $this->assertSummaryStructure = function (
        string $html,
        array $messages
    ): void {
        $xpath = ($this->parseHtml)($html);

        $summaries = $xpath->query($this->summaryQuery);
        $forms = $xpath->query($this->formQuery);

        expect($summaries->length)->toBe(1)
            ->and($forms->length)->toBe(1);

        $summary = $summaries->item(0);
        $form = $forms->item(0);

        // Het formulier bevindt zich in een afzonderlijk paneel.
        $panel = $form->parentNode;

        expect($panel->nodeName)->toBe('div')
            ->and($panel->getAttribute('class'))
            ->toContain('bg-brown-6');

        // Het validatiepaneel en formulierpaneel zijn siblings.
        expect(
            $summary->parentNode->isSameNode($panel->parentNode)
        )->toBeTrue();

        // Het gezamenlijke hoofdelement verzorgt de tussenruimte.
        expect($summary->parentNode->getAttribute('class'))
            ->toContain('flex')
            ->toContain('flex-col')
            ->toContain('gap-6');

        // Het formulierpaneel volgt direct op het validatiepaneel.
        $nextElement = $xpath->query(
            'following-sibling::*[1]',
            $summary
        )->item(0);

        expect($nextElement)->not->toBeNull();

        expect($nextElement->isSameNode($panel))->toBeTrue();

        // Het algemene overzicht mag niet in het formulier staan.
        expect(
            $xpath->query('ancestor::form', $summary)->length
        )->toBe(0);

        // Iedere verwachte foutmelding staat in het overzicht.
        $items = $xpath->query('.//li', $summary);

        expect($items->length)->toBe(count($messages));

        $actualMessages = [];

        foreach ($items as $item) {
            $actualMessages[] = trim($item->textContent);
        }

        foreach ($messages as $message) {
            expect($actualMessages)->toContain($message);
        }

        // De individuele foutmeldingen blijven in het formulier.
        $formText = $form->textContent;

        foreach ($messages as $message) {
            expect($formText)->toContain($message);
        }
    };

    $this->assertNoSummary = function (string $html): void {
        $xpath = ($this->parseHtml)($html);

        expect(
            $xpath->query($this->summaryQuery)->length
        )->toBe(0);

        expect(
            $xpath->query($this->formQuery)->length
        )->toBe(1);
    };
});

afterEach(function () {
    app()->setLocale(config('app.locale'));
});

dataset('catalog edition validation translations', [
    'Nederlands' => [
        'nl',
        [
            'edition_name' => 'editienaam',
            'edition_year' => 'editiejaar',
            'publication_date' => 'publicatiedatum',
            'source_edition_id' => 'broneditie',
            'copy_catalog_values' => 'cataloguswaarden overnemen',
        ],
    ],
    'Engels' => [
        'en',
        [
            'edition_name' => 'edition name',
            'edition_year' => 'edition year',
            'publication_date' => 'publication date',
            'source_edition_id' => 'source edition',
            'copy_catalog_values' => 'copy catalog values',
        ],
    ],
    'Duits' => [
        'de',
        [
            'edition_name' => 'Ausgabename',
            'edition_year' => 'Ausgabejahr',
        ],
    ],
    'Frans' => [
        'fr',
        [
            'edition_name' => 'nom de l’édition',
            'edition_year' => 'année de l’édition',
        ],
    ],
    'Spaans' => [
        'es',
        [
            'edition_name' => 'nombre de la edición',
            'edition_year' => 'año de la edición',
        ],
    ],
]);

dataset('catalog edition validation locales', [
    'Nederlands' => ['nl'],
    'Engels' => ['en'],
    'Duits' => ['de'],
    'Frans' => ['fr'],
    'Spaans' => ['es'],
]);

dataset('catalog edition validation fields', [
    'Editienaam' => ['edition_name'],
    'Editiejaar' => ['edition_year'],
    'Publicatiedatum' => ['publication_date'],
    'Broneditie' => ['source_edition_id'],
    'Cataloguswaarden overnemen' => ['copy_catalog_values'],
]);

dataset('catalog edition validation components', [
    'Aanmaakformulier' => ['create'],
    'Bewerkformulier' => ['edit'],
]);

test('cataloguseditievelden hebben de verwachte vertaalde attribuutnamen', function (
    string $locale,
    array $attributes
) {
    foreach ($attributes as $field => $expected) {
        expect(
            __('validation.attributes.'.$field, [], $locale)
        )->toBe($expected);
    }
})->with('catalog edition validation translations');

test('ieder cataloguseditieattribuut heeft een eigen vertaling in iedere taal', function (
    string $locale,
    string $field
) {
    $translations = require lang_path($locale.'/validation.php');

    expect($translations['attributes'])->toHaveKey($field);

    $attribute = $translations['attributes'][$field];

    expect($attribute)->toBeString()
        ->not->toBeEmpty()
        ->not->toBe($field);

    expect(
        __('validation.attributes.'.$field, [], $locale)
    )->toBe($attribute);
})->with('catalog edition validation locales')
    ->with('catalog edition validation fields');

test('Laravel gebruikt de vertaalde attribuutnaam in een validatiemelding', function (
    string $locale,
    string $field
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [],
        [$field => ['required']]
    );

    $attribute = __('validation.attributes.'.$field);

    $expected = __('validation.required', [
        'attribute' => $attribute,
    ]);

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first($field))
        ->toBe($expected);
})->with('catalog edition validation locales')
    ->with('catalog edition validation fields');

test('een nieuw geopend cataloguseditieformulier toont geen algemeen validatieoverzicht', function (
    string $type
) {
    $component = $type === 'create'
        ? ($this->createComponent)()
        : ($this->editComponent)();

    ($this->assertNoSummary)($component->html());

    $component->assertHasNoErrors();
})->with('catalog edition validation components');

test('verplichte velden worden gevalideerd met een afzonderlijk validatiepaneel', function (
    string $type
) {
    $original = $this->edition->fresh()->getAttributes();

    $component = $type === 'create'
        ? ($this->createComponent)()
        : ($this->editComponent)();

    $component
        ->set('edition_name', '')
        ->set('edition_year', null)
        ->set('publication_date', '2026-12-15')
        ->call('save')
        ->assertHasErrors([
            'edition_name' => 'required',
            'edition_year' => 'required',
        ])
        ->assertSet('publication_date', '2026-12-15')
        ->assertSee('Het veld editienaam is verplicht.')
        ->assertSee('Het veld editiejaar is verplicht.');

    ($this->assertSummaryStructure)(
        $component->html(),
        [
            'Het veld editienaam is verplicht.',
            'Het veld editiejaar is verplicht.',
        ]
    );

    expect(CatalogEdition::count())->toBe(1);

    expect($this->edition->fresh()->getAttributes())
        ->toEqual($original);
})->with('catalog edition validation components');

test('een ontbrekende editienaam wordt afzonderlijk weergegeven', function (
    string $type
) {
    $component = $type === 'create'
        ? ($this->createComponent)()
        : ($this->editComponent)();

    $component
        ->set('edition_name', '')
        ->set('edition_year', 2027)
        ->call('save')
        ->assertHasErrors(['edition_name' => 'required'])
        ->assertHasNoErrors(['edition_year']);

    ($this->assertSummaryStructure)(
        $component->html(),
        ['Het veld editienaam is verplicht.']
    );

    expect(CatalogEdition::count())->toBe(1);
})->with('catalog edition validation components');

test('een ontbrekend editiejaar wordt afzonderlijk weergegeven', function (
    string $type
) {
    $component = $type === 'create'
        ? ($this->createComponent)()
        : ($this->editComponent)();

    $component
        ->set('edition_name', 'Geldige editienaam')
        ->set('edition_year', null)
        ->call('save')
        ->assertHasErrors(['edition_year' => 'required'])
        ->assertHasNoErrors(['edition_name']);

    ($this->assertSummaryStructure)(
        $component->html(),
        ['Het veld editiejaar is verplicht.']
    );

    expect(CatalogEdition::count())->toBe(1);
})->with('catalog edition validation components');

test('een editienaam met uitsluitend witruimte wordt afgewezen', function (
    string $type
) {
    $component = $type === 'create'
        ? ($this->createComponent)()
        : ($this->editComponent)();

    $component
        ->set('edition_name', '   ')
        ->set('edition_year', 2027)
        ->call('save')
        ->assertHasErrors(['edition_name' => 'required'])
        ->assertSet('edition_name', '');

    ($this->assertSummaryStructure)(
        $component->html(),
        ['Het veld editienaam is verplicht.']
    );

    expect(CatalogEdition::count())->toBe(1);
})->with('catalog edition validation components');

test('een ongeldige publicatiedatum gebruikt de vertaalde veldnaam', function (
    string $type
) {
    $original = $this->edition->fresh()->getAttributes();

    $component = $type === 'create'
        ? ($this->createComponent)()
        : ($this->editComponent)();

    $component
        ->set('edition_name', 'Editie 2027')
        ->set('edition_year', 2027)
        ->set('publication_date', 'ongeldige-datum')
        ->call('save')
        ->assertHasErrors(['publication_date' => 'date']);

    $message = __('validation.date', [
        'attribute' => 'publicatiedatum',
    ]);

    ($this->assertSummaryStructure)(
        $component->html(),
        [$message]
    );

    expect(CatalogEdition::count())->toBe(1);

    expect($this->edition->fresh()->getAttributes())
        ->toEqual($original);
})->with('catalog edition validation components');

test('een opnieuw geopend formulier bevat geen eerdere validatiefouten', function (
    string $type
) {
    $factory = $type === 'create'
        ? $this->createComponent
        : $this->editComponent;

    $factory()
        ->set('edition_name', '')
        ->set('edition_year', null)
        ->call('save')
        ->assertHasErrors([
            'edition_name',
            'edition_year',
        ]);

    $newComponent = $factory();

    $newComponent->assertHasNoErrors();

    ($this->assertNoSummary)($newComponent->html());

    if ($type === 'edit') {
        $newComponent
            ->assertSet('edition_name', 'Editie 2026')
            ->assertSet('edition_year', 2026)
            ->assertSet('publication_date', '2026-12-10');
    } else {
        $newComponent
            ->assertSet('edition_name', '')
            ->assertSet('edition_year', null)
            ->assertSet('publication_date', null);
    }

    expect(CatalogEdition::count())->toBe(1);
})->with('catalog edition validation components');

test('een nieuwe cataloguseditie kan na validatiefouten alsnog worden opgeslagen', function () {
    $original = $this->edition->fresh()->getAttributes();

    $component = ($this->createComponent)();

    $component
        ->set('publication_date', '2027-01-15')
        ->call('save')
        ->assertHasErrors([
            'edition_name' => 'required',
            'edition_year' => 'required',
        ])
        ->assertSet('publication_date', '2027-01-15');

    expect(CatalogEdition::count())->toBe(1);

    $component
        ->set('edition_name', 'Editie 2027')
        ->set('edition_year', 2027)
        ->set('currency', 'EUR')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(
            route('backend.catalogs.editions.index', $this->catalog)
        );

    expect(CatalogEdition::count())->toBe(2);

    $created = $this->catalog->editions()
        ->where('edition_name', 'Editie 2027')
        ->sole();

    expect($created->publication_date->format('Y-m-d'))
        ->toBe('2027-01-15');

    expect($this->edition->fresh()->getAttributes())
        ->toEqual($original);
});

test('een bestaande cataloguseditie kan na validatiefouten alsnog worden bijgewerkt', function () {
    $original = $this->edition->fresh()->getAttributes();

    $component = ($this->editComponent)();

    $component
        ->set('edition_name', '')
        ->set('edition_year', null)
        ->call('save')
        ->assertHasErrors([
            'edition_name' => 'required',
            'edition_year' => 'required',
        ])
        ->assertSet('publication_date', '2026-12-10');

    expect($this->edition->fresh()->getAttributes())
        ->toEqual($original);

    $component
        ->set('edition_name', 'Editie 2026 bijgewerkt')
        ->set('edition_year', 2026)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(
            route('backend.catalogs.editions.show', [
                $this->catalog,
                $this->edition,
            ])
        );

    $updated = $this->edition->fresh();

    expect(CatalogEdition::count())->toBe(1)
        ->and($updated->edition_name)
        ->toBe('Editie 2026 bijgewerkt')
        ->and($updated->publication_date->format('Y-m-d'))
        ->toBe('2026-12-10')
        ->and($updated->currency)->toBe('EUR')
        ->and($updated->notes)
        ->toBe('Oorspronkelijke opmerkingen.');
});
