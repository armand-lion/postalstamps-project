<?php

use App\Exceptions\CatalogEditionExchangeException;
use Illuminate\Support\Facades\Lang;

dataset('catalog exchange locales', [
    'Nederlands' => ['nl'],
    'Engels' => ['en'],
    'Duits' => ['de'],
    'Frans' => ['fr'],
    'Spaans' => ['es'],
]);

test('de oorspronkelijke exceptionmelding blijft Nederlands', function (
    string $locale
) {
    app()->setLocale($locale);

    $exception = new CatalogEditionExchangeException(
        'Ongeldige :field in tabblad :sheet, rij :row',
        [
            'field' => 'notes',
            'sheet' => 'Seriecataloguswaarden',
            'row' => 12,
        ]
    );

    expect($exception)
        ->toBeInstanceOf(RuntimeException::class)
        ->and($exception->getMessage())
        ->toBe('Ongeldige notes in tabblad Seriecataloguswaarden, rij 12')
        ->and(app()->getLocale())
        ->toBe($locale);
})->with('catalog exchange locales');

test('de oorspronkelijke exceptionketen blijft behouden', function (
    string $locale
) {
    app()->setLocale($locale);

    $previous = new RuntimeException(
        'Interne technische foutmelding.'
    );

    $exception = new CatalogEditionExchangeException(
        'Het Excel-bestand kan niet worden geopend.',
        previous: $previous
    );

    expect($exception->getPrevious())
        ->toBe($previous)
        ->and($exception->getMessage())
        ->toBe('Het Excel-bestand kan niet worden geopend.')
        ->and($exception->getCode())
        ->toBe(0);
})->with('catalog exchange locales');

test('de exception bewaart de vertaalkey en oorspronkelijke parameters', function () {
    $key = 'Ongeldige :field in tabblad :sheet, rij :row';

    $replacements = [
        'field' => 'notes',
        'sheet' => 'Seriecataloguswaarden',
        'row' => 12,
    ];

    $exception = new CatalogEditionExchangeException(
        $key,
        $replacements
    );

    expect($exception->translationKey)
        ->toBe($key)
        ->and($exception->replacements)
        ->toBe($replacements);
});

test('alle importexceptionkeys zijn beschikbaar in de geselecteerde taal', function (
    string $locale
) {
    $keys = [];

    $paths = [
        app_path('Imports/Exchange/CatalogEditionExchangeImporter.php'),
        app_path('Imports/Exchange/CatalogEditionExchangeValidator.php'),
        app_path('Imports/Exchange/CatalogEditionExchangePreview.php'),
    ];

    foreach ($paths as $path) {
        $source = file_get_contents($path);

        expect($source)->not->toBeFalse();

        preg_match_all(
            "/new\s+CatalogEditionExchangeException\s*\(\s*'([^']+)'/u",
            $source,
            $matches
        );

        $keys = array_merge($keys, $matches[1]);
    }

    $keys[] = 'Er is een onverwachte fout opgetreden tijdens het verwerken van het Excel-bestand. Probeer het opnieuw.';

    $keys = array_values(array_unique($keys));

    expect($keys)->toHaveCount(68);

    foreach ($keys as $key) {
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
            ->not->toBeEmpty();

        preg_match_all(
            '/:[a-z_][a-z0-9_]*/i',
            $key,
            $expectedPlaceholders
        );

        preg_match_all(
            '/:[a-z_][a-z0-9_]*/i',
            $translation,
            $actualPlaceholders
        );

        $expected = $expectedPlaceholders[0];
        $actual = $actualPlaceholders[0];

        sort($expected);
        sort($actual);

        expect($actual)->toBe($expected);

        if ($locale === 'nl') {
            expect($translation)->toBe($key);
        }
    }
})->with('catalog exchange locales');

test('een exception gebruikt de actieve taal bij het opvragen van de gebruikersmelding', function () {
    app()->setLocale('nl');

    $exception = new CatalogEditionExchangeException(
        'Er is een onverwachte fout opgetreden tijdens het verwerken van het Excel-bestand. Probeer het opnieuw.'
    );

    $expectedMessages = [
        'nl' => 'Er is een onverwachte fout opgetreden tijdens het verwerken van het Excel-bestand. Probeer het opnieuw.',
        'en' => 'An unexpected error occurred while processing the Excel file. Please try again.',
        'de' => 'Bei der Verarbeitung der Excel-Datei ist ein unerwarteter Fehler aufgetreten. Bitte versuchen Sie es erneut.',
        'fr' => 'Une erreur inattendue s’est produite lors du traitement du fichier Excel. Veuillez réessayer.',
        'es' => 'Se ha producido un error inesperado al procesar el archivo Excel. Inténtalo de nuevo.',
    ];

    foreach ($expectedMessages as $locale => $message) {
        app()->setLocale($locale);

        expect($exception->localizedMessage())
            ->toBe($message)
            ->and($exception->getMessage())
            ->toBe($expectedMessages['nl'])
            ->and(app()->getLocale())
            ->toBe($locale);
    }
});
