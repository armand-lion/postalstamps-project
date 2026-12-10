<?php

use App\Models\Catalog;
use App\Models\CatalogEdition;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Algemene testvoorbereiding
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($this->user);

    $this->withSession([
        'auth.password_confirmed_at' => time(),
    ]);
});

/*
|--------------------------------------------------------------------------
| Herbruikbare catalogusgegevens
|--------------------------------------------------------------------------
*/

function createSettingsSuccessCatalogData(): array
{
    $catalog = Catalog::create([
        'name' => 'Testcatalogus succesmeldingen',
    ]);

    $edition = CatalogEdition::create([
        'catalog_id' => $catalog->id,
        'edition_name' => 'Testeditie 2026',
        'edition_year' => 2026,
        'currency' => 'EUR',
    ]);

    $secondEdition = CatalogEdition::create([
        'catalog_id' => $catalog->id,
        'edition_name' => 'Testeditie 2027',
        'edition_year' => 2027,
        'currency' => 'EUR',
    ]);

    $otherCatalog = Catalog::create([
        'name' => 'Andere testcatalogus succesmeldingen',
    ]);

    $otherEdition = CatalogEdition::create([
        'catalog_id' => $otherCatalog->id,
        'edition_name' => 'Andere testeditie 2026',
        'edition_year' => 2026,
        'currency' => 'EUR',
    ]);

    return [
        'catalog' => $catalog,
        'edition' => $edition,
        'secondEdition' => $secondEdition,
        'otherCatalog' => $otherCatalog,
        'otherEdition' => $otherEdition,
    ];
}

/*
|--------------------------------------------------------------------------
| Profielgegevens en persoonlijke tijdzone
|--------------------------------------------------------------------------
*/

test('bij het openen van de profielpagina worden geen succes events verstuurd', function () {
    Livewire::test('pages::settings.profile')
        ->assertNotDispatched('profile-saved')
        ->assertNotDispatched('timezone-saved');
});

test('geldige profielgegevens veroorzaken het juiste succes event', function () {
    Livewire::test('pages::settings.profile')
        ->set('name', 'Gewijzigde gebruiker')
        ->set('email', 'gewijzigd@example.com')
        ->call('updateProfileInformation')
        ->assertHasNoErrors()
        ->assertDispatched(
            'profile-saved',
            message: __('Profile updated.')
        )
        ->assertNotDispatched('timezone-saved');

    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'name' => 'Gewijzigde gebruiker',
        'email' => 'gewijzigd@example.com',
    ]);
});

test('ongeldige profielgegevens veroorzaken geen succes event', function () {
    $originalName = $this->user->name;
    $originalEmail = $this->user->email;

    Livewire::test('pages::settings.profile')
        ->set('name', '')
        ->set('email', 'ongeldig-emailadres')
        ->call('updateProfileInformation')
        ->assertHasErrors(['name', 'email'])
        ->assertNotDispatched('profile-saved')
        ->assertNotDispatched('timezone-saved');

    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'name' => $originalName,
        'email' => $originalEmail,
    ]);
});

test('een geldige persoonlijke tijdzone veroorzaakt het juiste succes event', function () {
    Livewire::test('pages::settings.profile')
        ->set('timezone', 'America/New_York')
        ->call('updateTimezone')
        ->assertHasNoErrors()
        ->assertDispatched(
            'timezone-saved',
            message: __('Persoonlijke tijdzone opgeslagen.')
        )
        ->assertNotDispatched('profile-saved');

    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'timezone' => 'America/New_York',
    ]);
});

test('een ongeldige persoonlijke tijdzone veroorzaakt geen succes event', function () {
    $originalTimezone = $this->user->timezone;

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'Invalid/Timezone')
        ->call('updateTimezone')
        ->assertHasErrors(['timezone'])
        ->assertNotDispatched('timezone-saved')
        ->assertNotDispatched('profile-saved');

    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'timezone' => $originalTimezone,
    ]);
});

test('profiel en tijdzone succes events functioneren onafhankelijk', function () {
    $component = Livewire::test('pages::settings.profile');

    $component
        ->set('name', 'Onafhankelijke profielwijziging')
        ->call('updateProfileInformation')
        ->assertHasNoErrors()
        ->assertDispatched(
            'profile-saved',
            message: __('Profile updated.')
        )
        ->assertNotDispatched('timezone-saved');

    $component
        ->set('timezone', 'Asia/Tokyo')
        ->call('updateTimezone')
        ->assertHasNoErrors()
        ->assertDispatched(
            'timezone-saved',
            message: __('Persoonlijke tijdzone opgeslagen.')
        )
        ->assertNotDispatched('profile-saved');

    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'name' => 'Onafhankelijke profielwijziging',
        'timezone' => 'Asia/Tokyo',
    ]);
});

test('herhaaldelijk opslaan van profielgegevens veroorzaakt telkens een succes event', function () {
    $component = Livewire::test('pages::settings.profile');

    foreach (['Eerste profielwijziging', 'Tweede profielwijziging'] as $name) {
        $component
            ->set('name', $name)
            ->call('updateProfileInformation')
            ->assertHasNoErrors()
            ->assertDispatched(
                'profile-saved',
                message: __('Profile updated.')
            )
            ->assertNotDispatched('timezone-saved');

        $this->assertDatabaseHas('users', [
            'id' => $this->user->id,
            'name' => $name,
        ]);
    }

    $component
        ->call('updateProfileInformation')
        ->assertHasNoErrors()
        ->assertDispatched(
            'profile-saved',
            message: __('Profile updated.')
        );
});

test('herhaaldelijk opslaan van de persoonlijke tijdzone veroorzaakt telkens een succes event', function () {
    $component = Livewire::test('pages::settings.profile');

    foreach (['America/New_York', 'Asia/Tokyo'] as $timezone) {
        $component
            ->set('timezone', $timezone)
            ->call('updateTimezone')
            ->assertHasNoErrors()
            ->assertDispatched(
                'timezone-saved',
                message: __('Persoonlijke tijdzone opgeslagen.')
            )
            ->assertNotDispatched('profile-saved');

        $this->assertDatabaseHas('users', [
            'id' => $this->user->id,
            'timezone' => $timezone,
        ]);
    }

    $component
        ->call('updateTimezone')
        ->assertHasNoErrors()
        ->assertDispatched(
            'timezone-saved',
            message: __('Persoonlijke tijdzone opgeslagen.')
        );
});

test('geldige profielgegevens veroorzaken na een validatiefout alsnog een succes event', function () {
    $component = Livewire::test('pages::settings.profile');

    $component
        ->set('name', '')
        ->call('updateProfileInformation')
        ->assertHasErrors(['name'])
        ->assertNotDispatched('profile-saved');

    $component
        ->set('name', 'Herstelde profielgegevens')
        ->call('updateProfileInformation')
        ->assertHasNoErrors()
        ->assertDispatched(
            'profile-saved',
            message: __('Profile updated.')
        );

    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'name' => 'Herstelde profielgegevens',
    ]);
});

test('een geldige persoonlijke tijdzone veroorzaakt na een validatiefout alsnog een succes event', function () {
    $component = Livewire::test('pages::settings.profile');

    $component
        ->set('timezone', 'Invalid/Timezone')
        ->call('updateTimezone')
        ->assertHasErrors(['timezone'])
        ->assertNotDispatched('timezone-saved');

    $component
        ->set('timezone', 'Europe/London')
        ->call('updateTimezone')
        ->assertHasNoErrors()
        ->assertDispatched(
            'timezone-saved',
            message: __('Persoonlijke tijdzone opgeslagen.')
        );

    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'timezone' => 'Europe/London',
    ]);
});

/*
|--------------------------------------------------------------------------
| Wachtwoord wijzigen
|--------------------------------------------------------------------------
*/

test('bij het openen van de beveiligingspagina wordt geen wachtwoord succes event verstuurd', function () {
    Livewire::test('pages::settings.security')
        ->assertNotDispatched('password-saved');
});

test('een geldige wachtwoordwijziging veroorzaakt het juiste succes event', function () {
    Livewire::test('pages::settings.security')
        ->set('current_password', 'password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword')
        ->assertHasNoErrors()
        ->assertDispatched(
            'password-saved',
            message: __('Password updated.')
        );

    expect(
        Hash::check('new-password', $this->user->refresh()->password)
    )->toBeTrue();
});

test('een onjuist huidig wachtwoord veroorzaakt geen succes event', function () {
    $originalPassword = $this->user->password;

    Livewire::test('pages::settings.security')
        ->set('current_password', 'wrong-password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword')
        ->assertHasErrors(['current_password'])
        ->assertNotDispatched('password-saved');

    expect($this->user->refresh()->password)
        ->toBe($originalPassword);
});

test('een afwijkende wachtwoordbevestiging veroorzaakt geen succes event', function () {
    $originalPassword = $this->user->password;

    Livewire::test('pages::settings.security')
        ->set('current_password', 'password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'different-password')
        ->call('updatePassword')
        ->assertHasErrors(['password'])
        ->assertNotDispatched('password-saved');

    expect($this->user->refresh()->password)
        ->toBe($originalPassword);
});

test('een geldige wachtwoordwijziging veroorzaakt na een validatiefout alsnog een succes event', function () {
    $component = Livewire::test('pages::settings.security');

    $component
        ->set('current_password', 'wrong-password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword')
        ->assertHasErrors(['current_password'])
        ->assertNotDispatched('password-saved');

    $component
        ->set('current_password', 'password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword')
        ->assertHasNoErrors()
        ->assertDispatched(
            'password-saved',
            message: __('Password updated.')
        );

    expect(
        Hash::check('new-password', $this->user->refresh()->password)
    )->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| Catalogusvoorkeuren
|--------------------------------------------------------------------------
*/

test('bij het openen van catalogusvoorkeuren wordt geen succes event verstuurd', function () {
    Livewire::test('pages::settings.catalog-preferences')
        ->assertNotDispatched('catalog-preferences-saved');
});

test('geldige catalogusvoorkeuren veroorzaken het juiste succes event', function () {
    $data = createSettingsSuccessCatalogData();

    Livewire::test('pages::settings.catalog-preferences')
        ->set('catalogId', (string) $data['catalog']->id)
        ->set('catalogEditionId', (string) $data['edition']->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched(
            'catalog-preferences-saved',
            message: __('Catalogusvoorkeuren opgeslagen.')
        );

    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'default_catalog_edition_id' => $data['edition']->id,
    ]);
});

test('een ontbrekende catalogus veroorzaakt geen succes event', function () {
    $data = createSettingsSuccessCatalogData();

    Livewire::test('pages::settings.catalog-preferences')
        ->set('catalogId', '')
        ->set('catalogEditionId', (string) $data['edition']->id)
        ->call('save')
        ->assertHasErrors(['catalogId'])
        ->assertNotDispatched('catalog-preferences-saved');

    expect($this->user->refresh()->default_catalog_edition_id)
        ->toBeNull();
});

test('een ontbrekende cataloguseditie veroorzaakt geen succes event', function () {
    $data = createSettingsSuccessCatalogData();

    Livewire::test('pages::settings.catalog-preferences')
        ->set('catalogId', (string) $data['catalog']->id)
        ->set('catalogEditionId', '')
        ->call('save')
        ->assertHasErrors(['catalogEditionId'])
        ->assertNotDispatched('catalog-preferences-saved');

    expect($this->user->refresh()->default_catalog_edition_id)
        ->toBeNull();
});

test('een niet bestaande catalogus veroorzaakt geen succes event', function () {
    $data = createSettingsSuccessCatalogData();

    $missingCatalogId = (string) (Catalog::max('id') + 1);

    Livewire::test('pages::settings.catalog-preferences')
        ->set('catalogId', $missingCatalogId)
        ->set('catalogEditionId', (string) $data['edition']->id)
        ->call('save')
        ->assertHasErrors(['catalogId'])
        ->assertNotDispatched('catalog-preferences-saved');

    expect($this->user->refresh()->default_catalog_edition_id)
        ->toBeNull();
});

test('een niet bestaande cataloguseditie veroorzaakt geen succes event', function () {
    $data = createSettingsSuccessCatalogData();

    $missingEditionId = (string) (CatalogEdition::max('id') + 1);

    Livewire::test('pages::settings.catalog-preferences')
        ->set('catalogId', (string) $data['catalog']->id)
        ->set('catalogEditionId', $missingEditionId)
        ->call('save')
        ->assertHasErrors(['catalogEditionId'])
        ->assertNotDispatched('catalog-preferences-saved');

    expect($this->user->refresh()->default_catalog_edition_id)
        ->toBeNull();
});

test('een cataloguseditie van een andere catalogus veroorzaakt geen succes event', function () {
    $data = createSettingsSuccessCatalogData();

    $this->user->default_catalog_edition_id = $data['edition']->id;
    $this->user->save();

    Livewire::test('pages::settings.catalog-preferences')
        ->set('catalogId', (string) $data['catalog']->id)
        ->set('catalogEditionId', (string) $data['otherEdition']->id)
        ->call('save')
        ->assertHasErrors(['catalogEditionId'])
        ->assertNotDispatched('catalog-preferences-saved');

    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'default_catalog_edition_id' => $data['edition']->id,
    ]);
});

test('herhaaldelijk opslaan van catalogusvoorkeuren veroorzaakt telkens een succes event', function () {
    $data = createSettingsSuccessCatalogData();

    $component = Livewire::test('pages::settings.catalog-preferences')
        ->set('catalogId', (string) $data['catalog']->id);

    foreach ([$data['edition'], $data['secondEdition']] as $edition) {
        $component
            ->set('catalogEditionId', (string) $edition->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched(
                'catalog-preferences-saved',
                message: __('Catalogusvoorkeuren opgeslagen.')
            );

        $this->assertDatabaseHas('users', [
            'id' => $this->user->id,
            'default_catalog_edition_id' => $edition->id,
        ]);
    }

    $component
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched(
            'catalog-preferences-saved',
            message: __('Catalogusvoorkeuren opgeslagen.')
        );
});

test('geldige catalogusvoorkeuren veroorzaken na een validatiefout alsnog een succes event', function () {
    $data = createSettingsSuccessCatalogData();

    $component = Livewire::test('pages::settings.catalog-preferences');

    $component
        ->set('catalogId', (string) $data['catalog']->id)
        ->set('catalogEditionId', (string) $data['otherEdition']->id)
        ->call('save')
        ->assertHasErrors(['catalogEditionId'])
        ->assertNotDispatched('catalog-preferences-saved');

    $component
        ->set('catalogEditionId', (string) $data['edition']->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched(
            'catalog-preferences-saved',
            message: __('Catalogusvoorkeuren opgeslagen.')
        );

    $this->assertDatabaseHas('users', [
        'id' => $this->user->id,
        'default_catalog_edition_id' => $data['edition']->id,
    ]);
});
