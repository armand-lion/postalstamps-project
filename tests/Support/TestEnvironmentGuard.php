<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class TestEnvironmentGuard
{
    private const REQUIRED_ENVIRONMENT = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => ':memory:',
        'DB_URL' => '',
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'MAIL_MAILER' => 'array',
    ];

    /**
     * Controleer de testomgeving voordat Laravel wordt opgestart.
     */
    public static function assertSafeBeforeBootstrap(
        string $projectPath
    ): void {
        self::assertProjectPath($projectPath);

        TestExecutionGuard::assertSafeExecution();

        self::assertNoConfigurationCache($projectPath);

        self::assertRequiredEnvironment();
    }

    /**
     * Controleer of de projectmap geldig is.
     */
    public static function assertProjectPath(
        string $projectPath
    ): void {
        if (
            $projectPath === ''
            || ! is_dir($projectPath)
            || ! is_file($projectPath.'/artisan')
            || ! is_file($projectPath.'/bootstrap/app.php')
            || ! is_file($projectPath.'/composer.json')
        ) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige Laravel-projectmap.'
            );
        }
    }

    /**
     * Blokkeer iedere aanwezige configuratiecache.
     */
    public static function assertNoConfigurationCache(
        string $projectPath
    ): void {
        $defaultCachePath = rtrim($projectPath, '/')
            .'/bootstrap/cache/config.php';

        self::assertCachePathAbsent($defaultCachePath);

        self::assertCachePathAbsent(
            rtrim($projectPath, '/').'/.laravel/cache/config.php'
        );

        foreach (self::environmentValues('APP_CONFIG_CACHE') as $value) {
            if ($value === '') {
                throw new RuntimeException(
                    'Testbeveiliging: APP_CONFIG_CACHE is leeg ingesteld.'
                );
            }

            $cachePath = str_starts_with($value, '/')
                ? $value
                : rtrim($projectPath, '/').'/'.$value;

            self::assertCachePathAbsent($cachePath);

            throw new RuntimeException(
                'Testbeveiliging: een afwijkend configuratiecachepad '
                .'is tijdens tests niet toegestaan.'
            );
        }
    }

    /**
     * Controleer een afzonderlijk configuratiecachepad.
     */
    private static function assertCachePathAbsent(
        string $path
    ): void {
        clearstatcache(true, $path);

        if (is_link($path)) {
            throw new RuntimeException(
                'Testbeveiliging: symbolische link naar '
                .'configuratiecache aangetroffen.'
            );
        }

        if (file_exists($path)) {
            throw new RuntimeException(
                'Testbeveiliging: configuratiecache aanwezig. '
                .'De testuitvoering is geblokkeerd.'
            );
        }
    }

    /**
     * Controleer alle verplichte omgevingsvariabelen.
     */
    public static function assertRequiredEnvironment(): void
    {
        foreach (self::REQUIRED_ENVIRONMENT as $name => $expected) {
            self::assertEnvironmentValue($name, $expected);
        }
    }

    /**
     * Controleer één omgevingsvariabele in alle beschikbare bronnen.
     */
    public static function assertEnvironmentValue(
        string $name,
        string $expected
    ): void {
        $values = self::environmentValues($name);

        if ($values === []) {
            throw new RuntimeException(
                'Testbeveiliging: verplichte omgevingsvariabele '
                .$name.' ontbreekt.'
            );
        }

        foreach ($values as $value) {
            if ($value !== $expected) {
                throw new RuntimeException(
                    'Testbeveiliging: onveilige waarde voor '
                    .$name.'. De testuitvoering is geblokkeerd.'
                );
            }
        }
    }

    /**
     * Lees omgevingsvariabelen uit alle relevante PHP-bronnen.
     *
     * @return list<string>
     */
    private static function environmentValues(
        string $name
    ): array {
        $values = [];

        $processValue = getenv($name);

        if ($processValue !== false) {
            $values[] = $processValue;
        }

        if (array_key_exists($name, $_ENV)) {
            if (! is_string($_ENV[$name])) {
                throw new RuntimeException(
                    'Testbeveiliging: ongeldig type voor '.$name.'.'
                );
            }

            $values[] = $_ENV[$name];
        }

        if (array_key_exists($name, $_SERVER)) {
            if (! is_string($_SERVER[$name])) {
                throw new RuntimeException(
                    'Testbeveiliging: ongeldig type voor '.$name.'.'
                );
            }

            $values[] = $_SERVER[$name];
        }

        return array_values(array_unique($values));
    }

    /**
     * Controleer of MariaDB-integratietests expliciet zijn toegestaan.
     */
    public static function mariaDbTestsEnabled(): bool
    {
        $values = self::environmentValues('RUN_MARIADB_TESTS');

        if ($values === []) {
            return false;
        }

        if (count($values) !== 1) {
            throw new RuntimeException(
                'Testbeveiliging: tegenstrijdige waarden voor '
                .'RUN_MARIADB_TESTS.'
            );
        }

        return match ($values[0]) {
            '', '0' => false,
            '1' => true,
            default => throw new RuntimeException(
                'Testbeveiliging: ongeldige waarde voor '
                .'RUN_MARIADB_TESTS.'
            ),
        };
    }
}
