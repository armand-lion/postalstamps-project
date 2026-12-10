<?php

use App\Services\ApplicationLocaleService;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Foundation\Exceptions\RegisterErrorViewPaths;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->originalMiddlewareLocale = App::getLocale();

    config([
        'app.debug' => false,
        'app.default_locale' => 'nl',
        'app.fallback_locale' => 'nl',
    ]);
});

afterEach(function () {
    App::setLocale($this->originalMiddlewareLocale);
});

/*
|--------------------------------------------------------------------------
| Laravel-foutlayouts
|--------------------------------------------------------------------------
*/

test('de eigen foutlayout overschrijft de standaard Laravel-foutlayout niet', function () {
    (new RegisterErrorViewPaths)();

    $frameworkLayout = app('view')
        ->getFinder()
        ->find('errors::minimal');

    $applicationLayout = app('view')
        ->getFinder()
        ->find('errors.application');

    expect(realpath($frameworkLayout))
        ->toBe(realpath(base_path(
            'vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/views/minimal.blade.php'
        )));

    expect(realpath($applicationLayout))
        ->toBe(realpath(resource_path(
            'views/errors/application.blade.php'
        )));

    expect($frameworkLayout)
        ->not->toBe($applicationLayout);

    expect(is_file(resource_path(
        'views/errors/minimal.blade.php'
    )))->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Daadwerkelijke CSRF-middleware
|--------------------------------------------------------------------------
*/

test('de echte CSRF-middleware weigert een aanvraag zonder token in de gekozen taal', function (
    string $locale
) {
    Route::middleware('web')->post(
        '/_test/localization/real-csrf',
        fn () => response('CSRF_ROUTE_EXECUTED')
    );

    $originalEnvironment = $this->app->environment();

    try {
        $this->app->instance('env', 'local');

        $this
            ->withSession([
                'locale' => $locale,
                '_token' => 'expected-csrf-token',
            ])
            ->withUnencryptedCookie(
                ApplicationLocaleService::COOKIE_NAME,
                'nl'
            )
            ->post('/_test/localization/real-csrf')
            ->assertStatus(419)
            ->assertSee(
                '<html lang="'.$locale.'">',
                false
            )
            ->assertSeeText(
                Lang::get('Page Expired', [], $locale, false)
            )
            ->assertDontSee('CSRF_ROUTE_EXECUTED')
            ->assertDontSee('CSRF token mismatch.');
    } finally {
        $this->app->instance('env', $originalEnvironment);
    }
})->with([
    'nl',
    'en',
    'de',
    'fr',
    'es',
]);

test('de echte CSRF-middleware weigert een ongeldig token', function () {
    Route::middleware('web')->post(
        '/_test/localization/invalid-csrf',
        fn () => response('CSRF_ROUTE_EXECUTED')
    );

    $originalEnvironment = $this->app->environment();

    try {
        $this->app->instance('env', 'local');

        $this
            ->withSession([
                'locale' => 'de',
                '_token' => 'expected-csrf-token',
            ])
            ->post('/_test/localization/invalid-csrf', [
                '_token' => 'incorrect-csrf-token',
            ])
            ->assertStatus(419)
            ->assertSee('<html lang="de">', false)
            ->assertDontSee('CSRF_ROUTE_EXECUTED');
    } finally {
        $this->app->instance('env', $originalEnvironment);
    }
});

test('de echte CSRF-middleware accepteert een geldig token', function () {
    Route::middleware('web')->post(
        '/_test/localization/valid-csrf',
        fn () => response('CSRF_ROUTE_EXECUTED')
    );

    $originalEnvironment = $this->app->environment();

    try {
        $this->app->instance('env', 'local');

        $this
            ->withSession([
                'locale' => 'fr',
                '_token' => 'expected-csrf-token',
            ])
            ->post('/_test/localization/valid-csrf', [
                '_token' => 'expected-csrf-token',
            ])
            ->assertOk()
            ->assertSee('CSRF_ROUTE_EXECUTED');

        expect(App::getLocale())->toBe('fr');
    } finally {
        $this->app->instance('env', $originalEnvironment);
    }
});

test('de echte CSRF-middleware accepteert een aanvraag van dezelfde origin', function () {
    Route::middleware('web')->post(
        '/_test/localization/same-origin-csrf',
        fn () => response('CSRF_ROUTE_EXECUTED')
    );

    $originalEnvironment = $this->app->environment();

    try {
        $this->app->instance('env', 'local');

        $this
            ->withSession([
                'locale' => 'es',
                '_token' => 'expected-csrf-token',
            ])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('/_test/localization/same-origin-csrf')
            ->assertOk()
            ->assertSee('CSRF_ROUTE_EXECUTED');

        expect(App::getLocale())->toBe('es');
    } finally {
        $this->app->instance('env', $originalEnvironment);
    }
});

/*
|--------------------------------------------------------------------------
| Daadwerkelijke onderhoudsmiddleware
|--------------------------------------------------------------------------
*/

test('de onderhoudsmiddleware toont een vertaalde HTML-foutpagina', function (
    string $locale
) {
    $this->mock(MaintenanceMode::class, function ($mock) {
        $mock->shouldReceive('active')
            ->andReturnTrue();

        $mock->shouldReceive('data')
            ->andReturn([
                'status' => 503,
                'retry' => 120,
                'refresh' => 60,
            ]);
    });

    Route::middleware('web')->get(
        '/_test/localization/maintenance-html',
        fn () => response('MAINTENANCE_ROUTE_EXECUTED')
    );

    $this
        ->withUnencryptedCookie(
            ApplicationLocaleService::COOKIE_NAME,
            $locale
        )
        ->get('/_test/localization/maintenance-html')
        ->assertStatus(503)
        ->assertHeader('Retry-After', '120')
        ->assertHeader('Refresh', '60')
        ->assertSee(
            '<html lang="'.$locale.'">',
            false
        )
        ->assertSeeText(
            Lang::get('Service Unavailable', [], $locale, false)
        )
        ->assertDontSee('MAINTENANCE_ROUTE_EXECUTED');
})->with([
    'nl',
    'en',
    'de',
    'fr',
    'es',
]);

test('de onderhoudsmiddleware retourneert een vertaalde JSON-foutmelding', function (
    string $locale
) {
    $this->mock(MaintenanceMode::class, function ($mock) {
        $mock->shouldReceive('active')
            ->andReturnTrue();

        $mock->shouldReceive('data')
            ->andReturn([
                'status' => 503,
                'retry' => 120,
            ]);
    });

    Route::middleware('web')->get(
        '/_test/localization/maintenance-json',
        fn () => response('MAINTENANCE_ROUTE_EXECUTED')
    );

    $this
        ->withCredentials()
        ->withUnencryptedCookie(
            ApplicationLocaleService::COOKIE_NAME,
            $locale
        )
        ->getJson('/_test/localization/maintenance-json')
        ->assertStatus(503)
        ->assertHeader('Retry-After', '120')
        ->assertExactJson([
            'message' => Lang::get(
                'Service Unavailable',
                [],
                $locale,
                false
            ),
        ]);
})->with([
    'nl',
    'en',
    'de',
    'fr',
    'es',
]);

test('een inactieve onderhoudsmodus laat normale aanvragen door', function () {
    $this->mock(MaintenanceMode::class, function ($mock) {
        $mock->shouldReceive('active')
            ->andReturnFalse();

        $mock->shouldNotReceive('data');
    });

    Route::middleware('web')->get(
        '/_test/localization/maintenance-inactive',
        fn () => response('MAINTENANCE_ROUTE_EXECUTED')
    );

    $this
        ->withSession([
            'locale' => 'fr',
        ])
        ->get('/_test/localization/maintenance-inactive')
        ->assertOk()
        ->assertSee('MAINTENANCE_ROUTE_EXECUTED');

    expect(App::getLocale())->toBe('fr');
});

/*
|--------------------------------------------------------------------------
| Browsertaal
|--------------------------------------------------------------------------
*/

test('de browsertaal overschrijft de standaard applicatietaal niet', function () {
    $this
        ->withHeader('Accept-Language', 'de-DE,de;q=0.9,en;q=0.8')
        ->get('/_test/nonexistent-browser-language-route')
        ->assertNotFound()
        ->assertSee('<html lang="nl">', false);
});

test('de browsertaal overschrijft de opgeslagen taalvoorkeur niet', function () {
    $this
        ->withHeader('Accept-Language', 'de-DE,de;q=0.9')
        ->withUnencryptedCookie(
            ApplicationLocaleService::COOKIE_NAME,
            'es'
        )
        ->get('/_test/nonexistent-browser-language-route')
        ->assertNotFound()
        ->assertSee('<html lang="es">', false);
});
