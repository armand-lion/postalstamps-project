<?php

use App\Models\User;
use App\Services\TimezoneConversionService;
use App\Services\UserTimezoneService;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('een gast heeft geen toegang tot de persoonlijke tijdzone instellingen', function () {
    $this->get(route('profile.edit'))
        ->assertRedirect(route('login'));
});

test('de persoonlijke tijdzone instellingen worden weergegeven', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee(__('Persoonlijke tijdzone'))
        ->assertSee(__('Tijdzone opslaan'))
        ->assertSee('update-timezone-button');
});

test('de standaardtijdzone wordt automatisch geselecteerd', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->assertSet('timezone', 'Europe/Amsterdam');
});

test('de opgeslagen persoonlijke tijdzone wordt automatisch geselecteerd', function () {
    $user = User::factory()->create();

    $user->timezone = 'America/New_York';
    $user->save();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->assertSet('timezone', 'America/New_York');
});

test('de beschikbare tijdzones worden opgehaald via de centrale tijdzoneservice', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $component = Livewire::test('pages::settings.profile');

    $expectedTimezones = app(TimezoneConversionService::class)
        ->availableTimezones();

    expect($component->instance()->availableTimezones())
        ->toBe($expectedTimezones)
        ->toContain('Europe/Amsterdam')
        ->toContain('America/New_York')
        ->toContain('Asia/Tokyo')
        ->toContain('UTC');
});

test('een gebruiker kan een geldige persoonlijke tijdzone opslaan', function (
    string $timezone
) {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', $timezone)
        ->call('updateTimezone')
        ->assertHasNoErrors();

    expect($user->fresh()->timezone)->toBe($timezone);

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'timezone' => $timezone,
    ]);
})->with([
    'Amsterdam' => ['Europe/Amsterdam'],
    'Londen' => ['Europe/London'],
    'New York' => ['America/New_York'],
    'Los Angeles' => ['America/Los_Angeles'],
    'Tokio' => ['Asia/Tokyo'],
    'Kathmandu' => ['Asia/Kathmandu'],
    'Sydney' => ['Australia/Sydney'],
    'Auckland' => ['Pacific/Auckland'],
    'UTC' => ['UTC'],
]);

test('een gebruiker kan een eerder opgeslagen persoonlijke tijdzone wijzigen', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'America/New_York')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    expect($user->fresh()->timezone)
        ->toBe('America/New_York');

    Livewire::test('pages::settings.profile')
        ->assertSet('timezone', 'America/New_York')
        ->set('timezone', 'Asia/Tokyo')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    expect($user->fresh()->timezone)
        ->toBe('Asia/Tokyo');
});

test('een ongeldige persoonlijke tijdzone wordt geweigerd', function (
    string $timezone
) {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', $timezone)
        ->call('updateTimezone')
        ->assertHasErrors(['timezone']);

    expect($user->fresh()->timezone)
        ->toBe('Europe/Amsterdam');
})->with([
    'onbekende tijdzone' => ['Europe/Onbekend'],
    'onbekende regio' => ['Unknown/Unknown'],
    'willekeurige tekst' => ['ongeldig'],
    'numerieke tekst' => ['12345'],
    'positieve offset' => ['+02:00'],
    'negatieve offset' => ['-05:00'],
    'onjuiste hoofdletters' => ['europe/amsterdam'],
    'HTML-invoer' => ['<script>alert(1)</script>'],
]);

test('een lege persoonlijke tijdzone wordt geweigerd', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', '')
        ->call('updateTimezone')
        ->assertHasErrors([
            'timezone' => 'required',
        ]);

    expect($user->fresh()->timezone)
        ->toBe('Europe/Amsterdam');
});

test('een persoonlijke tijdzone met uitsluitend spaties wordt geweigerd', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', '   ')
        ->call('updateTimezone')
        ->assertHasErrors([
            'timezone' => 'required',
        ]);

    expect($user->fresh()->timezone)
        ->toBe('Europe/Amsterdam');
});

test('een persoonlijke tijdzone langer dan 64 tekens wordt geweigerd', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', str_repeat('a', 65))
        ->call('updateTimezone')
        ->assertHasErrors([
            'timezone' => 'max',
        ]);

    expect($user->fresh()->timezone)
        ->toBe('Europe/Amsterdam');
});

test('een ondersteunde historische IANA tijdzone alias wordt geaccepteerd', function () {
    $aliases = array_values(array_diff(
        DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),
        DateTimeZone::listIdentifiers(DateTimeZone::ALL)
    ));

    if ($aliases === []) {
        $this->markTestSkipped(
            'De PHP-tijdzonedatabase bevat geen aanvullende historische tijdzonealiassen.'
        );
    }

    $timezone = $aliases[0];

    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', $timezone)
        ->call('updateTimezone')
        ->assertHasNoErrors();

    expect($user->fresh()->timezone)
        ->toBe($timezone);
});

test('de acceptatie van een historische IANA tijdzone alias is afhankelijk van de PHP tijdzonedatabase', function () {
    $timezone = 'US/Eastern';

    $isSupported = in_array(
        $timezone,
        DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),
        true
    );

    $user = User::factory()->create();

    $this->actingAs($user);

    $component = Livewire::test('pages::settings.profile')
        ->set('timezone', $timezone)
        ->call('updateTimezone');

    if ($isSupported) {
        $component->assertHasNoErrors();

        expect($user->fresh()->timezone)
            ->toBe($timezone);
    } else {
        $component->assertHasErrors(['timezone']);

        expect($user->fresh()->timezone)
            ->toBe('Europe/Amsterdam');
    }
});

test('een eerder opgeslagen historische IANA tijdzone alias wordt niet stilzwijgend vervangen', function () {
    $user = User::factory()->create();

    $user->timezone = 'US/Eastern';
    $user->save();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->assertSet('timezone', 'US/Eastern');

    expect($user->fresh()->timezone)
        ->toBe('US/Eastern');
});

test('een ongeldige wijziging overschrijft een eerder opgeslagen tijdzone niet', function () {
    $user = User::factory()->create();

    $user->timezone = 'Asia/Tokyo';
    $user->save();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'Invalid/Timezone')
        ->call('updateTimezone')
        ->assertHasErrors(['timezone']);

    expect($user->fresh()->timezone)
        ->toBe('Asia/Tokyo');
});

test('een gebruiker wijzigt uitsluitend zijn eigen persoonlijke tijdzone', function () {
    $firstUser = User::factory()->create();

    $secondUser = User::factory()->create();

    $secondUser->timezone = 'Asia/Tokyo';
    $secondUser->save();

    $this->actingAs($firstUser);

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'America/New_York')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    expect($firstUser->fresh()->timezone)
        ->toBe('America/New_York')
        ->and($secondUser->fresh()->timezone)
        ->toBe('Asia/Tokyo');
});

test('verschillende gebruikers kunnen onafhankelijk hun persoonlijke tijdzone wijzigen', function () {
    $firstUser = User::factory()->create();
    $secondUser = User::factory()->create();

    $this->actingAs($firstUser);

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'America/Los_Angeles')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    $this->actingAs($secondUser);

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'Australia/Sydney')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    expect($firstUser->fresh()->timezone)
        ->toBe('America/Los_Angeles')
        ->and($secondUser->fresh()->timezone)
        ->toBe('Australia/Sydney');
});

test('het wijzigen van de persoonlijke tijdzone verandert de profielgegevens niet', function () {
    $user = User::factory()->create();

    $originalName = $user->name;
    $originalEmail = $user->email;
    $originalPassword = $user->password;

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'Asia/Tokyo')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->timezone)
        ->toBe('Asia/Tokyo')
        ->and($user->name)
        ->toBe($originalName)
        ->and($user->email)
        ->toBe($originalEmail)
        ->and($user->password)
        ->toBe($originalPassword);
});

test('het opslaan van de persoonlijke tijdzone slaat niet opgeslagen profielwijzigingen niet op', function () {
    $user = User::factory()->create();

    $originalName = $user->name;
    $originalEmail = $user->email;

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('name', 'Niet opgeslagen naam')
        ->set('email', 'niet-opgeslagen@example.com')
        ->set('timezone', 'Europe/London')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->timezone)
        ->toBe('Europe/London')
        ->and($user->name)
        ->toBe($originalName)
        ->and($user->email)
        ->toBe($originalEmail);
});

test('ongeldige profielgegevens verhinderen het opslaan van een geldige tijdzone niet', function () {
    $user = User::factory()->create();

    $originalName = $user->name;
    $originalEmail = $user->email;

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('name', '')
        ->set('email', 'ongeldig-emailadres')
        ->set('timezone', 'Asia/Tokyo')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->timezone)
        ->toBe('Asia/Tokyo')
        ->and($user->name)
        ->toBe($originalName)
        ->and($user->email)
        ->toBe($originalEmail);
});

test('het wijzigen van profielgegevens verandert de opgeslagen persoonlijke tijdzone niet', function () {
    $user = User::factory()->create();

    $user->timezone = 'America/New_York';
    $user->save();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('name', 'Gewijzigde naam')
        ->set('email', $user->email)
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->name)
        ->toBe('Gewijzigde naam')
        ->and($user->timezone)
        ->toBe('America/New_York');
});

test('het opslaan van profielgegevens slaat een niet opgeslagen tijdzonewijziging niet op', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('name', 'Gewijzigde naam')
        ->set('timezone', 'Asia/Tokyo')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->name)
        ->toBe('Gewijzigde naam')
        ->and($user->timezone)
        ->toBe('Europe/Amsterdam');
});

test('een ongeldige persoonlijke tijdzone verhindert het opslaan van geldige profielgegevens niet', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('name', 'Gewijzigde naam')
        ->set('timezone', 'Invalid/Timezone')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->name)
        ->toBe('Gewijzigde naam')
        ->and($user->timezone)
        ->toBe('Europe/Amsterdam');
});

test('het wijzigen van de persoonlijke tijdzone behoudt de emailverificatie', function () {
    $user = User::factory()->create();

    $originalVerification = $user->email_verified_at;

    expect($originalVerification)->not->toBeNull();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'Asia/Tokyo')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->email_verified_at->equalTo($originalVerification))
        ->toBeTrue();
});

test('een gebruiker met een niet geverifieerd emailadres kan zijn persoonlijke tijdzone wijzigen', function () {
    $user = User::factory()
        ->unverified()
        ->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'Europe/London')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->timezone)
        ->toBe('Europe/London')
        ->and($user->email_verified_at)
        ->toBeNull();
});

test('het wijzigen van de persoonlijke tijdzone verandert de globale applicatietijdzone niet', function () {
    $user = User::factory()->create();

    $originalApplicationTimezone = config('app.timezone');
    $originalPhpTimezone = date_default_timezone_get();

    expect($originalApplicationTimezone)->toBe('UTC');

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'Pacific/Auckland')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    expect(config('app.timezone'))
        ->toBe($originalApplicationTimezone)
        ->and(date_default_timezone_get())
        ->toBe($originalPhpTimezone);
});

test('het wijzigen van de persoonlijke tijdzone verandert het oorspronkelijke aanmaaktijdstip niet', function () {
    $user = User::factory()->create();

    $originalCreatedAt = $user->getRawOriginal('created_at');

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'America/New_York')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    expect($user->fresh()->getRawOriginal('created_at'))
        ->toBe($originalCreatedAt);
});

test('een ongewijzigde persoonlijke tijdzone verandert het wijzigingstijdstip niet', function () {
    $user = User::factory()->create();

    $originalUpdatedAt = $user->getRawOriginal('updated_at');

    $this->actingAs($user);

    $this->travel(1)->minute();

    Livewire::test('pages::settings.profile')
        ->set('timezone', $user->timezone)
        ->call('updateTimezone')
        ->assertHasNoErrors();

    expect($user->fresh()->getRawOriginal('updated_at'))
        ->toBe($originalUpdatedAt);

    $this->travelBack();
});

test('een gewijzigde persoonlijke tijdzone werkt het wijzigingstijdstip bij', function () {
    $user = User::factory()->create();

    $originalUpdatedAt = $user->updated_at->copy();

    $this->actingAs($user);

    $this->travel(1)->minute();

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'Asia/Tokyo')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    expect($user->fresh()->updated_at->greaterThan($originalUpdatedAt))
        ->toBeTrue();

    $this->travelBack();
});

test('de opgeslagen persoonlijke tijdzone wordt direct gebruikt door de gebruikers tijdzoneservice', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'Asia/Tokyo')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    $user->refresh();

    $service = app(UserTimezoneService::class);

    $utcDateTime = CarbonImmutable::create(
        2026,
        7,
        1,
        12,
        0,
        0,
        'UTC'
    );

    $localDateTime = $service->toLocal(
        $utcDateTime,
        $user
    );

    expect($localDateTime->format('Y-m-d H:i:s'))
        ->toBe('2026-07-01 21:00:00')
        ->and($localDateTime->getTimezone()->getName())
        ->toBe('Asia/Tokyo')
        ->and($utcDateTime->format('Y-m-d H:i:s'))
        ->toBe('2026-07-01 12:00:00')
        ->and($utcDateTime->getTimezone()->getName())
        ->toBe('UTC');
});

test('een validatiefout kan worden hersteld door daarna een geldige tijdzone op te slaan', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'Invalid/Timezone')
        ->call('updateTimezone')
        ->assertHasErrors(['timezone'])
        ->set('timezone', 'Europe/London')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    expect($user->fresh()->timezone)
        ->toBe('Europe/London');
});

test('de persoonlijke tijdzone blijft behouden bij het opnieuw openen van de profielpagina', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('timezone', 'Pacific/Auckland')
        ->call('updateTimezone')
        ->assertHasNoErrors();

    $this->get(route('profile.edit'))
        ->assertOk();

    Livewire::test('pages::settings.profile')
        ->assertSet('timezone', 'Pacific/Auckland');
});
