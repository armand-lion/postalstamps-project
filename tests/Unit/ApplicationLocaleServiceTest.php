<?php

use App\Services\ApplicationLocaleService;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->originalApplicationLocale = App::getLocale();

    config([
        'app.default_locale' => 'nl',
        'app.fallback_locale' => 'nl',
    ]);
});

afterEach(function () {
    App::setLocale($this->originalApplicationLocale);
});

test('alle ondersteunde applicatietalen worden geaccepteerd', function (
    string $locale
) {
    expect(
        app(ApplicationLocaleService::class)
            ->isSupported($locale)
    )->toBeTrue();
})->with([
    'nl',
    'en',
    'de',
    'fr',
    'es',
]);

test('ongeldige taalwaarden worden afgewezen', function (
    mixed $locale
) {
    expect(
        app(ApplicationLocaleService::class)
            ->isSupported($locale)
    )->toBeFalse();
})->with([
    'null' => [null],
    'lege tekst' => [''],
    'spaties' => [' '],
    'hoofdletters' => ['NL'],
    'regionale taalcode' => ['en_GB'],
    'regionale taalcode met koppelteken' => ['en-GB'],
    'onbekende taal' => ['it'],
    'getal' => [123],
    'boolean' => [true],
    'lege array' => [[]],
    'array met geldige taal' => [['nl']],
    'padmanipulatie' => ['../en'],
    'HTML-inhoud' => ['<script>'],
]);

test('de applicatietaal wordt volgens de juiste prioriteit bepaald', function (
    mixed $sessionLocale,
    mixed $cookieLocale,
    mixed $defaultLocale,
    mixed $fallbackLocale,
    string $expectedLocale
) {
    config([
        'app.default_locale' => $defaultLocale,
        'app.fallback_locale' => $fallbackLocale,
    ]);

    $request = Request::create('/');

    if ($sessionLocale !== null) {
        $session = new Store(
            'locale-test',
            new ArraySessionHandler(120)
        );

        $session->put('locale', $sessionLocale);

        $request->setLaravelSession($session);
    }

    if ($cookieLocale !== null) {
        $request->cookies->set(
            ApplicationLocaleService::COOKIE_NAME,
            $cookieLocale
        );
    }

    $service = app(ApplicationLocaleService::class);

    expect($service->resolve($request))
        ->toBe($expectedLocale);

    expect($service->apply($request))
        ->toBe($expectedLocale);

    expect(App::getLocale())
        ->toBe($expectedLocale);
})->with([
    'sessie heeft voorrang' => [
        'fr', 'de', 'nl', 'en', 'fr',
    ],
    'cookie zonder sessie' => [
        null, 'es', 'nl', 'en', 'es',
    ],
    'ongeldige sessie' => [
        'it', 'de', 'nl', 'en', 'de',
    ],
    'sessie bevat array' => [
        ['fr'], 'es', 'nl', 'en', 'es',
    ],
    'geldige sessie ongeldige cookie' => [
        'fr', 'it', 'nl', 'en', 'fr',
    ],
    'ongeldige cookie' => [
        null, 'it', 'nl', 'en', 'nl',
    ],
    'cookie bevat array' => [
        null, ['fr'], 'nl', 'en', 'nl',
    ],
    'geen taalvoorkeur' => [
        null, null, 'nl', 'en', 'nl',
    ],
    'andere geldige standaardtaal' => [
        null, null, 'de', 'nl', 'de',
    ],
    'ongeldige standaardtaal' => [
        null, null, 'it', 'fr', 'fr',
    ],
    'ongeldige standaardtaal en terugvaltaal' => [
        null, null, 'it', 'pt', 'nl',
    ],
    'ontbrekende configuratie' => [
        null, null, null, null, 'nl',
    ],
    'ongeldige waarden in alle bronnen' => [
        ['fr'], ['de'], true, 123, 'nl',
    ],
]);

test('een eerder toegepaste taal verandert de standaardtaal niet', function () {
    $service = app(ApplicationLocaleService::class);

    $firstRequest = Request::create('/');

    $firstRequest->cookies->set(
        ApplicationLocaleService::COOKIE_NAME,
        'fr'
    );

    expect($service->apply($firstRequest))
        ->toBe('fr');

    expect(App::getLocale())
        ->toBe('fr');

    expect(config('app.default_locale'))
        ->toBe('nl');

    $secondRequest = Request::create('/');

    expect($service->apply($secondRequest))
        ->toBe('nl');

    expect(App::getLocale())
        ->toBe('nl');
});
