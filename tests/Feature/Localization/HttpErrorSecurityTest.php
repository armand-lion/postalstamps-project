<?php

use App\Services\ApplicationLocaleService;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->originalHttpSecurityLocale = App::getLocale();

    config([
        'app.debug' => false,
        'app.default_locale' => 'nl',
        'app.fallback_locale' => 'nl',
    ]);
});

afterEach(function () {
    App::setLocale($this->originalHttpSecurityLocale);
});

test('een onbekende route gebruikt de taal uit de voorkeurcookie', function (
    string $locale
) {
    $this
        ->withUnencryptedCookie(
            ApplicationLocaleService::COOKIE_NAME,
            $locale
        )
        ->get('/_test/nonexistent-localization-route')
        ->assertNotFound()
        ->assertSee(
            '<html lang="'.$locale.'">',
            false
        )
        ->assertSeeText(
            Lang::get(
                'Not Found',
                [],
                $locale,
                false
            )
        );
})->with([
    'nl',
    'en',
    'de',
    'fr',
    'es',
]);

test('een foutpagina gebruikt de juiste taalvoorrang', function (
    mixed $sessionLocale,
    ?string $cookieLocale,
    string $expectedLocale
) {
    Route::middleware('web')->get(
        '/_test/localization/security-error',
        fn () => abort(403)
    );

    if ($sessionLocale !== null) {
        $this->withSession([
            'locale' => $sessionLocale,
        ]);
    }

    if ($cookieLocale !== null) {
        $this->withUnencryptedCookie(
            ApplicationLocaleService::COOKIE_NAME,
            $cookieLocale
        );
    }

    $this
        ->get('/_test/localization/security-error')
        ->assertForbidden()
        ->assertSee(
            '<html lang="'.$expectedLocale.'">',
            false
        )
        ->assertSeeText(
            Lang::get(
                'Forbidden',
                [],
                $expectedLocale,
                false
            )
        );

    expect(App::getLocale())
        ->toBe($expectedLocale);
})->with([
    'sessie heeft voorrang' => [
        'fr', 'de', 'fr',
    ],
    'cookie zonder sessietaal' => [
        null, 'es', 'es',
    ],
    'ongeldige sessietaal' => [
        'it', 'de', 'de',
    ],
    'sessietaal bevat array' => [
        ['fr'], 'es', 'es',
    ],
    'ongeldige cookie' => [
        null, 'it', 'nl',
    ],
    'beide voorkeuren ongeldig' => [
        'it', 'pt', 'nl',
    ],
    'geen voorkeuren' => [
        null, null, 'nl',
    ],
]);

test('een geldige taalwissel wordt opgeslagen in de sessie en cookie', function (
    string $locale
) {
    $response = $this
        ->from(url('/'))
        ->post(route('language.switch'), [
            'locale' => $locale,
        ]);

    $response
        ->assertRedirect(url('/'))
        ->assertSessionHas('locale', $locale)
        ->assertPlainCookie(
            ApplicationLocaleService::COOKIE_NAME,
            $locale
        );

    $cookie = collect(
        $response->headers->getCookies()
    )->first(
        fn ($cookie) => $cookie->getName()
            === ApplicationLocaleService::COOKIE_NAME
    );

    expect($cookie)->not->toBeNull();

    expect($cookie->isHttpOnly())
        ->toBeTrue();

    expect($cookie->getSameSite())
        ->toBe('lax');

    expect($cookie->getPath())
        ->toBe('/');

    expect($cookie->getExpiresTime())
        ->toBeGreaterThan(
            time() + (364 * 86400)
        );

    expect(App::getLocale())
        ->toBe($locale);
})->with([
    'nl',
    'en',
    'de',
    'fr',
    'es',
]);

test('een ongeldige taalwissel verandert de bestaande voorkeur niet', function (
    mixed $invalidLocale
) {
    $this
        ->withSession([
            'locale' => 'fr',
        ])
        ->from(url('/'))
        ->post(route('language.switch'), [
            'locale' => $invalidLocale,
        ])
        ->assertRedirect(url('/'))
        ->assertSessionHasErrors(['locale'])
        ->assertSessionHas('locale', 'fr')
        ->assertCookieMissing(
            ApplicationLocaleService::COOKIE_NAME
        );
})->with([
    'onbekende taal' => ['it'],
    'lege taal' => [''],
    'null' => [null],
    'array' => [['de']],
    'hoofdletters' => ['DE'],
    'padmanipulatie' => ['../de'],
]);

test('een CSRF-exception gebruikt de gekozen sessietaal', function (
    string $locale
) {
    Route::middleware('web')->post(
        '/_test/localization/csrf-error',
        function () {
            throw new TokenMismatchException(
                'INTERNAL_CSRF_ERROR_MARKER'
            );
        }
    );

    $this
        ->withSession([
            'locale' => $locale,
        ])
        ->withUnencryptedCookie(
            ApplicationLocaleService::COOKIE_NAME,
            'nl'
        )
        ->post('/_test/localization/csrf-error')
        ->assertStatus(419)
        ->assertSee(
            '<html lang="'.$locale.'">',
            false
        )
        ->assertSeeText(
            Lang::get(
                'Page Expired',
                [],
                $locale,
                false
            )
        )
        ->assertDontSee(
            'INTERNAL_CSRF_ERROR_MARKER'
        );
})->with([
    'nl',
    'en',
    'de',
    'fr',
    'es',
]);

test('een foutpagina bevat geen externe teruglink', function () {
    Route::middleware('web')->get(
        '/_test/localization/external-back-link',
        fn () => abort(404)
    );

    $this
        ->withSession([
            'locale' => 'nl',
        ])
        ->get(
            '/_test/localization/external-back-link',
            [
                'Referer' => 'https://external.test/catalogs',
            ]
        )
        ->assertNotFound()
        ->assertSee(
            'href="'.e(url('/')).'"',
            false
        )
        ->assertDontSee(
            'https://external.test/catalogs',
            false
        );
});

test('een foutpagina bevat een geldige interne teruglink', function () {
    Route::middleware('web')->get(
        '/_test/localization/internal-back-link',
        fn () => abort(404)
    );

    $backUrl = url('/catalogs').'?page=2';

    $this
        ->withSession([
            'locale' => 'nl',
        ])
        ->get(
            '/_test/localization/internal-back-link',
            [
                'Referer' => $backUrl,
            ]
        )
        ->assertNotFound()
        ->assertSee(
            'href="'.e($backUrl).'"',
            false
        );
});

test('een niet aangepaste HTTP-status behoudt de oorspronkelijke statuscode', function (
    int $statusCode
) {
    Route::middleware('web')->get(
        '/_test/localization/unsupported-error',
        fn () => abort($statusCode)
    );

    $this
        ->withSession([
            'locale' => 'nl',
        ])
        ->get('/_test/localization/unsupported-error')
        ->assertStatus($statusCode);
})->with([
    400,
    405,
    418,
    422,
    502,
    504,
]);
