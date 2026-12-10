<?php

use App\Models\Stamp;
use App\Services\ApplicationLocaleService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;

dataset('json error locales', [
    'Nederlands' => ['nl'],
    'Engels' => ['en'],
    'Duits' => ['de'],
    'Frans' => ['fr'],
    'Spaans' => ['es'],
]);

dataset('json error statuses', [
    '401 Unauthorized' => [401, 'Unauthorized'],
    '402 Payment Required' => [402, 'Payment Required'],
    '403 Forbidden' => [403, 'Forbidden'],
    '404 Not Found' => [404, 'Not Found'],
    '419 Page Expired' => [419, 'Page Expired'],
    '422 Unprocessable Content' => [422, 'Unprocessable Content'],
    '429 Too Many Requests' => [429, 'Too Many Requests'],
    '500 Server Error' => [500, 'Server Error'],
    '503 Service Unavailable' => [503, 'Service Unavailable'],
]);

beforeEach(function () {
    $this->originalJsonErrorLocale = App::getLocale();

    config([
        'app.debug' => false,
        'app.default_locale' => 'nl',
    ]);
});

afterEach(function () {
    App::setLocale($this->originalJsonErrorLocale);
});

test('een algemene JSON-foutmelding wordt veilig vertaald', function (
    string $locale,
    int $statusCode,
    string $translationKey
) {
    $technicalMessage = 'INTERNAL_JSON_ERROR_TEST_MARKER';

    Route::middleware('web')->get(
        '/_test/localization/json-error/'.$statusCode,
        function () use ($statusCode, $technicalMessage) {
            abort($statusCode, $technicalMessage);
        }
    );

    expect(
        Lang::hasForLocale($translationKey, $locale)
    )->toBeTrue();

    $expectedMessage = Lang::get(
        $translationKey,
        [],
        $locale,
        false
    );

    $response = $this
        ->withUnencryptedCookie(
            ApplicationLocaleService::COOKIE_NAME,
            $locale
        )
        ->withSession([
            'locale' => $locale,
        ])
        ->getJson(
            '/_test/localization/json-error/'.$statusCode
        );

    $response
        ->assertStatus($statusCode)
        ->assertExactJson([
            'message' => $expectedMessage,
        ])
        ->assertDontSee($technicalMessage);

    expect(
        $response->headers->get('Content-Type')
    )->toStartWith('application/json');

    expect(App::getLocale())->toBe($locale);
})->with('json error locales')
    ->with('json error statuses');

test('een onverwachte exception toont geen technische informatie in JSON', function (
    string $locale
) {
    Route::middleware('web')->get(
        '/_test/localization/json-runtime-error',
        function () {
            throw new RuntimeException(
                'INTERNAL_RUNTIME_ERROR_TEST_MARKER'
            );
        }
    );

    $response = $this
        ->withSession([
            'locale' => $locale,
        ])
        ->getJson(
            '/_test/localization/json-runtime-error'
        );

    $response
        ->assertStatus(500)
        ->assertExactJson([
            'message' => Lang::get(
                'Server Error',
                [],
                $locale,
                false
            ),
        ])
        ->assertDontSee(
            'INTERNAL_RUNTIME_ERROR_TEST_MARKER'
        )
        ->assertDontSee('RuntimeException')
        ->assertDontSee('"trace"', false)
        ->assertDontSee('"file"', false);
})->with('json error locales');

test('een authenticatie-exception geeft een vertaalde JSON-melding', function (
    string $locale
) {
    Route::middleware('web')->get(
        '/_test/localization/json-authentication-error',
        function () {
            throw new AuthenticationException;
        }
    );

    $this
        ->withSession([
            'locale' => $locale,
        ])
        ->getJson(
            '/_test/localization/json-authentication-error'
        )
        ->assertUnauthorized()
        ->assertExactJson([
            'message' => Lang::get(
                'Unauthorized',
                [],
                $locale,
                false
            ),
        ]);
})->with('json error locales');

test('een bestaande autorisatiemelding blijft behouden en wordt vertaald', function (
    string $locale
) {
    $translationKey = 'Je hebt geen toestemming om deze pagina te bekijken.';

    Route::middleware('web')->get(
        '/_test/localization/json-authorization-error',
        function () use ($translationKey) {
            abort(
                403,
                Lang::get(
                    $translationKey,
                    [],
                    'nl',
                    false
                )
            );
        }
    );

    $this
        ->withSession([
            'locale' => $locale,
        ])
        ->getJson(
            '/_test/localization/json-authorization-error'
        )
        ->assertForbidden()
        ->assertExactJson([
            'message' => Lang::get(
                $translationKey,
                [],
                $locale,
                false
            ),
        ]);
})->with('json error locales');

test('JSON-validatiefouten behouden hun oorspronkelijke vertaalde structuur', function (
    string $locale
) {
    Route::middleware('web')->post(
        '/_test/localization/json-validation-error',
        function (Request $request) {
            $request->validate([
                'name' => ['required'],
            ]);

            return response()->json([
                'success' => true,
            ]);
        }
    );

    $expectedAttribute = Lang::get(
        'validation.attributes.name',
        [],
        $locale,
        false
    );

    if ($expectedAttribute === 'validation.attributes.name') {
        $expectedAttribute = 'name';
    }

    $expectedMessage = Lang::get(
        'validation.required',
        [
            'attribute' => $expectedAttribute,
        ],
        $locale,
        false
    );

    $response = $this
        ->withSession([
            'locale' => $locale,
        ])
        ->postJson(
            '/_test/localization/json-validation-error',
            []
        );

    $response
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name'])
        ->assertExactJson([
            'message' => $expectedMessage,
            'errors' => [
                'name' => [
                    $expectedMessage,
                ],
            ],
        ]);
})->with('json error locales');

test('een ontbrekend model toont geen interne modelinformatie in JSON', function (
    string $locale
) {
    Route::middleware('web')->get(
        '/_test/localization/json-missing-stamp/{stamp}',
        function (Stamp $stamp) {
            return response()->json([
                'id' => $stamp->id,
            ]);
        }
    );

    $response = $this
        ->withSession([
            'locale' => $locale,
        ])
        ->getJson(
            '/_test/localization/json-missing-stamp/2147483647'
        );

    $response
        ->assertNotFound()
        ->assertExactJson([
            'message' => Lang::get(
                'Not Found',
                [],
                $locale,
                false
            ),
        ])
        ->assertDontSee('No query results')
        ->assertDontSee('2147483647')
        ->assertDontSee(Stamp::class);
})->with('json error locales');

test('een vertaalde JSON-fout behoudt de Retry-After-header', function (
    int $statusCode,
    string $translationKey
) {
    Route::middleware('web')->get(
        '/_test/localization/json-retry-after',
        function () use ($statusCode) {
            abort(
                $statusCode,
                'INTERNAL_RETRY_ERROR',
                [
                    'Retry-After' => '120',
                ]
            );
        }
    );

    $this
        ->withSession([
            'locale' => 'de',
        ])
        ->getJson(
            '/_test/localization/json-retry-after'
        )
        ->assertStatus($statusCode)
        ->assertHeader('Retry-After', '120')
        ->assertExactJson([
            'message' => Lang::get(
                $translationKey,
                [],
                'de',
                false
            ),
        ]);
})->with([
    '429 Too Many Requests' => [
        429,
        'Too Many Requests',
    ],
    '503 Service Unavailable' => [
        503,
        'Service Unavailable',
    ],
]);

test('een vertaalde 401-fout behoudt de WWW-Authenticate-header', function () {
    Route::middleware('web')->get(
        '/_test/localization/json-authenticate-header',
        function () {
            abort(
                401,
                'INTERNAL_AUTHENTICATION_ERROR',
                [
                    'WWW-Authenticate' => 'Bearer realm="test"',
                ]
            );
        }
    );

    $this
        ->withSession([
            'locale' => 'fr',
        ])
        ->getJson(
            '/_test/localization/json-authenticate-header'
        )
        ->assertUnauthorized()
        ->assertHeader(
            'WWW-Authenticate',
            'Bearer realm="test"'
        )
        ->assertExactJson([
            'message' => Lang::get(
                'Unauthorized',
                [],
                'fr',
                false
            ),
        ]);
});

test('een expliciete JSON-foutresponse blijft volledig ongewijzigd', function () {
    Route::middleware('web')->get(
        '/_test/localization/json-explicit-response',
        function () {
            return response()->json([
                'message' => 'EXPLICIT_APPLICATION_MESSAGE',
                'code' => 'CUSTOM_APPLICATION_CODE',
            ], 422, [
                'X-Application-Test' => 'preserved',
            ]);
        }
    );

    $this
        ->withSession([
            'locale' => 'es',
        ])
        ->getJson(
            '/_test/localization/json-explicit-response'
        )
        ->assertUnprocessable()
        ->assertHeader(
            'X-Application-Test',
            'preserved'
        )
        ->assertExactJson([
            'message' => 'EXPLICIT_APPLICATION_MESSAGE',
            'code' => 'CUSTOM_APPLICATION_CODE',
        ]);
});

test('een HttpResponseException behoudt de bewust opgebouwde JSON-response', function () {
    Route::middleware('web')->get(
        '/_test/localization/json-response-exception',
        function () {
            throw new HttpResponseException(
                response()->json([
                    'message' => 'EXPLICIT_EXCEPTION_MESSAGE',
                ], 422, [
                    'X-Application-Test' => 'preserved',
                ])
            );
        }
    );

    $this
        ->withSession([
            'locale' => 'fr',
        ])
        ->getJson(
            '/_test/localization/json-response-exception'
        )
        ->assertUnprocessable()
        ->assertHeader(
            'X-Application-Test',
            'preserved'
        )
        ->assertExactJson([
            'message' => 'EXPLICIT_EXCEPTION_MESSAGE',
        ]);
});

test('de JSON-debugresponse behoudt de oorspronkelijke technische informatie', function () {
    config([
        'app.debug' => true,
    ]);

    Route::middleware('web')->get(
        '/_test/localization/json-debug-error',
        function () {
            throw new RuntimeException(
                'DEBUG_RUNTIME_ERROR_TEST_MARKER'
            );
        }
    );

    $this
        ->withSession([
            'locale' => 'de',
        ])
        ->getJson(
            '/_test/localization/json-debug-error'
        )
        ->assertStatus(500)
        ->assertJsonPath(
            'message',
            'DEBUG_RUNTIME_ERROR_TEST_MARKER'
        )
        ->assertJsonPath(
            'exception',
            RuntimeException::class
        )
        ->assertJsonStructure([
            'message',
            'exception',
            'file',
            'line',
            'trace',
        ]);
});

test('een API-fout zonder JSON Accept-header wordt toch als vertaalde JSON weergegeven', function () {
    Route::get(
        '/api/_test/localization/json-error',
        function () {
            abort(
                404,
                'INTERNAL_API_ERROR_TEST_MARKER'
            );
        }
    );

    $response = $this
        ->withUnencryptedCookie(
            ApplicationLocaleService::COOKIE_NAME,
            'es'
        )
        ->get(
            '/api/_test/localization/json-error',
            [
                'Accept' => 'text/html',
            ]
        );

    $response
        ->assertNotFound()
        ->assertExactJson([
            'message' => Lang::get(
                'Not Found',
                [],
                'es',
                false
            ),
        ])
        ->assertDontSee(
            'INTERNAL_API_ERROR_TEST_MARKER'
        );

    expect(
        $response->headers->get('Content-Type')
    )->toStartWith('application/json');
});
