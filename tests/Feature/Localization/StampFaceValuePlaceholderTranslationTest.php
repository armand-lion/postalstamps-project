<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Lang;

dataset('stamp face value placeholder translations', [
    'Nederlands' => [
        'nl',
        'Bijv. 5, 7½, 12½, 1½ of A',
    ],
    'Engels' => [
        'en',
        'E.g. 5, 7½, 12½, 1½ or A',
    ],
    'Duits' => [
        'de',
        'Z. B. 5, 7½, 12½, 1½ oder A',
    ],
    'Frans' => [
        'fr',
        'Par ex. 5, 7½, 12½, 1½ ou A',
    ],
    'Spaans' => [
        'es',
        'P. ej., 5, 7½, 12½, 1½ o A',
    ],
]);

dataset('stamp face value placeholder templates', [
    'postzegel aanmaken' => [
        'backend/stamps/create.blade.php',
    ],
    'postzegel bewerken' => [
        'backend/stamps/edit.blade.php',
    ],
    'postzegels bulkbewerken' => [
        'backend/stamps/bulk-edit/edit.blade.php',
    ],
]);

test('het voorbeeld voor de nominale waarde is beschikbaar in iedere ondersteunde taal', function (
    string $locale,
    string $expected
) {
    $key = 'Bijv. 5, 7½, 12½, 1½ of A';

    expect(Lang::hasForLocale($key, $locale))->toBeTrue()
        ->and(Lang::get($key, [], $locale, false))->toBe($expected);
})->with('stamp face value placeholder translations');

test('het voorbeeld voor de nominale waarde wordt in ieder formulier correct vertaald', function (
    string $locale,
    string $expected,
    string $template
) {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        $source = file_get_contents(
            resource_path('views/'.$template)
        );

        expect($source)->toBeString();

        $pattern = '/placeholder="\{\{\s*__\(\s*\'Bijv\. 5, 7½, 12½, 1½ of A\'\s*\)\s*\}\}"/u';

        $matches = [];

        expect(preg_match_all($pattern, $source, $matches))
            ->toBe(1);

        expect($source)->not->toContain(
            'placeholder="Bijv. 5, 7½, 12½, 1½ of A"'
        );

        $rendered = Blade::render($matches[0][0]);

        expect($rendered)
            ->toBe('placeholder="'.e($expected).'"');

        expect(app()->getLocale())->toBe($locale);
    } finally {
        app()->setLocale($originalLocale);
    }
})->with('stamp face value placeholder translations')
    ->with('stamp face value placeholder templates');
