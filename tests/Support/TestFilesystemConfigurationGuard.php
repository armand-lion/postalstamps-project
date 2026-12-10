<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Config\Repository;
use Monolog\Handler\NullHandler;
use RuntimeException;

final class TestFilesystemConfigurationGuard
{
    private const REQUIRED_LOCAL_DISKS = [
        'local' => 'app/private',
        'personal-images' => 'app/private/personal-images',
        'public' => 'app/public',
    ];

    private const REQUIRED_STORAGE_PATHS = [
        'timestamp-correction.storage_path' => 'app/private/timestamp-correction',
        'cache.stores.file.path' => 'framework/cache/data',
        'cache.stores.file.lock_path' => 'framework/cache/data',
        'session.files' => 'framework/sessions',
        'view.compiled' => 'framework/views',
    ];

    private const ALLOWED_LOG_CHANNEL_KEYS = [
        'single' => [
            'driver',
            'path',
            'level',
            'replace_placeholders',
        ],
        'daily' => [
            'driver',
            'path',
            'level',
            'max_files',
            'replace_placeholders',
        ],
        'stack' => [
            'driver',
            'channels',
            'ignore_exceptions',
        ],
        'null' => [
            'driver',
            'handler',
        ],
        'emergency' => [
            'path',
        ],
    ];

    private const ALLOWED_LOG_LEVELS = [
        'debug',
        'info',
        'notice',
        'warning',
        'error',
        'critical',
        'alert',
        'emergency',
    ];

    /**
     * Controleer de effectieve opslagconfiguratie.
     */
    public static function assertSafeConfiguration(
        Repository $configuration,
        TestStorageGuard $storage,
        bool $requireExcelConfiguration = true
    ): void {
        $storage->assertSafeStorageRoot();

        self::assertSafeFilesystemDisks(
            $configuration,
            $storage
        );

        self::assertSafeStoragePaths(
            $configuration,
            $storage
        );

        if (
            $requireExcelConfiguration
            || $configuration->has('excel')
        ) {
            self::assertSafeExcelConfiguration(
                $configuration,
                $storage
            );
        }

        self::assertSafeLoggingConfiguration(
            $configuration,
            $storage
        );
    }

    /**
     * Controleer de standaarddisk en alle geconfigureerde disks.
     */
    private static function assertSafeFilesystemDisks(
        Repository $configuration,
        TestStorageGuard $storage
    ): void {
        if ($configuration->get('filesystems.default') !== 'local') {
            throw new RuntimeException(
                'Testbeveiliging: onveilige standaarddisk.'
            );
        }

        $disks = $configuration->get('filesystems.disks');

        if (! is_array($disks)) {
            throw new RuntimeException(
                'Testbeveiliging: opslagdisks ontbreken.'
            );
        }

        foreach (
            self::REQUIRED_LOCAL_DISKS as $name => $relativePath
        ) {
            $disk = $disks[$name] ?? null;

            if (
                ! is_array($disk)
                || ($disk['driver'] ?? null) !== 'local'
                || ($disk['root'] ?? null)
                    !== $storage->path($relativePath)
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: onveilige opslagdisk '
                    .$name.'.'
                );
            }
        }

        foreach ($disks as $name => $disk) {
            if (
                ! is_string($name)
                || ! preg_match('/\A[A-Za-z0-9_-]+\z/', $name)
                || ! is_array($disk)
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: ongeldige opslagdisk.'
                );
            }

            $driver = $disk['driver'] ?? null;

            if ($driver === 's3' && $name === 's3') {
                // De standaard externe disk is niet beschikbaar
                // binnen de gecontroleerde testconfiguratie.
                unset($disks[$name]);

                continue;
            }

            if ($driver !== 'local') {
                throw new RuntimeException(
                    'Testbeveiliging: niet-ondersteunde '
                    .'opslagdriver voor '.$name.'.'
                );
            }

            $root = $disk['root'] ?? null;

            if (! is_string($root) || $root === '') {
                throw new RuntimeException(
                    'Testbeveiliging: opslagpad ontbreekt.'
                );
            }

            $storage->assertPathWithinStorage($root);

            if (! is_dir($root)) {
                throw new RuntimeException(
                    'Testbeveiliging: opslagmap ontbreekt.'
                );
            }

            if (
                array_key_exists('adapter', $disk)
                || array_key_exists('disk', $disk)
                || array_key_exists('prefix', $disk)
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: afwijkende '
                    .'opslagadapterconfiguratie.'
                );
            }
        }

        $configuration->set('filesystems.disks', $disks);

        // Geen wijzigingen aan publieke opslaglinks toestaan.
        $configuration->set('filesystems.links', []);
    }

    /**
     * Controleer de aanvullende lokale opslaglocaties.
     */
    private static function assertSafeStoragePaths(
        Repository $configuration,
        TestStorageGuard $storage
    ): void {
        foreach (
            self::REQUIRED_STORAGE_PATHS as $key => $relativePath
        ) {
            $expected = $storage->path($relativePath);

            if ($configuration->get($key) !== $expected) {
                throw new RuntimeException(
                    'Testbeveiliging: onveilig opslagpad '
                    .'voor '.$key.'.'
                );
            }

            $storage->assertPathWithinStorage($expected);

            if (! is_dir($expected)) {
                throw new RuntimeException(
                    'Testbeveiliging: opslagmap ontbreekt '
                    .'voor '.$key.'.'
                );
            }
        }
    }

    /**
     * Sta uitsluitend lokale tijdelijke Excel-opslag toe.
     */
    private static function assertSafeExcelConfiguration(
        Repository $configuration,
        TestStorageGuard $storage
    ): void {
        $temporaryFiles = $configuration->get(
            'excel.temporary_files'
        );

        if (! is_array($temporaryFiles)) {
            throw new RuntimeException(
                'Testbeveiliging: tijdelijke '
                .'Excel-configuratie ontbreekt.'
            );
        }

        $expectedPath = $storage->path(
            'framework/cache/laravel-excel'
        );

        if (
            ($temporaryFiles['local_path'] ?? null)
            !== $expectedPath
        ) {
            throw new RuntimeException(
                'Testbeveiliging: onveilig tijdelijk Excel-pad.'
            );
        }

        $storage->assertPathWithinStorage($expectedPath);

        if (! is_dir($expectedPath)) {
            throw new RuntimeException(
                'Testbeveiliging: tijdelijke Excel-map ontbreekt.'
            );
        }

        if (
            ! array_key_exists('remote_disk', $temporaryFiles)
            || $temporaryFiles['remote_disk'] !== null
            || ($temporaryFiles['remote_prefix'] ?? null) !== null
        ) {
            throw new RuntimeException(
                'Testbeveiliging: externe tijdelijke '
                .'Excel-opslag is niet toegestaan.'
            );
        }

        if (
            ($temporaryFiles['force_resync_remote'] ?? null)
            !== null
            && $temporaryFiles['force_resync_remote'] !== false
        ) {
            throw new RuntimeException(
                'Testbeveiliging: externe Excel-synchronisatie '
                .'is niet toegestaan.'
            );
        }

        $permissions = $temporaryFiles['local_permissions'] ?? [];

        if (
            ! is_array($permissions)
            || array_diff(
                array_keys($permissions),
                ['dir', 'file']
            ) !== []
        ) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige Excel-bestandsrechten.'
            );
        }

        foreach (
            ['dir' => 0700, 'file' => 0600] as $key => $expected
        ) {
            if (
                array_key_exists($key, $permissions)
                && $permissions[$key] !== $expected
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: onveilige Excel-bestandsrechten.'
                );
            }
        }

        if (
            $configuration->get('excel.cache.driver')
            !== 'memory'
        ) {
            throw new RuntimeException(
                'Testbeveiliging: Excel moet uitsluitend '
                .'geheugencaching gebruiken.'
            );
        }

        if (
            $configuration->get(
                'excel.cache.illuminate.store'
            ) !== null
        ) {
            throw new RuntimeException(
                'Testbeveiliging: afwijkende Excel-cachestore.'
            );
        }

        $configuration->set(
            'excel.temporary_files.local_permissions',
            [
                'dir' => 0700,
                'file' => 0600,
            ]
        );
    }

    /**
     * Controleer logging voordat de applicatieproviders starten.
     */
    private static function assertSafeLoggingConfiguration(
        Repository $configuration,
        TestStorageGuard $storage
    ): void {
        $channels = $configuration->get('logging.channels');

        if (! is_array($channels)) {
            throw new RuntimeException(
                'Testbeveiliging: loggingconfiguratie ontbreekt.'
            );
        }

        if ($configuration->get('logging.default') !== 'single') {
            throw new RuntimeException(
                'Testbeveiliging: onverwacht standaardlogkanaal.'
            );
        }

        $deprecations = $configuration->get(
            'logging.deprecations'
        );

        if (
            ! is_array($deprecations)
            || array_diff(
                array_keys($deprecations),
                ['channel', 'trace']
            ) !== []
            || ($deprecations['channel'] ?? null) !== 'null'
            || ($deprecations['trace'] ?? null) !== false
        ) {
            throw new RuntimeException(
                'Testbeveiliging: onveilige deprecation-logging.'
            );
        }

        $safeChannels = [];

        foreach (
            self::ALLOWED_LOG_CHANNEL_KEYS as $name => $allowedKeys
        ) {
            $channel = $channels[$name] ?? null;

            if (! is_array($channel)) {
                throw new RuntimeException(
                    'Testbeveiliging: vereist logkanaal ontbreekt: '
                    .$name.'.'
                );
            }

            self::assertAllowedLogChannelKeys(
                $name,
                $channel,
                $allowedKeys
            );

            if (
                in_array(
                    $name,
                    ['single', 'daily', 'emergency'],
                    true
                )
            ) {
                self::assertSafeLocalLogChannel(
                    $name,
                    $channel,
                    $storage
                );
            }

            if ($name === 'null') {
                if (
                    ($channel['driver'] ?? null) !== 'monolog'
                    || ($channel['handler'] ?? null)
                        !== NullHandler::class
                ) {
                    throw new RuntimeException(
                        'Testbeveiliging: onveilig null-logkanaal.'
                    );
                }
            }

            if ($name === 'stack') {
                if (
                    ($channel['driver'] ?? null) !== 'stack'
                    || ($channel['channels'] ?? null) !== ['single']
                    || ($channel['ignore_exceptions'] ?? null)
                        !== false
                ) {
                    throw new RuntimeException(
                        'Testbeveiliging: onveilige loggingstack.'
                    );
                }
            }

            $safeChannels[$name] = $channel;
        }

        // Externe en niet-ondersteunde logkanalen worden
        // uitsluitend uit de effectieve testconfiguratie verwijderd.
        $configuration->set(
            'logging.channels',
            $safeChannels
        );
    }

    /**
     * Weiger onbekende configuratiesleutels en aangepaste handlers.
     */
    private static function assertAllowedLogChannelKeys(
        string $name,
        array $channel,
        array $allowedKeys
    ): void {
        if (
            array_diff(
                array_keys($channel),
                $allowedKeys
            ) !== []
        ) {
            throw new RuntimeException(
                'Testbeveiliging: niet-toegestane '
                .'loggingconfiguratie voor '.$name.'.'
            );
        }
    }

    /**
     * Controleer uitsluitend lokale bestandslogging.
     */
    private static function assertSafeLocalLogChannel(
        string $name,
        array $channel,
        TestStorageGuard $storage
    ): void {
        $expectedPath = $storage->path('logs/laravel.log');

        if (($channel['path'] ?? null) !== $expectedPath) {
            throw new RuntimeException(
                'Testbeveiliging: onveilig logpad '
                .'voor '.$name.'.'
            );
        }

        $storage->assertPathWithinStorage($expectedPath);

        if ($name === 'emergency') {
            return;
        }

        if (($channel['driver'] ?? null) !== $name) {
            throw new RuntimeException(
                'Testbeveiliging: afwijkende loggingdriver.'
            );
        }

        if (! in_array(
            $channel['level'] ?? null,
            self::ALLOWED_LOG_LEVELS,
            true
        )) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldig loggingniveau.'
            );
        }

        if (
            ($channel['replace_placeholders'] ?? null)
            !== true
        ) {
            throw new RuntimeException(
                'Testbeveiliging: afwijkende logginginstelling.'
            );
        }

        if ($name === 'daily') {
            $maxFiles = $channel['max_files'] ?? null;

            if (
                ! is_int($maxFiles)
                && ! (
                    is_string($maxFiles)
                    && preg_match('/\A[0-9]{1,3}\z/', $maxFiles)
                )
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: ongeldige logretentie.'
                );
            }

            if ((int) $maxFiles < 1 || (int) $maxFiles > 365) {
                throw new RuntimeException(
                    'Testbeveiliging: onveilige logretentie.'
                );
            }
        }
    }
}
