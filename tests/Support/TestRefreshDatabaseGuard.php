<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Config\Repository;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use PDO;
use RuntimeException;

final class TestRefreshDatabaseGuard
{
    private const ALLOWED_CONNECTION = 'sqlite';

    private const PROHIBITED_TRAITS = [
        DatabaseMigrations::class,
        DatabaseTransactions::class,
        DatabaseTruncation::class,
        LazilyRefreshDatabase::class,
    ];

    /**
     * Controleer de testomgeving voordat Laravel
     * de databasetesttraits initialiseert.
     *
     * @param  array<string, mixed>  $traits
     */
    public static function assertSafeBeforeTraits(
        Application $app,
        array $traits
    ): void {
        TestApplicationGuard::assertSafeEffectiveConfiguration(
            $app
        );

        TestApplicationGuard::assertGuardedDatabaseServices(
            $app,
            true
        );

        self::assertAllowedTraits($traits);

        self::assertSafeStoredConnections($app);
    }

    /**
     * Sta uitsluitend het ondersteunde mechanisme
     * voor automatische databasevernieuwing toe.
     *
     * @param  array<string, mixed>  $traits
     */
    public static function assertAllowedTraits(
        array $traits
    ): void {
        foreach (self::PROHIBITED_TRAITS as $trait) {
            if (isset($traits[$trait])) {
                throw new RuntimeException(
                    'Testbeveiliging: niet-ondersteunde '
                    .'databasetesttrait: '.$trait
                );
            }
        }
    }

    /**
     * Bepaal of de test RefreshDatabase gebruikt.
     *
     * @param  array<string, mixed>  $traits
     */
    public static function usesRefreshDatabase(
        array $traits
    ): bool {
        return isset($traits[RefreshDatabase::class]);
    }

    /**
     * Controleer alle verbindingen waarop RefreshDatabase
     * automatisch transacties zal starten.
     */
    public static function assertSafeBeforeRefresh(
        Application $app,
        mixed $connections
    ): void {
        TestApplicationGuard::assertSafeEffectiveConfiguration(
            $app
        );

        TestApplicationGuard::assertGuardedDatabaseServices(
            $app,
            true
        );

        self::assertAllowedTransactionConnections(
            $connections
        );

        self::assertSafeStoredConnections($app);

        $manager = $app->make('db');

        if (! $manager instanceof GuardedDatabaseManager) {
            throw new RuntimeException(
                'Testbeveiliging: onbeveiligde databasebeheerder.'
            );
        }

        $connection = $manager->connection(
            self::ALLOWED_CONNECTION
        );

        if (! $connection instanceof Connection) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige testdatabaseverbinding.'
            );
        }

        GuardedConnectionFactory::assertSafeExistingConnection(
            $connection
        );

        $configuration = $connection->getConfig();

        TestDatabaseGuard::assertSafeConnectionConfiguration(
            $configuration,
            false
        );

        if (($configuration['driver'] ?? null) !== 'sqlite') {
            throw new RuntimeException(
                'Testbeveiliging: RefreshDatabase vereist SQLite.'
            );
        }

        GuardedConnectionFactory::assertActualPdoIdentity(
            $connection->getPdo(),
            $configuration
        );
    }

    /**
     * Sta uitsluitend de standaard SQLite-geheugenverbinding
     * toe voor automatische testtransacties.
     */
    public static function assertAllowedTransactionConnections(
        mixed $connections
    ): void {
        if ($connections !== [self::ALLOWED_CONNECTION]) {
            throw new RuntimeException(
                'Testbeveiliging: RefreshDatabase mag uitsluitend '
                .'de standaard SQLite-geheugenverbinding gebruiken.'
            );
        }
    }

    /**
     * Controleer alle door Laravel bewaarde PDO-instanties
     * voordat deze opnieuw kunnen worden gebruikt.
     */
    public static function assertSafeStoredConnections(
        Application $app
    ): void {
        $configuration = self::sqliteConfiguration($app);

        $storedConnections =
            RefreshDatabaseState::$inMemoryConnections;

        if (! is_array($storedConnections)) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige opgeslagen '
                .'databaseverbindingen.'
            );
        }

        foreach ($storedConnections as $name => $pdo) {
            if ($name !== self::ALLOWED_CONNECTION) {
                throw new RuntimeException(
                    'Testbeveiliging: onverwachte opgeslagen '
                    .'databaseverbindingsnaam.'
                );
            }

            if (! $pdo instanceof PDO) {
                throw new RuntimeException(
                    'Testbeveiliging: ongeldige opgeslagen '
                    .'PDO-instantie.'
                );
            }

            GuardedConnectionFactory::assertActualPdoIdentity(
                $pdo,
                $configuration
            );

            if ($pdo->inTransaction()) {
                throw new RuntimeException(
                    'Testbeveiliging: opgeslagen SQLite-verbinding '
                    .'heeft nog een actieve transactie.'
                );
            }
        }

        if (! is_bool(RefreshDatabaseState::$migrated)) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige migratiestatus.'
            );
        }

        if (
            RefreshDatabaseState::$migrated
            && ! isset(
                $storedConnections[self::ALLOWED_CONNECTION]
            )
        ) {
            throw new RuntimeException(
                'Testbeveiliging: gemigreerde SQLite-database '
                .'ontbreekt in de opgeslagen verbindingen.'
            );
        }
    }

    /**
     * Lees uitsluitend de gecontroleerde standaardconfiguratie.
     *
     * @return array<string, mixed>
     */
    private static function sqliteConfiguration(
        Application $app
    ): array {
        $repository = $app->make('config');

        if (! $repository instanceof Repository) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige configuratierepository.'
            );
        }

        $database = $repository->get('database');

        if (! is_array($database)) {
            throw new RuntimeException(
                'Testbeveiliging: databaseconfiguratie ontbreekt.'
            );
        }

        TestDatabaseGuard::assertSafeDefaultConnection(
            $database
        );

        return $database['connections'][self::ALLOWED_CONNECTION];
    }
}
