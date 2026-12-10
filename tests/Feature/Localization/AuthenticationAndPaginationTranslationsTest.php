
<?php

use Illuminate\Support\Facades\Lang;

dataset('authentication and pagination locales', [
    'Nederlands' => ['nl'],
    'Engels' => ['en'],
    'Duits' => ['de'],
    'Frans' => ['fr'],
    'Spaans' => ['es'],
]);

dataset('authentication translation keys', [
    'failed' => ['auth.failed'],
    'password' => ['auth.password'],
    'throttle' => ['auth.throttle'],
]);

dataset('pagination translation keys', [
    'previous' => ['pagination.previous'],
    'next' => ['pagination.next'],
]);

dataset('authentication and pagination expected translations', [
    'Nederlandse authenticatie' => [
        'nl',
        [
            'auth.failed' => 'Deze inloggegevens komen niet overeen met onze gegevens.',
            'auth.password' => 'Het opgegeven wachtwoord is incorrect.',
            'auth.throttle' => 'Te veel mislukte inlogpogingen. Probeer het opnieuw in 60 seconden.',
            'pagination.previous' => '&laquo; Vorige',
            'pagination.next' => 'Volgende &raquo;',
        ],
    ],

    'Engelse authenticatie' => [
        'en',
        [
            'auth.failed' => 'These credentials do not match our records.',
            'auth.password' => 'The provided password is incorrect.',
            'auth.throttle' => 'Too many login attempts. Please try again in 60 seconds.',
            'pagination.previous' => '&laquo; Previous',
            'pagination.next' => 'Next &raquo;',
        ],
    ],

    'Duitse authenticatie' => [
        'de',
        [
            'auth.failed' => 'Diese Anmeldedaten stimmen nicht mit unseren Daten überein.',
            'auth.password' => 'Das angegebene Passwort ist falsch.',
            'auth.throttle' => 'Zu viele Anmeldeversuche. Bitte versuchen Sie es in 60 Sekunden erneut.',
            'pagination.previous' => '&laquo; Zurück',
            'pagination.next' => 'Weiter &raquo;',
        ],
    ],

    'Franse authenticatie' => [
        'fr',
        [
            'auth.failed' => 'Ces identifiants ne correspondent pas à nos enregistrements.',
            'auth.password' => 'Le mot de passe fourni est incorrect.',
            'auth.throttle' => 'Trop de tentatives de connexion. Veuillez réessayer dans 60 secondes.',
            'pagination.previous' => '&laquo; Précédent',
            'pagination.next' => 'Suivant &raquo;',
        ],
    ],

    'Spaanse authenticatie' => [
        'es',
        [
            'auth.failed' => 'Estas credenciales no coinciden con nuestros registros.',
            'auth.password' => 'La contraseña proporcionada es incorrecta.',
            'auth.throttle' => 'Demasiados intentos de inicio de sesión. Inténtelo de nuevo en 60 segundos.',
            'pagination.previous' => '&laquo; Anterior',
            'pagination.next' => 'Siguiente &raquo;',
        ],
    ],
]);

test('iedere ondersteunde taal heeft een authenticatievertaalbestand', function (string $locale) {
    expect(is_file(lang_path($locale.'/auth.php')))
        ->toBeTrue();
})->with('authentication and pagination locales');

test('iedere ondersteunde taal heeft een pagineringsvertaalbestand', function (string $locale) {
    expect(is_file(lang_path($locale.'/pagination.php')))
        ->toBeTrue();
})->with('authentication and pagination locales');

test('het authenticatievertaalbestand bevat alle vereiste keys', function (string $locale) {
    $translations = require lang_path($locale.'/auth.php');

    expect($translations)
        ->toBeArray()
        ->toHaveKeys([
            'failed',
            'password',
            'throttle',
        ]);

    foreach (['failed', 'password', 'throttle'] as $key) {
        expect($translations[$key])
            ->toBeString()
            ->not->toBeEmpty();

        expect(trim($translations[$key]))
            ->not->toBeEmpty();
    }
})->with('authentication and pagination locales');

test('het pagineringsvertaalbestand bevat alle vereiste keys', function (string $locale) {
    $translations = require lang_path($locale.'/pagination.php');

    expect($translations)
        ->toBeArray()
        ->toHaveKeys([
            'previous',
            'next',
        ]);

    foreach (['previous', 'next'] as $key) {
        expect($translations[$key])
            ->toBeString()
            ->not->toBeEmpty();

        expect(trim($translations[$key]))
            ->not->toBeEmpty();
    }
})->with('authentication and pagination locales');

test('authenticatievertalingen zijn rechtstreeks beschikbaar zonder terugvaltaal', function (
    string $locale,
    string $key
) {
    app()->setLocale($locale);

    expect(Lang::hasForLocale($key, $locale))
        ->toBeTrue();

    $translation = Lang::get(
        $key,
        ['seconds' => 60],
        $locale,
        false
    );

    expect($translation)
        ->toBeString()
        ->not->toBeEmpty()
        ->not->toBe($key);
})->with('authentication and pagination locales')
    ->with('authentication translation keys');

test('pagineringsvertalingen zijn rechtstreeks beschikbaar zonder terugvaltaal', function (
    string $locale,
    string $key
) {
    app()->setLocale($locale);

    expect(Lang::hasForLocale($key, $locale))
        ->toBeTrue();

    $translation = Lang::get(
        $key,
        [],
        $locale,
        false
    );

    expect($translation)
        ->toBeString()
        ->not->toBeEmpty()
        ->not->toBe($key);
})->with('authentication and pagination locales')
    ->with('pagination translation keys');

test('de authenticatiemelding voor te veel inlogpogingen behoudt de seconds placeholder', function (
    string $locale
) {
    $translations = require lang_path($locale.'/auth.php');

    expect($translations['throttle'])
        ->toContain(':seconds');

    expect(substr_count($translations['throttle'], ':seconds'))
        ->toBe(1);
})->with('authentication and pagination locales');

test('de seconds placeholder wordt correct vervangen', function (string $locale) {
    app()->setLocale($locale);

    foreach ([15, 60, 120] as $seconds) {
        $translation = __('auth.throttle', [
            'seconds' => $seconds,
        ]);

        expect($translation)
            ->toContain((string) $seconds)
            ->not->toContain(':seconds')
            ->not->toBe('auth.throttle');
    }
})->with('authentication and pagination locales');

test('pagineringsvertalingen behouden de juiste navigatiesymbolen', function (
    string $locale
) {
    app()->setLocale($locale);

    $previous = __('pagination.previous');
    $next = __('pagination.next');

    expect($previous)
        ->toStartWith('&laquo;')
        ->not->toContain('&raquo;');

    expect($next)
        ->toEndWith('&raquo;')
        ->not->toContain('&laquo;');
})->with('authentication and pagination locales');

test('authenticatie en paginering leveren de verwachte vertalingen per taal', function (
    string $locale,
    array $translations
) {
    app()->setLocale($locale);

    foreach ($translations as $key => $expected) {
        expect(__($key, ['seconds' => 60]))
            ->toBe($expected);
    }
})->with('authentication and pagination expected translations');

test('alle authenticatievertaalbestanden hebben dezelfde keys', function () {
    $reference = array_keys(require lang_path('nl/auth.php'));

    sort($reference);

    foreach (['en', 'de', 'fr', 'es'] as $locale) {
        $keys = array_keys(
            require lang_path($locale.'/auth.php')
        );

        sort($keys);

        expect($keys)->toBe($reference);
    }
});

test('alle pagineringsvertaalbestanden hebben dezelfde keys', function () {
    $reference = array_keys(require lang_path('nl/pagination.php'));

    sort($reference);

    foreach (['en', 'de', 'fr', 'es'] as $locale) {
        $keys = array_keys(
            require lang_path($locale.'/pagination.php')
        );

        sort($keys);

        expect($keys)->toBe($reference);
    }
});

test('het verkeerd geplaatste authenticatievertaalbestand bestaat niet meer', function () {
    expect(file_exists(lang_path('auth.php')))
        ->toBeFalse();
});

test('het wijzigen van de applicatietaal levert de bijbehorende vertalingen op', function () {
    $authenticationTranslations = [];
    $paginationTranslations = [];

    foreach (['nl', 'en', 'de', 'fr', 'es'] as $locale) {
        app()->setLocale($locale);

        $authenticationTranslations[] = __('auth.failed');
        $paginationTranslations[] = __('pagination.next');
    }

    expect(array_unique($authenticationTranslations))
        ->toHaveCount(5);

    expect(array_unique($paginationTranslations))
        ->toHaveCount(5);
});
