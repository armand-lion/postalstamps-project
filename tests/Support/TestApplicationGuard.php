<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use ReflectionProperty;
use RuntimeException;

final class TestApplicationGuard
{
    private const REQUIRED_CONFIGURATION = [
        'app.env' => 'testing',
        'app.timezone' => 'UTC',
        'database.default' => 'sqlite',
        'cache.default' => 'array',
        'session.driver' => 'array',
        'queue.default' => 'sync',
        'mail.default' => 'array',
        'filesystems.default' => 'local',
    ];

    private const REQUIRED_LOCAL_DISKS = [
        'local' => 'app/private',
        'personal-images' => 'app/private/personal-images',
        'public' => 'app/public',
    ];

    private static ?TestStorageGuard $storageGuard = null;

    /**
     * Bereid de applicatie voor voordat Laravel
     * de bootstrapprocedure uitvoert.
     */
    public static function prepare(Application $app): void
    {
        if ($app->hasBeenBootstrapped()) {
            throw new RuntimeException(
                'Testbeveiliging: de applicatie is al opgestart.'
            );
        }

        self::assertSafeBeforeEnvironmentLoading($app);

        $app->loadEnvironmentFrom('.env.testing');

        $storage = self::storageGuard();

        $app->useStoragePath($storage->storageRoot());

        self::registerGuardedDatabaseServices($app);

        $app->beforeBootstrapping(
            LoadEnvironmentVariables::class,
            static function (Application $app): void {
                self::assertSafeBeforeEnvironmentLoading($app);

                self::assertSelectedTestingEnvironmentFile($app);
            }
        );

        $app->afterBootstrapping(
            LoadEnvironmentVariables::class,
            static function (Application $app): void {
                self::assertSafeAfterEnvironmentLoading($app);
            }
        );

        $app->beforeBootstrapping(
            LoadConfiguration::class,
            static function (Application $app): void {
                self::assertSafeAfterEnvironmentLoading($app);

                self::assertNoStaticConfiguration();
            }
        );

        $app->afterBootstrapping(
            LoadConfiguration::class,
            static function (Application $app): void {
                self::assertSafeEffectiveConfiguration(
                    $app,
                    requireExcelConfiguration: false
                );
            }
        );

        $app->afterBootstrapping(
            RegisterProviders::class,
            static function (Application $app): void {
                self::assertSafeEffectiveConfiguration($app);

                self::assertGuardedDatabaseServices($app);
            }
        );

        $app->afterBootstrapping(
            BootProviders::class,
            static function (Application $app): void {
                self::assertSafeEffectiveConfiguration($app);

                self::assertGuardedDatabaseServices(
                    $app,
                    true
                );
            }
        );
    }

    /**
     * Registreer de beveiligde databasefactory en manager
     * voordat Laravel zijn serviceproviders registreert.
     */
    private static function registerGuardedDatabaseServices(
        Application $app
    ): void {
        foreach (['db.factory', 'db'] as $binding) {
            if ($app->resolved($binding)) {
                throw new RuntimeException(
                    'Testbeveiliging: databaseservice is '
                    .'voortijdig beschikbaar gemaakt.'
                );
            }
        }

        $app->extend(
            'db.factory',
            static function (
                mixed $factory,
                Application $app
            ): GuardedConnectionFactory {
                if ($factory instanceof GuardedConnectionFactory) {
                    return $factory;
                }

                if (
                    ! $factory instanceof ConnectionFactory
                    || get_class($factory) !== ConnectionFactory::class
                ) {
                    throw new RuntimeException(
                        'Testbeveiliging: onverwachte '
                        .'databasefactory aangetroffen.'
                    );
                }

                return new GuardedConnectionFactory($app);
            }
        );

        $app->extend(
            'db',
            static function (
                mixed $manager,
                Application $app
            ): GuardedDatabaseManager {
                if ($manager instanceof GuardedDatabaseManager) {
                    return $manager;
                }

                if (
                    ! $manager instanceof DatabaseManager
                    || get_class($manager) !== DatabaseManager::class
                ) {
                    throw new RuntimeException(
                        'Testbeveiliging: onverwachte '
                        .'databasemanager aangetroffen.'
                    );
                }

                if ($manager->getConnections() !== []) {
                    throw new RuntimeException(
                        'Testbeveiliging: de oorspronkelijke '
                        .'databasemanager bevat al verbindingen.'
                    );
                }

                $factory = $app->make('db.factory');

                if (! $factory instanceof GuardedConnectionFactory) {
                    throw new RuntimeException(
                        'Testbeveiliging: beveiligde '
                        .'databasefactory ontbreekt.'
                    );
                }

                return new GuardedDatabaseManager(
                    $app,
                    $factory
                );
            }
        );
    }

    /**
     * Controleer dat Laravel daadwerkelijk de beveiligde
     * databasefactory en databasemanager gebruikt.
     */
    public static function assertGuardedDatabaseServices(
        Application $app,
        bool $checkEloquent = false
    ): void {
        if (
            ! $app->bound('db.factory')
            || ! $app->bound('db')
        ) {
            throw new RuntimeException(
                'Testbeveiliging: vereiste databaseservices '
                .'zijn niet geregistreerd.'
            );
        }

        $factory = $app->make('db.factory');

        if (! $factory instanceof GuardedConnectionFactory) {
            throw new RuntimeException(
                'Testbeveiliging: onbeveiligde '
                .'databasefactory aangetroffen.'
            );
        }

        $manager = $app->make('db');

        if (! $manager instanceof GuardedDatabaseManager) {
            throw new RuntimeException(
                'Testbeveiliging: onbeveiligde '
                .'databasemanager aangetroffen.'
            );
        }

        if ($manager->getDefaultConnection() !== 'sqlite') {
            throw new RuntimeException(
                'Testbeveiliging: de standaardverbinding '
                .'is niet SQLite.'
            );
        }

        if (
            $checkEloquent
            && Model::getConnectionResolver() !== $manager
        ) {
            throw new RuntimeException(
                'Testbeveiliging: Eloquent gebruikt niet '
                .'de beveiligde databasemanager.'
            );
        }
    }

    /**
     * Geef de geïsoleerde opslagomgeving van het
     * huidige testproces terug.
     */
    public static function storageGuard(): TestStorageGuard
    {
        if (self::$storageGuard === null) {
            $storage = new TestStorageGuard;

            $storage->registerShutdownCleanup();

            $storage->createIsolatedStorage();

            self::$storageGuard = $storage;
        }

        self::$storageGuard->assertSafeStorageRoot();

        return self::$storageGuard;
    }

    /**
     * Controleer de uitgangssituatie voordat Laravel
     * een omgevingsbestand kan inladen.
     */
    public static function assertSafeBeforeEnvironmentLoading(
        Application $app
    ): void {
        TestEnvironmentGuard::assertSafeBeforeBootstrap(
            $app->basePath()
        );

        TestEnvironmentGuard::mariaDbTestsEnabled();

        self::assertNoEnvironmentArgument();

        self::assertSafeEnvironmentPath($app);

        self::assertTestingEnvironmentFileExists($app);

        self::assertNoAlternativeTestingEnvironmentFile($app);

        self::assertNoStaticConfiguration();

        self::assertNoConfigurationCache($app);
    }

    /**
     * Controleer de werkelijk ingeladen testomgeving.
     */
    public static function assertSafeAfterEnvironmentLoading(
        Application $app
    ): void {
        self::assertSafeBeforeEnvironmentLoading($app);

        self::assertSelectedTestingEnvironmentFile($app);

        self::assertSafeStoragePath($app);
    }

    /**
     * Voorkom dat Laravel een aanvullend achtervoegsel
     * aan het geselecteerde testomgevingsbestand toevoegt.
     */
    private static function assertNoAlternativeTestingEnvironmentFile(
        Application $app
    ): void {
        $path = $app->environmentPath().'/.env.testing.testing';

        clearstatcache(true, $path);

        if (file_exists($path) || is_link($path)) {
            throw new RuntimeException(
                'Testbeveiliging: alternatief testomgevingsbestand '
                .'.env.testing.testing is niet toegestaan.'
            );
        }
    }

    /**
     * Sta uitsluitend de oorspronkelijke projectmap
     * als omgevingsmap toe.
     */
    private static function assertSafeEnvironmentPath(
        Application $app
    ): void {
        $basePath = $app->basePath();

        $environmentPath = $app->environmentPath();

        if (
            $environmentPath !== $basePath
            || ! is_dir($environmentPath)
            || is_link($environmentPath)
            || realpath($environmentPath) !== $basePath
        ) {
            throw new RuntimeException(
                'Testbeveiliging: een afwijkende '
                .'omgevingsmap is niet toegestaan.'
            );
        }
    }

    /**
     * Controleer het daadwerkelijk geselecteerde
     * testomgevingsbestand.
     */
    private static function assertSelectedTestingEnvironmentFile(
        Application $app
    ): void {
        self::assertSafeEnvironmentPath($app);

        self::assertTestingEnvironmentFileExists($app);

        if (
            $app->environmentFile() !== '.env.testing'
            || $app->environmentFilePath()
                !== $app->basePath('.env.testing')
        ) {
            throw new RuntimeException(
                'Testbeveiliging: Laravel gebruikt niet '
                .'het verplichte testomgevingsbestand.'
            );
        }
    }

    /**
     * Blokkeer statische configuratie voordat Laravel
     * de bijbehorende callback kan uitvoeren.
     */
    private static function assertNoStaticConfiguration(): void
    {
        if (! property_exists(
            LoadConfiguration::class,
            'alwaysUseConfig'
        )) {
            throw new RuntimeException(
                'Testbeveiliging: de statische '
                .'configuratievoorziening is gewijzigd.'
            );
        }

        $property = new ReflectionProperty(
            LoadConfiguration::class,
            'alwaysUseConfig'
        );

        if (! $property->isStatic()) {
            throw new RuntimeException(
                'Testbeveiliging: onverwachte definitie '
                .'van de statische configuratievoorziening.'
            );
        }

        if ($property->getValue() !== null) {
            throw new RuntimeException(
                'Testbeveiliging: statische '
                .'configuratiecache is niet toegestaan.'
            );
        }
    }

    /**
     * Blokkeer afwijkende omgevingsargumenten.
     */
    private static function assertNoEnvironmentArgument(): void
    {
        $arguments = $_SERVER['argv'] ?? [];

        if (! is_array($arguments)) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige procesargumenten.'
            );
        }

        foreach ($arguments as $argument) {
            if (! is_string($argument)) {
                throw new RuntimeException(
                    'Testbeveiliging: ongeldig procesargument.'
                );
            }

            if (
                $argument === '--env'
                || str_starts_with($argument, '--env=')
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: een afwijkend '
                    .'omgevingsargument is niet toegestaan.'
                );
            }
        }
    }

    /**
     * Controleer het afzonderlijke testomgevingsbestand.
     */
    private static function assertTestingEnvironmentFileExists(
        Application $app
    ): void {
        $path = $app->basePath('.env.testing');

        clearstatcache(true, $path);

        if (
            is_link($path)
            || ! is_file($path)
            || ! is_readable($path)
            || realpath($path) !== $path
        ) {
            throw new RuntimeException(
                'Testbeveiliging: het afzonderlijke '
                .'testomgevingsbestand ontbreekt of is onveilig.'
            );
        }

        $metadata = stat($path);

        if (
            $metadata === false
            || $metadata['nlink'] !== 1
        ) {
            throw new RuntimeException(
                'Testbeveiliging: hardlinks naar het '
                .'testomgevingsbestand zijn niet toegestaan.'
            );
        }

        $permissions = fileperms($path);

        if (
            $permissions === false
            || ($permissions & 0777) !== 0600
        ) {
            throw new RuntimeException(
                'Testbeveiliging: onveilige toegangsrechten '
                .'op het testomgevingsbestand.'
            );
        }

        if (
            function_exists('posix_geteuid')
            && fileowner($path) !== posix_geteuid()
        ) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige eigenaar '
                .'van het testomgevingsbestand.'
            );
        }
    }

    /**
     * Controleer ook het werkelijk door Laravel
     * bepaalde configuratiecachepad.
     */
    public static function assertNoConfigurationCache(
        Application $app
    ): void {
        TestEnvironmentGuard::assertNoConfigurationCache(
            $app->basePath()
        );

        $cachePath = $app->getCachedConfigPath();

        clearstatcache(true, $cachePath);

        if (
            is_link($cachePath)
            || file_exists($cachePath)
            || $app->configurationIsCached()
        ) {
            throw new RuntimeException(
                'Testbeveiliging: Laravel heeft een '
                .'configuratiecache aangetroffen.'
            );
        }
    }

    /**
     * Controleer de werkelijk gebruikte opslagmap.
     */
    public static function assertSafeStoragePath(
        Application $app
    ): void {
        $storage = self::storageGuard();

        $expectedRoot = $storage->storageRoot();

        if (
            $app->storagePath() !== $expectedRoot
            || $app->make('path.storage') !== $expectedRoot
        ) {
            throw new RuntimeException(
                'Testbeveiliging: Laravel gebruikt niet '
                .'de toegewezen tijdelijke testopslag.'
            );
        }
    }

    /**
     * Controleer de effectieve configuratie voordat
     * Laravel de applicatieserviceproviders registreert.
     */
    public static function assertSafeEffectiveConfiguration(
        Application $app,
        bool $requireExcelConfiguration = true
    ): void {
        self::assertSafeAfterEnvironmentLoading($app);

        if ($app->environment() !== 'testing') {
            throw new RuntimeException(
                'Testbeveiliging: de effectieve '
                .'applicatieomgeving is niet testing.'
            );
        }

        $configuration = $app->make('config');

        if (! $configuration instanceof Repository) {
            throw new RuntimeException(
                'Testbeveiliging: de Laravel-configuratie '
                .'is niet beschikbaar.'
            );
        }

        self::assertRequiredConfiguration($configuration);

        self::assertSafeDatabaseConfiguration($configuration);

        self::assertSafeFilesystemConfiguration($configuration);

        self::assertSafeAdditionalStorageConfiguration(
            $configuration
        );

        TestFilesystemConfigurationGuard::assertSafeConfiguration(
            $configuration,
            self::storageGuard(),
            $requireExcelConfiguration
        );
    }

    /**
     * Controleer alle verplichte configuratiewaarden.
     */
    private static function assertRequiredConfiguration(
        Repository $configuration
    ): void {
        foreach (
            self::REQUIRED_CONFIGURATION as $key => $expected
        ) {
            if ($configuration->get($key) !== $expected) {
                throw new RuntimeException(
                    'Testbeveiliging: onveilige effectieve '
                    .'configuratiewaarde voor '.$key.'.'
                );
            }
        }
    }

    /**
     * Controleer de standaarddatabaseverbinding.
     */
    private static function assertSafeDatabaseConfiguration(
        Repository $configuration
    ): void {
        $database = $configuration->get('database');

        if (! is_array($database)) {
            throw new RuntimeException(
                'Testbeveiliging: databaseconfiguratie ontbreekt.'
            );
        }

        TestDatabaseGuard::assertSafeDefaultConnection(
            $database
        );
    }

    /**
     * Controleer de lokale bestandssystemen.
     */
    private static function assertSafeFilesystemConfiguration(
        Repository $configuration
    ): void {
        $storage = self::storageGuard();

        foreach (
            self::REQUIRED_LOCAL_DISKS as $disk => $relativePath
        ) {
            $diskConfiguration = $configuration->get(
                'filesystems.disks.'.$disk
            );

            if (
                ! is_array($diskConfiguration)
                || ($diskConfiguration['driver'] ?? null) !== 'local'
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: ongeldige configuratie '
                    .'voor opslagdisk '.$disk.'.'
                );
            }

            $expectedRoot = $storage->path($relativePath);

            if (
                ($diskConfiguration['root'] ?? null)
                !== $expectedRoot
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: onveilig opslagpad '
                    .'voor opslagdisk '.$disk.'.'
                );
            }

            $storage->assertPathWithinStorage($expectedRoot);
        }

        // Voorkom dat storage:link de normale publieke
        // ontwikkelingsopslag wijzigt.
        $configuration->set('filesystems.links', []);
    }

    /**
     * Controleer aanvullende opslaglocaties die
     * rechtstreeks door Laravel worden gebruikt.
     */
    private static function assertSafeAdditionalStorageConfiguration(
        Repository $configuration
    ): void {
        $storage = self::storageGuard();

        $expectedPaths = [
            'timestamp-correction.storage_path' => 'app/private/timestamp-correction',

            'cache.stores.file.path' => 'framework/cache/data',

            'session.files' => 'framework/sessions',

            'view.compiled' => 'framework/views',
        ];

        foreach ($expectedPaths as $key => $relativePath) {
            $expectedPath = $storage->path($relativePath);

            if ($configuration->get($key) !== $expectedPath) {
                throw new RuntimeException(
                    'Testbeveiliging: onveilig opslagpad '
                    .'voor '.$key.'.'
                );
            }

            $storage->assertPathWithinStorage($expectedPath);
        }
    }
}
