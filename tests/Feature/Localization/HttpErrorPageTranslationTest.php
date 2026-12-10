<?php

use App\Services\ApplicationLocaleService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;

dataset('http error page locales', [
    'Nederlands' => ['nl'],
    'Engels' => ['en'],
    'Duits' => ['de'],
    'Frans' => ['fr'],
    'Spaans' => ['es'],
]);

dataset('http error page statuses', [
    '401 Unauthorized' => [
        401,
        'Unauthorized',
        'Je moet ingelogd zijn om deze pagina te bekijken.',
    ],
    '402 Payment Required' => [
        402,
        'Payment Required',
        'Voor toegang tot deze pagina is een betaling vereist.',
    ],
    '403 Forbidden' => [
        403,
        'Forbidden',
        'Je hebt geen toestemming om deze pagina te bekijken.',
    ],
    '404 Not Found' => [
        404,
        'Not Found',
        'De pagina die je zoekt bestaat niet of is verplaatst.',
    ],
    '419 Page Expired' => [
        419,
        'Page Expired',
        'Je sessie of aanvraag is verlopen. Open de pagina opnieuw en probeer het nogmaals.',
    ],
    '429 Too Many Requests' => [
        429,
        'Too Many Requests',
        'Je hebt in korte tijd te veel verzoeken verstuurd. Probeer het later opnieuw.',
    ],
    '500 Server Error' => [
        500,
        'Server Error',
        'Er is een onverwachte fout opgetreden. Probeer het later opnieuw.',
    ],
    '503 Service Unavailable' => [
        503,
        'Service Unavailable',
        'De applicatie is tijdelijk niet beschikbaar. Probeer het later opnieuw.',
    ],
]);

test('een HTTP-foutpagina wordt volledig in de gekozen taal weergegeven', function (
    string $locale,
    int $statusCode,
    string $titleKey,
    string $descriptionKey
) {
    $originalLocale = App::getLocale();

    $technicalMessage = 'INTERNAL_ERROR_TEST_MARKER';

    config([
        'app.debug' => false,
        'app.default_locale' => 'nl',
    ]);

    Route::middleware('web')->get(
        '/_test/localization/http-error/'.$statusCode,
        function () use ($statusCode, $technicalMessage) {
            abort($statusCode, $technicalMessage);
        }
    );

    try {
        $requiredKeys = [
            $titleKey,
            $descriptionKey,
            'Terug',
            'Naar de startpagina',
            'Navigation',
        ];

        foreach ($requiredKeys as $key) {
            expect(
                Lang::hasForLocale($key, $locale)
            )->toBeTrue();

            expect(
                Lang::get($key, [], $locale, false)
            )->toBeString()->not->toBeEmpty();
        }

        $expectedTitle = Lang::get(
            $titleKey,
            [],
            $locale,
            false
        );

        $expectedDescription = Lang::get(
            $descriptionKey,
            [],
            $locale,
            false
        );

        $expectedBack = Lang::get(
            'Terug',
            [],
            $locale,
            false
        );

        $expectedHome = Lang::get(
            'Naar de startpagina',
            [],
            $locale,
            false
        );

        $expectedNavigation = Lang::get(
            'Navigation',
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
            ->get(
                '/_test/localization/http-error/'.$statusCode
            );

        $response->assertStatus($statusCode);

        expect(
            $response->headers->get('Content-Type')
        )->toStartWith('text/html');

        $response->assertSee(
            '<html lang="'.$locale.'">',
            false
        );

        $response->assertSeeText($expectedTitle);
        $response->assertSeeText($expectedDescription);
        $response->assertSeeText($expectedBack);
        $response->assertSeeText($expectedHome);

        $response->assertSee(
            'aria-label="'.e($expectedNavigation).'"',
            false
        );

        $content = $response->getContent();

        expect($content)->toBeString();

        expect(
            preg_match_all(
                '/<title>(.*?)<\/title>/s',
                $content,
                $titleMatches
            )
        )->toBe(1);

        $actualPageTitle = html_entity_decode(
            trim($titleMatches[1][0]),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        expect($actualPageTitle)->toBe(
            $statusCode.' — '.
            $expectedTitle.' - '.
            config('app.name')
        );

        expect(
            preg_match_all(
                '/<p class="error-code">\s*(\d+)\s*<\/p>/s',
                $content,
                $codeMatches
            )
        )->toBe(1);

        expect(
            (int) $codeMatches[1][0]
        )->toBe($statusCode);

        expect(
            preg_match_all(
                '/<h1 id="error-title" class="error-title">\s*(.*?)\s*<\/h1>/s',
                $content,
                $headingMatches
            )
        )->toBe(1);

        $actualHeading = html_entity_decode(
            trim($headingMatches[1][0]),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        expect($actualHeading)->toBe($expectedTitle);

        $response->assertDontSee($technicalMessage);

        expect(App::getLocale())->toBe($locale);
    } finally {
        App::setLocale($originalLocale);
    }
})->with('http error page locales')
    ->with('http error page statuses');
