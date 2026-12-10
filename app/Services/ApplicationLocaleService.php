<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

class ApplicationLocaleService
{
    public const SUPPORTED_LOCALES = [
        'nl',
        'en',
        'de',
        'fr',
        'es',
    ];

    public const COOKIE_NAME = 'preferred_locale';

    public const COOKIE_LIFETIME = 525600;

    public function isSupported(mixed $locale): bool
    {
        return is_string($locale)
            && in_array($locale, self::SUPPORTED_LOCALES, true);
    }

    public function resolve(Request $request): string
    {
        $candidates = [
            $request->hasSession()
                ? $request->session()->get('locale')
                : null,
            $request->cookies->all()[self::COOKIE_NAME] ?? null,
            config('app.default_locale'),
            config('app.fallback_locale'),
            'nl',
        ];

        foreach ($candidates as $locale) {
            if ($this->isSupported($locale)) {
                return $locale;
            }
        }

        return 'nl';
    }

    public function apply(Request $request): string
    {
        $locale = $this->resolve($request);

        App::setLocale($locale);

        return $locale;
    }
}
