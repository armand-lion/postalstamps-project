<?php

use App\Models\Catalog;
use App\Models\CatalogEdition;
use App\Models\Country;
use App\Models\Stamp;
use App\Models\User;
use Illuminate\Support\Facades\Lang;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Datasets
|--------------------------------------------------------------------------
*/

dataset('user validation expected messages', [
    'Nederlands' => [
        'nl',
        'Het catalogusnummer is verplicht wanneer je een cataloguseditie selecteert.',
        'Selecteer een cataloguseditie wanneer je een catalogusnummer invult.',
        'De herstelcodes konden niet worden geladen.',
        'De instellingsgegevens konden niet worden opgehaald.',
    ],

    'Engels' => [
        'en',
        'The catalogue number is required when you select a catalogue edition.',
        'Select a catalogue edition when entering a catalogue number.',
        'Failed to load recovery codes',
        'Failed to fetch setup data.',
    ],

    'Duits' => [
        'de',
        'Die Katalognummer ist erforderlich, wenn Sie eine Katalogausgabe auswählen.',
        'Wählen Sie eine Katalogausgabe aus, wenn Sie eine Katalognummer eingeben.',
        'Die Wiederherstellungscodes konnten nicht geladen werden.',
        'Die Einrichtungsdaten konnten nicht abgerufen werden.',
    ],

    'Frans' => [
        'fr',
        'Le numéro de catalogue est obligatoire lorsque vous sélectionnez une édition de catalogue.',
        'Sélectionnez une édition de catalogue lorsque vous saisissez un numéro de catalogue.',
        'Les codes de récupération n’ont pas pu être chargés.',
        'Les données de configuration n’ont pas pu être récupérées.',
    ],

    'Spaans' => [
        'es',
        'El número de catálogo es obligatorio cuando seleccionas una edición del catálogo.',
        'Selecciona una edición del catálogo cuando introduzcas un número de catálogo.',
        'No se pudieron cargar los códigos de recuperación.',
        'No se pudieron obtener los datos de configuración.',
    ],
]);

/*
|--------------------------------------------------------------------------
| Beschikbaarheid zonder fallback
|--------------------------------------------------------------------------
*/

test('de gebruikersgerichte validatiemeldingen zijn rechtstreeks beschikbaar in iedere taal', function (
    string $locale,
    string $catalogNumberRequired,
    string $catalogEditionRequired,
    string $recoveryCodesError,
    string $setupDataError
) {
    $expectedTranslations = [
        'Het catalogusnummer is verplicht wanneer je een cataloguseditie selecteert.' => $catalogNumberRequired,
        'Selecteer een cataloguseditie wanneer je een catalogusnummer invult.' => $catalogEditionRequired,
        'Failed to load recovery codes' => $recoveryCodesError,
        'Failed to fetch setup data.' => $setupDataError,
    ];

    foreach ($expectedTranslations as $key => $expected) {
        expect(Lang::hasForLocale($key, $locale))
            ->toBeTrue();

        expect(Lang::get($key, [], $locale, false))
            ->toBe($expected);
    }
})->with('user validation expected messages');

/*
|--------------------------------------------------------------------------
| Postzegel aanmaken
|--------------------------------------------------------------------------
*/

test('een ontbrekend catalogusnummer bij het aanmaken gebruikt de gekozen taal', function (
    string $locale,
    string $catalogNumberRequired,
    string $catalogEditionRequired,
    string $recoveryCodesError,
    string $setupDataError
) {
    $user = User::factory()->create([
        'is_admin' => true,
    ]);

    $country = Country::factory()->create();

    $catalog = Catalog::create([
        'name' => 'Testcatalogus validatie',
    ]);

    $edition = CatalogEdition::create([
        'catalog_id' => $catalog->id,
        'edition_name' => 'Testeditie 2026',
        'edition_year' => 2026,
    ]);

    $originalCount = Stamp::count();

    $response = $this
        ->actingAs($user)
        ->withSession(['locale' => $locale])
        ->post(route('backend.stamps.store'), [
            'country_id' => $country->id,
            'issue_year' => 2026,
            'catalog_id' => $catalog->id,
            'catalog_edition_id' => $edition->id,
            'catalog_number' => null,
            'translations' => [
                $locale => [
                    'name' => 'Testzegel validatie',
                ],
            ],
        ]);

    $response->assertSessionHasErrors([
        'catalog_number' => $catalogNumberRequired,
    ]);

    expect(Stamp::count())->toBe($originalCount);
})->with('user validation expected messages');

test('een ontbrekende cataloguseditie bij het aanmaken gebruikt de gekozen taal', function (
    string $locale,
    string $catalogNumberRequired,
    string $catalogEditionRequired,
    string $recoveryCodesError,
    string $setupDataError
) {
    $user = User::factory()->create([
        'is_admin' => true,
    ]);

    $country = Country::factory()->create();

    $catalog = Catalog::create([
        'name' => 'Testcatalogus validatie',
    ]);

    $originalCount = Stamp::count();

    $response = $this
        ->actingAs($user)
        ->withSession(['locale' => $locale])
        ->post(route('backend.stamps.store'), [
            'country_id' => $country->id,
            'issue_year' => 2026,
            'catalog_id' => $catalog->id,
            'catalog_edition_id' => null,
            'catalog_number' => 'TEST-001',
            'translations' => [
                $locale => [
                    'name' => 'Testzegel validatie',
                ],
            ],
        ]);

    $response->assertSessionHasErrors([
        'catalog_edition_id' => $catalogEditionRequired,
    ]);

    expect(Stamp::count())->toBe($originalCount);
})->with('user validation expected messages');

/*
|--------------------------------------------------------------------------
| Postzegel wijzigen
|--------------------------------------------------------------------------
*/

test('een ontbrekend catalogusnummer bij het wijzigen gebruikt de gekozen taal', function (
    string $locale,
    string $catalogNumberRequired,
    string $catalogEditionRequired,
    string $recoveryCodesError,
    string $setupDataError
) {
    $user = User::factory()->create([
        'is_admin' => true,
    ]);

    $stamp = Stamp::factory()->create();

    $catalog = Catalog::create([
        'name' => 'Testcatalogus validatie',
    ]);

    $edition = CatalogEdition::create([
        'catalog_id' => $catalog->id,
        'edition_name' => 'Testeditie 2026',
        'edition_year' => 2026,
    ]);

    $originalAttributes = $stamp->refresh()->getRawOriginal();

    $response = $this
        ->actingAs($user)
        ->withSession(['locale' => $locale])
        ->put(route('backend.stamps.update', $stamp), [
            'country_id' => $stamp->country_id,
            'issue_year' => $stamp->issue_year,
            'catalog_id' => $catalog->id,
            'catalog_edition_id' => $edition->id,
            'catalog_number' => null,
            'translations' => [
                $locale => [
                    'name' => 'Gewijzigde testzegel',
                ],
            ],
        ]);

    $response->assertSessionHasErrors([
        'catalog_number' => $catalogNumberRequired,
    ]);

    expect($stamp->refresh()->getRawOriginal())
        ->toBe($originalAttributes);

    expect($stamp->catalogEntries()->count())
        ->toBe(0);
})->with('user validation expected messages');

test('een ontbrekende cataloguseditie bij het wijzigen gebruikt de gekozen taal', function (
    string $locale,
    string $catalogNumberRequired,
    string $catalogEditionRequired,
    string $recoveryCodesError,
    string $setupDataError
) {
    $user = User::factory()->create([
        'is_admin' => true,
    ]);

    $stamp = Stamp::factory()->create();

    $catalog = Catalog::create([
        'name' => 'Testcatalogus validatie',
    ]);

    $originalAttributes = $stamp->refresh()->getRawOriginal();

    $response = $this
        ->actingAs($user)
        ->withSession(['locale' => $locale])
        ->put(route('backend.stamps.update', $stamp), [
            'country_id' => $stamp->country_id,
            'issue_year' => $stamp->issue_year,
            'catalog_id' => $catalog->id,
            'catalog_edition_id' => null,
            'catalog_number' => 'TEST-001',
            'translations' => [
                $locale => [
                    'name' => 'Gewijzigde testzegel',
                ],
            ],
        ]);

    $response->assertSessionHasErrors([
        'catalog_edition_id' => $catalogEditionRequired,
    ]);

    expect($stamp->refresh()->getRawOriginal())
        ->toBe($originalAttributes);

    expect($stamp->catalogEntries()->count())
        ->toBe(0);
})->with('user validation expected messages');

/*
|--------------------------------------------------------------------------
| Livewire herstelcodes
|--------------------------------------------------------------------------
*/

test('een fout bij het laden van herstelcodes gebruikt de gekozen taal', function (
    string $locale,
    string $catalogNumberRequired,
    string $catalogEditionRequired,
    string $recoveryCodesError,
    string $setupDataError
) {
    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->create();

    $user->forceFill([
        'two_factor_secret' => encrypt('test-secret'),
        'two_factor_recovery_codes' => 'invalid-encrypted-recovery-codes',
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->actingAs($user)
        ->withSession([
            'locale' => $locale,
            'auth.password_confirmed_at' => time(),
        ]);

    app()->setLocale($locale);

    Livewire::test('pages::settings.two-factor.recovery-codes')
        ->assertHasErrors(['recoveryCodes'])
        ->assertSee($recoveryCodesError)
        ->assertSet('recoveryCodes', []);

    expect($user->refresh()->two_factor_recovery_codes)
        ->toBe('invalid-encrypted-recovery-codes');
})->with('user validation expected messages');

/*
|--------------------------------------------------------------------------
| Livewire tweefactorauthenticatie
|--------------------------------------------------------------------------
*/

test('een fout bij het ophalen van tweefactorinstellingen gebruikt de gekozen taal', function (
    string $locale,
    string $catalogNumberRequired,
    string $catalogEditionRequired,
    string $recoveryCodesError,
    string $setupDataError
) {
    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->create();

    $user->forceFill([
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
    ])->save();

    $this->mock(
        EnableTwoFactorAuthentication::class,
        function ($mock) {
            $mock->shouldReceive('__invoke')
                ->once();
        }
    );

    $this->actingAs($user)
        ->withSession([
            'locale' => $locale,
            'auth.password_confirmed_at' => time(),
        ]);

    app()->setLocale($locale);

    Livewire::test(
        'pages::settings.two-factor-setup-modal',
        ['requiresConfirmation' => true]
    )
        ->call('startTwoFactorSetup')
        ->assertHasErrors(['setupData'])
        ->assertSee($setupDataError)
        ->assertSet('qrCodeSvg', '')
        ->assertSet('manualSetupKey', '')
        ->assertSet('setupComplete', false);

    expect($user->refresh()->two_factor_secret)
        ->toBeNull();

    expect($user->two_factor_recovery_codes)
        ->toBeNull();
})->with('user validation expected messages');
