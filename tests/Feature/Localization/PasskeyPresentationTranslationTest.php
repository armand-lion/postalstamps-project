<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Js;

dataset('passkey presentation translations', [
    'Nederlands' => [
        'nl',
        [
            'Eenmalige verificatiecode',
            ':browser op :os',
            'Deze passkey bestaat al.',
            'Passkeys kunnen niet op dit domein worden gebruikt.',
            'De passkey kon niet worden geregistreerd. Probeer het opnieuw.',
            'De passkey kon niet worden geverifieerd. Probeer het opnieuw.',
        ],
    ],

    'Engels' => [
        'en',
        [
            'OTP Code',
            ':browser on :os',
            'This passkey already exists.',
            'Passkeys cannot be used on this domain.',
            'The passkey could not be registered. Please try again.',
            'The passkey could not be verified. Please try again.',
        ],
    ],

    'Duits' => [
        'de',
        [
            'Einmaliger Bestätigungscode',
            ':browser unter :os',
            'Dieser Passkey existiert bereits.',
            'Passkeys können auf dieser Domain nicht verwendet werden.',
            'Der Passkey konnte nicht registriert werden. Bitte versuche es erneut.',
            'Der Passkey konnte nicht überprüft werden. Bitte versuche es erneut.',
        ],
    ],

    'Frans' => [
        'fr',
        [
            'Code de vérification à usage unique',
            ':browser sous :os',
            'Cette clé d’accès existe déjà.',
            'Les clés d’accès ne peuvent pas être utilisées sur ce domaine.',
            'La clé d’accès n’a pas pu être enregistrée. Veuillez réessayer.',
            'La clé d’accès n’a pas pu être vérifiée. Veuillez réessayer.',
        ],
    ],

    'Spaans' => [
        'es',
        [
            'Código de verificación de un solo uso',
            ':browser en :os',
            'Esta clave de acceso ya existe.',
            'Las claves de acceso no se pueden utilizar en este dominio.',
            'No se ha podido registrar la clave de acceso. Inténtalo de nuevo.',
            'No se ha podido verificar la clave de acceso. Inténtalo de nuevo.',
        ],
    ],
]);

function passkeyPresentationTranslationKeys(): array
{
    return [
        'OTP Code',
        ':browser on :os',
        'This passkey already exists.',
        'Passkeys cannot be used on this domain.',
        'The passkey could not be registered. Please try again.',
        'The passkey could not be verified. Please try again.',
    ];
}

test('alle nieuwe passkeyvertalingen zijn zonder terugvaltaal beschikbaar', function (
    string $locale,
    array $expected
) {
    foreach (passkeyPresentationTranslationKeys() as $index => $key) {
        expect(Lang::hasForLocale($key, $locale))->toBeTrue()
            ->and(Lang::get($key, [], $locale, false))
            ->toBe($expected[$index]);
    }
})->with('passkey presentation translations');

test('de bestaande browserondersteuningsmelding is beschikbaar in iedere taal', function (
    string $locale,
    array $expected
) {
    $key = 'Passkeys are not supported in this browser.';

    expect(Lang::hasForLocale($key, $locale))->toBeTrue()
        ->and(Lang::get($key, [], $locale, false))
        ->toBeString()
        ->not->toBeEmpty();
})->with('passkey presentation translations');

test('de vertaalde passkeynaam behoudt beide placeholders', function (
    string $locale,
    array $expected
) {
    $translation = Lang::get(
        ':browser on :os',
        [],
        $locale,
        false
    );

    expect(substr_count($translation, ':browser'))->toBe(1)
        ->and(substr_count($translation, ':os'))->toBe(1);

    $name = Lang::get(
        ':browser on :os',
        [
            'browser' => 'Firefox',
            'os' => 'Windows',
        ],
        $locale,
        false
    );

    expect($name)->toBe(
        strtr($expected[1], [
            ':browser' => 'Firefox',
            ':os' => 'Windows',
        ])
    );
})->with('passkey presentation translations');

dataset('translated otp label templates', [
    'authenticatie' => [
        'pages/auth/two-factor-challenge.blade.php',
    ],

    'tweefactorconfiguratie' => [
        'pages/settings/⚡two-factor-setup-modal.blade.php',
    ],
]);

test('het toegankelijke otp-label wordt in beide formulieren vertaald', function (
    string $locale,
    array $expected,
    string $template
) {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        $source = file_get_contents(
            resource_path('views/'.$template)
        );

        expect($source)->toBeString()
            ->toContain(':label="__(\'OTP Code\')"')
            ->toContain('label:sr-only')
            ->not->toContain('label="OTP Code"');

        $rendered = Blade::render(
            "{{ __('OTP Code') }}"
        );

        expect($rendered)->toBe(e($expected[0]))
            ->and(app()->getLocale())->toBe($locale);
    } finally {
        app()->setLocale($originalLocale);
    }
})->with('passkey presentation translations')
    ->with('translated otp label templates');

dataset('passkey presentation components', [
    'registratie' => [
        'components/passkey-registration.blade.php',
        'The passkey could not be registered. Please try again.',
        4,
    ],

    'verificatie' => [
        'components/passkey-verify.blade.php',
        'The passkey could not be verified. Please try again.',
        5,
    ],
]);

test('passkeycomponenten geven veilige vertaalde foutmeldingen door aan javascript', function (
    string $locale,
    array $expected,
    string $template,
    string $genericKey,
    int $genericIndex
) {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        $source = file_get_contents(
            resource_path('views/'.$template)
        );

        expect($source)->toBeString()
            ->toContain('window.PasskeyPresentation.resolveError(')
            ->toContain('this.errorMessages')
            ->not->toContain('this.error = e.message')
            ->not->toContain('e.constructor?.name');

        $messages = [
            'notSupported' => [
                'Passkeys are not supported in this browser.',
                Lang::get(
                    'Passkeys are not supported in this browser.',
                    [],
                    $locale,
                    false
                ),
            ],

            'alreadyExists' => [
                'This passkey already exists.',
                $expected[2],
            ],

            'invalidDomain' => [
                'Passkeys cannot be used on this domain.',
                $expected[3],
            ],

            'generic' => [
                $genericKey,
                $expected[$genericIndex],
            ],
        ];

        foreach ($messages as $property => [$key, $translation]) {
            $expression = "@js(__('".$key."'))";

            expect($source)->toContain(
                $property.': '.$expression
            );

            expect(Blade::render($expression))
                ->toBe(Js::from($translation)->toHtml());
        }

        expect(app()->getLocale())->toBe($locale);
    } finally {
        app()->setLocale($originalLocale);
    }
})->with('passkey presentation translations')
    ->with('passkey presentation components');

test('de passkeyregistratie geeft het vertaalde naamtemplate veilig door aan javascript', function (
    string $locale,
    array $expected
) {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        $source = file_get_contents(
            resource_path(
                'views/components/passkey-registration.blade.php'
            )
        );

        expect($source)->toBeString()
            ->toContain('window.PasskeyPresentation.formatName(')
            ->toContain("@js(__(':browser on :os'))")
            ->not->toContain(".join(' on ')");

        expect(Blade::render("@js(__(':browser on :os'))"))
            ->toBe(Js::from($expected[1])->toHtml());

        expect(app()->getLocale())->toBe($locale);
    } finally {
        app()->setLocale($originalLocale);
    }
})->with('passkey presentation translations');

test('de passkeypresentatie is beschikbaar voordat het ready-event wordt verstuurd', function () {
    $source = file_get_contents(
        resource_path('js/passkeys.js')
    );

    expect($source)->toBeString()
        ->toContain('window.Passkeys = Passkeys;')
        ->toContain('window.PasskeyPresentation = {')
        ->toContain('resolveError: resolvePasskeyError')
        ->toContain('formatName: formatPasskeyName');

    $presentationPosition = strpos(
        $source,
        'window.PasskeyPresentation = {'
    );

    $pattern = '/window\.dispatchEvent\s*\(\s*new\s+CustomEvent\s*\(\s*([\'"])passkeys:ready\1\s*\)\s*\)/';

    $matches = [];

    expect(preg_match(
        $pattern,
        $source,
        $matches,
        PREG_OFFSET_CAPTURE
    ))->toBe(1);

    $eventPosition = $matches[0][1];

    expect($presentationPosition)->toBeInt()
        ->and($eventPosition)->toBeInt()
        ->and($presentationPosition)->toBeLessThan($eventPosition);
});

test('de registratiecomponent wacht indien nodig op de passkeymodule', function () {
    $source = file_get_contents(
        resource_path(
            'views/components/passkey-registration.blade.php'
        )
    );

    expect($source)->toBeString()
        ->toContain('if (window.PasskeyPresentation)')
        ->toContain(
            "window.addEventListener('passkeys:ready', initialize, { once: true });"
        );
});
