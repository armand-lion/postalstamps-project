<?php

use App\Models\User;
use Illuminate\Support\Facades\Lang;

dataset('settings page title locales', [
    'Nederlands' => ['nl'],
    'Engels' => ['en'],
    'Duits' => ['de'],
    'Frans' => ['fr'],
    'Spaans' => ['es'],
]);

dataset('settings page title routes', [
    'uiterlijk' => [
        'appearance.edit',
        'Appearance settings',
    ],
    'profiel' => [
        'profile.edit',
        'Profile settings',
    ],
    'beveiliging' => [
        'security.edit',
        'Security settings',
    ],
    'catalogusvoorkeuren' => [
        'catalog-preferences.edit',
        'Catalogusvoorkeuren',
    ],
]);

test('de instellingenpagina heeft een vertaalde paginatitel en het juiste HTML-taalattribuut', function (
    string $locale,
    string $routeName,
    string $translationKey,
) {
    $user = User::factory()->create();

    $originalLocale = app()->getLocale();

    try {
        expect(Lang::hasForLocale($translationKey, $locale))
            ->toBeTrue();

        $expectedTitle = Lang::get(
            $translationKey,
            [],
            $locale,
            false,
        );

        expect($expectedTitle)
            ->toBeString()
            ->not->toBeEmpty();

        $response = $this->actingAs($user)
            ->withSession([
                'locale' => $locale,
                'auth.password_confirmed_at' => time(),
            ])
            ->get(route($routeName));

        $response->assertOk();

        $html = $response->getContent();

        expect($html)->toBeString();

        $titleMatches = [];

        expect(preg_match(
            '/<title\b[^>]*>(.*?)<\/title>/is',
            $html,
            $titleMatches,
        ))->toBe(1);

        $actualTitle = trim(html_entity_decode(
            $titleMatches[1],
            ENT_QUOTES | ENT_HTML5,
            'UTF-8',
        ));

        expect($actualTitle)
            ->toBe($expectedTitle.' - '.config('app.name'));

        $languageMatches = [];

        expect(preg_match(
            '/<html\b[^>]*\blang=["\']([^"\']+)["\']/i',
            $html,
            $languageMatches,
        ))->toBe(1);

        expect($languageMatches[1])
            ->toBe($locale)
            ->and(app()->getLocale())
            ->toBe($locale);
    } finally {
        app()->setLocale($originalLocale);
    }
})->with('settings page title locales')
    ->with('settings page title routes');
