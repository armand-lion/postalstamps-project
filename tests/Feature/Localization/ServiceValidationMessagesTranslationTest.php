<?php

use App\Models\Catalog;
use App\Models\CatalogChangeBatch;
use App\Models\CatalogChangeLog;
use App\Models\CatalogEdition;
use App\Models\Country;
use App\Models\Stamp;
use App\Models\StampCatalogEntry;
use App\Models\StampCatalogValue;
use App\Models\StampImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

dataset('service validation expected messages', [
    'Nederlands' => [
        'nl',
        [
            'same_edition' => 'Het veld huidige cataloguseditie en vorige cataloguseditie moeten verschillend zijn.',
            'other_catalog' => 'De geselecteerde waarde voor huidige cataloguseditie is ongeldig.',
            'source_edition' => 'De geselecteerde waarde voor broneditie is ongeldig.',
            'invalid_timezone' => 'Selecteer een geldige tijdzone.',
            'empty_timezone' => 'Selecteer een tijdzone.',
            'image_storage' => 'De afbeelding kon niet worden opgeslagen. Probeer het opnieuw.',
        ],
    ],

    'Engels' => [
        'en',
        [
            'same_edition' => 'The current catalog edition field and previous catalog edition must be different.',
            'other_catalog' => 'The selected current catalog edition is invalid.',
            'source_edition' => 'The selected source edition is invalid.',
            'invalid_timezone' => 'Select a valid time zone.',
            'empty_timezone' => 'Select a time zone.',
            'image_storage' => 'The image could not be saved. Please try again.',
        ],
    ],

    'Duits' => [
        'de',
        [
            'same_edition' => 'Die Felder aktuelle Katalogausgabe und vorherige Katalogausgabe müssen unterschiedlich sein.',
            'other_catalog' => 'Der ausgewählte Wert für aktuelle Katalogausgabe ist ungültig.',
            'source_edition' => 'Der ausgewählte Wert für Quelledition ist ungültig.',
            'invalid_timezone' => 'Wähle eine gültige Zeitzone aus.',
            'empty_timezone' => 'Wähle eine Zeitzone aus.',
            'image_storage' => 'Das Bild konnte nicht gespeichert werden. Bitte versuchen Sie es erneut.',
        ],
    ],

    'Frans' => [
        'fr',
        [
            'same_edition' => 'Les champs édition actuelle du catalogue et édition précédente du catalogue doivent être différents.',
            'other_catalog' => 'La valeur sélectionnée pour édition actuelle du catalogue est invalide.',
            'source_edition' => 'La valeur sélectionnée pour édition source est invalide.',
            'invalid_timezone' => 'Sélectionnez un fuseau horaire valide.',
            'empty_timezone' => 'Sélectionnez un fuseau horaire.',
            'image_storage' => "L'image n'a pas pu être enregistrée. Veuillez réessayer.",
        ],
    ],

    'Spaans' => [
        'es',
        [
            'same_edition' => 'Los campos edición actual del catálogo y edición anterior del catálogo deben ser diferentes.',
            'other_catalog' => 'El valor seleccionado para edición actual del catálogo no es válido.',
            'source_edition' => 'El valor seleccionado para edición de origen no es válido.',
            'invalid_timezone' => 'Selecciona una zona horaria válida.',
            'empty_timezone' => 'Selecciona una zona horaria.',
            'image_storage' => 'No se ha podido guardar la imagen. Inténtalo de nuevo.',
        ],
    ],
]);

beforeEach(function () {
    $this->admin = User::factory()->create([
        'is_admin' => true,
        'timezone' => 'Europe/Amsterdam',
    ]);

    $this->actingAs($this->admin);
});

test('dezelfde catalogusedities vergelijken geeft een vertaalde validatiemelding', function (
    string $locale,
    array $messages
) {
    $catalog = Catalog::create([
        'name' => 'Testcatalogus vergelijking',
    ]);

    $edition = CatalogEdition::create([
        'catalog_id' => $catalog->id,
        'edition_name' => 'Editie 2026',
        'edition_year' => 2026,
    ]);

    $originalAttributes = $edition->refresh()->getRawOriginal();

    $editionCount = CatalogEdition::count();
    $entryCount = StampCatalogEntry::count();
    $valueCount = StampCatalogValue::count();
    $batchCount = CatalogChangeBatch::count();
    $logCount = CatalogChangeLog::count();

    $url = route('backend.catalogs.editions.compare', $catalog);

    $this->withSession(['locale' => $locale])
        ->from($url)
        ->get($url.'?'.http_build_query([
            'previous_edition_id' => $edition->id,
            'current_edition_id' => $edition->id,
        ]))
        ->assertRedirect($url)
        ->assertSessionHasErrors([
            'current_edition_id' => $messages['same_edition'],
        ])
        ->assertSessionMissing('success');

    expect($edition->refresh()->getRawOriginal())
        ->toBe($originalAttributes)
        ->and(CatalogEdition::count())->toBe($editionCount)
        ->and(StampCatalogEntry::count())->toBe($entryCount)
        ->and(StampCatalogValue::count())->toBe($valueCount)
        ->and(CatalogChangeBatch::count())->toBe($batchCount)
        ->and(CatalogChangeLog::count())->toBe($logCount);
})->with('service validation expected messages');

test('catalogusedities uit verschillende catalogi vergelijken geeft een vertaalde validatiemelding', function (
    string $locale,
    array $messages
) {
    $catalog = Catalog::create([
        'name' => 'Eerste testcatalogus',
    ]);

    $otherCatalog = Catalog::create([
        'name' => 'Tweede testcatalogus',
    ]);

    $previousEdition = CatalogEdition::create([
        'catalog_id' => $catalog->id,
        'edition_name' => 'Editie 2026',
        'edition_year' => 2026,
    ]);

    $currentEdition = CatalogEdition::create([
        'catalog_id' => $otherCatalog->id,
        'edition_name' => 'Editie 2027',
        'edition_year' => 2027,
    ]);

    $originalPrevious = $previousEdition->refresh()->getRawOriginal();
    $originalCurrent = $currentEdition->refresh()->getRawOriginal();

    $editionCount = CatalogEdition::count();
    $entryCount = StampCatalogEntry::count();
    $valueCount = StampCatalogValue::count();
    $batchCount = CatalogChangeBatch::count();
    $logCount = CatalogChangeLog::count();

    $url = route('backend.catalogs.editions.compare', $catalog);

    $this->withSession(['locale' => $locale])
        ->from($url)
        ->get($url.'?'.http_build_query([
            'previous_edition_id' => $previousEdition->id,
            'current_edition_id' => $currentEdition->id,
        ]))
        ->assertRedirect($url)
        ->assertSessionHasErrors([
            'current_edition_id' => $messages['other_catalog'],
        ])
        ->assertSessionMissing('success');

    expect($previousEdition->refresh()->getRawOriginal())
        ->toBe($originalPrevious)
        ->and($currentEdition->refresh()->getRawOriginal())
        ->toBe($originalCurrent)
        ->and(CatalogEdition::count())->toBe($editionCount)
        ->and(StampCatalogEntry::count())->toBe($entryCount)
        ->and(StampCatalogValue::count())->toBe($valueCount)
        ->and(CatalogChangeBatch::count())->toBe($batchCount)
        ->and(CatalogChangeLog::count())->toBe($logCount);
})->with('service validation expected messages');

test('een ongeldige broneditie bij duplicatie geeft een vertaalde validatiemelding', function (
    string $locale,
    array $messages
) {
    $catalog = Catalog::create([
        'name' => 'Doelcatalogus',
    ]);

    $otherCatalog = Catalog::create([
        'name' => 'Niet-toegestane broncatalogus',
    ]);

    $sourceEdition = CatalogEdition::create([
        'catalog_id' => $otherCatalog->id,
        'edition_name' => 'Broneditie 2026',
        'edition_year' => 2026,
    ]);

    $originalSource = $sourceEdition->refresh()->getRawOriginal();

    $editionCount = CatalogEdition::count();
    $entryCount = StampCatalogEntry::count();
    $valueCount = StampCatalogValue::count();
    $batchCount = CatalogChangeBatch::count();
    $logCount = CatalogChangeLog::count();

    $this->withSession(['locale' => $locale]);

    app()->setLocale($locale);

    $component = Livewire::test(
        'backend.catalog-editions.create-catalog-edition',
        ['catalog' => $catalog]
    )
        ->set('edition_name', 'Nieuwe editie 2027')
        ->set('edition_year', 2027)
        ->set('publication_date', '2027-11-15')
        ->set('currency', 'EUR')
        ->set('notes', 'Test ongeldige broneditie')
        ->set('source_edition_id', $sourceEdition->id)
        ->set('copy_catalog_values', true);

    $sessionKey = 'catalog_edition_duplication_pending.'
        .$component->instance()->getId();

    $component
        ->call('save')
        ->assertHasErrors([
            'source_edition_id' => 'exists',
        ])
        ->assertSee($messages['source_edition']);

    expect(session()->has($sessionKey))->toBeFalse()
        ->and(session()->has('success'))->toBeFalse()
        ->and($sourceEdition->refresh()->getRawOriginal())
        ->toBe($originalSource)
        ->and(CatalogEdition::count())->toBe($editionCount)
        ->and(StampCatalogEntry::count())->toBe($entryCount)
        ->and(StampCatalogValue::count())->toBe($valueCount)
        ->and(CatalogChangeBatch::count())->toBe($batchCount)
        ->and(CatalogChangeLog::count())->toBe($logCount);
})->with('service validation expected messages');

test('een ongeldige persoonlijke tijdzone geeft een vertaalde validatiemelding', function (
    string $locale,
    array $messages
) {
    $originalAttributes = $this->admin->refresh()->getRawOriginal();
    $originalApplicationTimezone = config('app.timezone');

    $this->withSession(['locale' => $locale]);

    app()->setLocale($locale);

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'Invalid/Timezone')
        ->call('updateTimezone')
        ->assertHasErrors(['timezone'])
        ->assertSee($messages['invalid_timezone'])
        ->assertNotDispatched('timezone-saved');

    expect($this->admin->refresh()->getRawOriginal())
        ->toBe($originalAttributes)
        ->and($this->admin->timezone)->toBe('Europe/Amsterdam')
        ->and(config('app.timezone'))->toBe($originalApplicationTimezone);
})->with('service validation expected messages');

test('een lege persoonlijke tijdzone geeft een vertaalde validatiemelding', function (
    string $locale,
    array $messages
) {
    $originalAttributes = $this->admin->refresh()->getRawOriginal();
    $originalApplicationTimezone = config('app.timezone');

    $this->withSession(['locale' => $locale]);

    app()->setLocale($locale);

    Livewire::test('pages::settings.profile')
        ->set('timezone', '')
        ->call('updateTimezone')
        ->assertHasErrors(['timezone'])
        ->assertSee($messages['empty_timezone'])
        ->assertNotDispatched('timezone-saved');

    expect($this->admin->refresh()->getRawOriginal())
        ->toBe($originalAttributes)
        ->and($this->admin->timezone)->toBe('Europe/Amsterdam')
        ->and(config('app.timezone'))->toBe($originalApplicationTimezone);
})->with('service validation expected messages');

test('mislukte afbeeldingsopslag geeft een vertaalde validatiemelding en beschermt bestaande gegevens', function (
    string $locale,
    array $messages
) {
    $disk = Storage::fake('public');

    $country = Country::factory()->create();

    $stamp = Stamp::factory()->create([
        'country_id' => $country->id,
        'issue_year' => 2026,
    ]);

    $originalStamp = $stamp->refresh()->getRawOriginal();

    $originalPath = UploadedFile::fake()
        ->image('originele-postzegel.jpg')
        ->store('stamps', 'public');

    $stampImage = $stamp->images()->create([
        'path' => $originalPath,
        'image_type' => 'front',
        'alt_text' => 'Oorspronkelijke afbeelding',
        'is_primary' => false,
    ]);

    $originalImage = $stampImage->refresh()->getRawOriginal();
    $originalContents = $disk->get($originalPath);
    $originalFiles = $disk->allFiles();
    $imageCount = StampImage::count();

    $failingDisk = Mockery::mock($disk)->makePartial();

    $failingDisk
        ->shouldReceive('putFileAs')
        ->twice()
        ->andReturn(false);

    Storage::set('public', $failingDisk);

    $url = route('backend.stamps.edit', $stamp);

    // Een nieuwe afbeelding toevoegen terwijl de opslag mislukt.
    $this->withSession(['locale' => $locale])
        ->from($url)
        ->post(
            route('backend.stamps.images.store', $stamp),
            [
                'image' => UploadedFile::fake()->image('nieuwe-postzegel.jpg'),
                'image_type' => 'detail',
                'alt_text' => 'Nieuwe afbeelding',
            ]
        )
        ->assertRedirect($url)
        ->assertSessionHasErrors([
            'image' => $messages['image_storage'],
        ])
        ->assertSessionMissing('success');

    expect(StampImage::count())->toBe($imageCount)
        ->and($stampImage->refresh()->getRawOriginal())
        ->toBe($originalImage)
        ->and($disk->allFiles())->toBe($originalFiles);

    // Een bestaande afbeelding vervangen terwijl de opslag mislukt.
    $this->withSession(['locale' => $locale])
        ->from($url)
        ->patch(
            route('backend.stamps.images.update', [$stamp, $stampImage]),
            [
                'image' => UploadedFile::fake()->image('vervangende-postzegel.jpg'),
                'image_type' => 'back',
                'alt_text' => 'Gewijzigde afbeelding',
            ]
        )
        ->assertRedirect($url)
        ->assertSessionHasErrors([
            'image' => $messages['image_storage'],
        ])
        ->assertSessionMissing('success');

    expect($stamp->refresh()->getRawOriginal())
        ->toBe($originalStamp)
        ->and($stampImage->refresh()->getRawOriginal())
        ->toBe($originalImage)
        ->and(StampImage::count())->toBe($imageCount)
        ->and($disk->allFiles())->toBe($originalFiles)
        ->and($disk->get($originalPath))->toBe($originalContents);

    $disk->assertExists($originalPath);
})->with('service validation expected messages');
