<?php

declare(strict_types=1);

namespace Tests\Support;

use PDO;
use RuntimeException;

final class TestDatabaseGuard
{
    public const ALLOWED_MARIADB_DATABASE = 'postzegels_timestamp_test';

    public const ALLOWED_MARIADB_USERNAME = 'postzegels_test';

    public const ALLOWED_IMAGES_MARIADB_DATABASE = 'postzegels_images_test';

    public const ALLOWED_IMAGES_MARIADB_USERNAME = 'postzegels_images_test';

    private const ALLOWED_MARIADB_HOSTS = [
        'localhost',
        '127.0.0.1',
    ];

    private const ALLOWED_MARIADB_DRIVERS = [
        'mysql',
        'mariadb',
    ];

    private const ALLOWED_SQLITE_KEYS = [
        'driver',
        'url',
        'database',
        'prefix',
        'foreign_key_constraints',
        'busy_timeout',
        'journal_mode',
        'synchronous',
        'transaction_mode',
        'options',
        'name',
        'prefix_indexes',
    ];

    private const ALLOWED_MARIADB_KEYS = [
        'driver',
        'url',
        'host',
        'port',
        'database',
        'username',
        'password',
        'unix_socket',
        'charset',
        'collation',
        'prefix',
        'prefix_indexes',
        'strict',
        'timezone',
        'engine',
        'options',
        'name',
        'isolation_level',
        'modes',
    ];

    private const ALLOWED_SQL_MODES = [
        'ONLY_FULL_GROUP_BY',
        'STRICT_TRANS_TABLES',
        'STRICT_ALL_TABLES',
        'NO_ZERO_IN_DATE',
        'NO_ZERO_DATE',
        'ERROR_FOR_DIVISION_BY_ZERO',
        'NO_ENGINE_SUBSTITUTION',
        'NO_AUTO_CREATE_USER',
    ];

    /**
     * Controleer de standaarddatabaseconfiguratie van Laravel.
     *
     * @param  array<string, mixed>  $configuration
     */
    public static function assertSafeDefaultConnection(
        array $configuration
    ): void {
        if (($configuration['default'] ?? null) !== 'sqlite') {
            throw new RuntimeException(
                'Testbeveiliging: de standaarddatabaseverbinding '
                .'moet sqlite zijn.'
            );
        }

        $connections = $configuration['connections'] ?? null;

        if (
            ! is_array($connections)
            || ! isset($connections['sqlite'])
            || ! is_array($connections['sqlite'])
        ) {
            throw new RuntimeException(
                'Testbeveiliging: de standaardconfiguratie '
                .'voor SQLite ontbreekt.'
            );
        }

        self::assertSafeSqliteConfiguration(
            $connections['sqlite']
        );
    }

    /**
     * Controleer een databaseconfiguratie voordat een verbinding
     * wordt aangemaakt.
     *
     * @param  array<string, mixed>  $configuration
     */
    public static function assertSafeConnectionConfiguration(
        array $configuration,
        bool $mariaDbAllowed
    ): void {
        $driver = $configuration['driver'] ?? null;

        if ($driver === 'sqlite') {
            self::assertSafeSqliteConfiguration($configuration);

            return;
        }

        if (in_array($driver, self::ALLOWED_MARIADB_DRIVERS, true)) {
            self::assertSafeMariaDbConfiguration(
                $configuration,
                $mariaDbAllowed
            );

            return;
        }

        throw new RuntimeException(
            'Testbeveiliging: onbekende of niet-toegestane '
            .'databasedriver.'
        );
    }

    /**
     * Controleer een SQLite-configuratie.
     *
     * @param  array<string, mixed>  $configuration
     */
    public static function assertSafeSqliteConfiguration(
        array $configuration
    ): void {
        if (($configuration['driver'] ?? null) !== 'sqlite') {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige SQLite-driver.'
            );
        }

        self::assertNoConnectionUrl($configuration);

        self::assertNoReadWriteOverrides($configuration);

        self::assertNoConnectionOptions($configuration);

        self::assertAllowedConfigurationKeys(
            $configuration,
            self::ALLOWED_SQLITE_KEYS
        );

        self::assertCommonConfiguration($configuration);

        self::assertSqliteSettings($configuration);

        if (($configuration['database'] ?? null) !== ':memory:') {
            throw new RuntimeException(
                'Testbeveiliging: uitsluitend SQLite :memory: '
                .'is tijdens tests toegestaan.'
            );
        }
    }

    /**
     * Controleer een MariaDB-configuratie.
     *
     * @param  array<string, mixed>  $configuration
     */
    public static function assertSafeMariaDbConfiguration(
        array $configuration,
        bool $mariaDbAllowed
    ): void {
        if (! $mariaDbAllowed) {
            throw new RuntimeException(
                'Testbeveiliging: MariaDB-integratietests '
                .'zijn niet expliciet toegestaan.'
            );
        }

        if (! in_array(
            $configuration['driver'] ?? null,
            self::ALLOWED_MARIADB_DRIVERS,
            true
        )) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige MariaDB-driver.'
            );
        }

        self::assertNoConnectionUrl($configuration);

        self::assertNoReadWriteOverrides($configuration);

        self::assertSafeMariaDbConnectionOptions($configuration);

        self::assertAllowedConfigurationKeys(
            $configuration,
            self::ALLOWED_MARIADB_KEYS
        );

        self::assertCommonConfiguration($configuration);

        self::assertMariaDbSettings($configuration);

        self::assertAllowedMariaDbIdentity(
            $configuration['database'] ?? null,
            $configuration['username'] ?? null
        );

        self::assertAllowedMariaDbHost(
            $configuration['host'] ?? null
        );

        self::assertAllowedMariaDbPort(
            $configuration['port'] ?? null
        );

        self::assertAllowedMariaDbSocket(
            $configuration['unix_socket'] ?? null
        );

        self::assertMariaDbPasswordPresent(
            $configuration['password'] ?? null
        );
    }

    /**
     * Controleer of database en gebruiker een toegestane combinatie vormen.
     */
    public static function assertAllowedMariaDbIdentity(
        mixed $database,
        mixed $username
    ): void {
        $allowedIdentities = [
            [
                'database' => self::ALLOWED_MARIADB_DATABASE,
                'username' => self::ALLOWED_MARIADB_USERNAME,
            ],
            [
                'database' => self::ALLOWED_IMAGES_MARIADB_DATABASE,
                'username' => self::ALLOWED_IMAGES_MARIADB_USERNAME,
            ],
        ];

        foreach ($allowedIdentities as $identity) {
            if (
                $database === $identity['database']
                && $username === $identity['username']
            ) {
                return;
            }
        }

        throw new RuntimeException(
            'Testbeveiliging: niet-toegestane combinatie '
            .'van MariaDB-database en testgebruiker.'
        );
    }

    /**
     * Controleer of de databasenaam expliciet is toegestaan.
     */
    public static function assertAllowedMariaDbDatabase(
        mixed $database
    ): void {
        $allowedDatabases = [
            self::ALLOWED_MARIADB_DATABASE,
            self::ALLOWED_IMAGES_MARIADB_DATABASE,
        ];

        if (! in_array($database, $allowedDatabases, true)) {
            throw new RuntimeException(
                'Testbeveiliging: de geselecteerde MariaDB-database '
                .'is niet toegestaan.'
            );
        }
    }

    /**
     * Controleer of de afzonderlijke testgebruiker wordt gebruikt.
     */
    public static function assertAllowedMariaDbUsername(
        mixed $username
    ): void {
        $allowedUsernames = [
            self::ALLOWED_MARIADB_USERNAME,
            self::ALLOWED_IMAGES_MARIADB_USERNAME,
        ];

        if (! in_array($username, $allowedUsernames, true)) {
            throw new RuntimeException(
                'Testbeveiliging: uitsluitend de afzonderlijke '
                .'MariaDB-testgebruikers zijn toegestaan.'
            );
        }
    }

    /**
     * Controleer of de MariaDB-server lokaal bereikbaar is.
     */
    public static function assertAllowedMariaDbHost(
        mixed $host
    ): void {
        if (
            ! is_string($host)
            || ! in_array($host, self::ALLOWED_MARIADB_HOSTS, true)
        ) {
            throw new RuntimeException(
                'Testbeveiliging: de MariaDB-host is niet toegestaan.'
            );
        }
    }

    /**
     * Controleer de MariaDB-poort.
     */
    public static function assertAllowedMariaDbPort(
        mixed $port
    ): void {
        if ($port !== 3306 && $port !== '3306') {
            throw new RuntimeException(
                'Testbeveiliging: de MariaDB-poort is niet toegestaan.'
            );
        }
    }

    /**
     * Sta voorlopig geen afwijkende expliciete socketpaden toe.
     */
    public static function assertAllowedMariaDbSocket(
        mixed $socket
    ): void {
        if ($socket !== null && $socket !== '') {
            throw new RuntimeException(
                'Testbeveiliging: een expliciet MariaDB-socketpad '
                .'is niet toegestaan.'
            );
        }
    }

    /**
     * Controleer of een afzonderlijk testwachtwoord aanwezig is.
     */
    public static function assertMariaDbPasswordPresent(
        mixed $password
    ): void {
        if (! is_string($password) || $password === '') {
            throw new RuntimeException(
                'Testbeveiliging: het MariaDB-testwachtwoord ontbreekt.'
            );
        }
    }

    /**
     * Controleer de werkelijk geselecteerde MariaDB-database
     * en de daadwerkelijk geauthenticeerde gebruiker.
     */
    public static function assertActualMariaDbIdentity(
        mixed $database,
        mixed $authenticatedUser
    ): void {
        if (! is_string($authenticatedUser)) {
            throw new RuntimeException(
                'Testbeveiliging: de werkelijk geauthenticeerde '
                .'MariaDB-gebruiker is niet toegestaan.'
            );
        }

        if (! str_ends_with($authenticatedUser, '@localhost')) {
            throw new RuntimeException(
                'Testbeveiliging: de werkelijk geauthenticeerde '
                .'MariaDB-gebruiker is niet toegestaan.'
            );
        }

        $username = substr(
            $authenticatedUser,
            0,
            -strlen('@localhost')
        );

        self::assertAllowedMariaDbIdentity(
            $database,
            $username
        );
    }

    /**
     * Blokkeer database-URL's die de losse configuratievelden
     * zouden kunnen overschrijven.
     *
     * @param  array<string, mixed>  $configuration
     */
    private static function assertNoConnectionUrl(
        array $configuration
    ): void {
        $url = $configuration['url'] ?? null;

        if ($url !== null && $url !== '') {
            throw new RuntimeException(
                'Testbeveiliging: database-URL’s zijn tijdens '
                .'tests niet toegestaan.'
            );
        }
    }

    /**
     * Blokkeer afzonderlijke read/write-configuraties.
     *
     * @param  array<string, mixed>  $configuration
     */
    private static function assertNoReadWriteOverrides(
        array $configuration
    ): void {
        foreach (['read', 'write', 'direct', 'pooled'] as $key) {
            if (array_key_exists($key, $configuration)) {
                throw new RuntimeException(
                    'Testbeveiliging: afzonderlijke read/write-'
                    .'databaseconfiguraties zijn niet toegestaan.'
                );
            }
        }
    }

    /**
     * Blokkeer aanvullende PDO-verbindingsopties.
     *
     * @param  array<string, mixed>  $configuration
     */
    private static function assertNoConnectionOptions(
        array $configuration
    ): void {
        $options = $configuration['options'] ?? [];

        if ($options !== []) {
            throw new RuntimeException(
                'Testbeveiliging: aanvullende PDO-verbindingsopties '
                .'zijn niet toegestaan.'
            );
        }
    }

    /**
     * Blokkeer onbekende configuratievelden.
     *
     * @param  array<string, mixed>  $configuration
     * @param  list<string>  $allowedKeys
     */
    private static function assertAllowedConfigurationKeys(
        array $configuration,
        array $allowedKeys
    ): void {
        foreach (array_keys($configuration) as $key) {
            if (! in_array($key, $allowedKeys, true)) {
                throw new RuntimeException(
                    'Testbeveiliging: onbekend of niet-toegestaan '
                    .'databaseconfiguratieveld.'
                );
            }
        }
    }

    /**
     * Controleer gemeenschappelijke verbindingsinstellingen.
     *
     * @param  array<string, mixed>  $configuration
     */
    private static function assertCommonConfiguration(
        array $configuration
    ): void {
        if (array_key_exists('prefix', $configuration)) {
            self::assertSafeIdentifier(
                $configuration['prefix'],
                true
            );
        }

        if (array_key_exists('name', $configuration)) {
            self::assertSafeIdentifier(
                $configuration['name']
            );
        }

        self::assertOptionalBoolean(
            $configuration,
            'prefix_indexes'
        );
    }

    /**
     * Controleer een technische identificatiecode.
     */
    private static function assertSafeIdentifier(
        mixed $value,
        bool $allowEmpty = false
    ): void {
        if ($allowEmpty && $value === '') {
            return;
        }

        if (
            ! is_string($value)
            || preg_match(
                '/\A[A-Za-z_][A-Za-z0-9_]{0,127}\z/',
                $value
            ) !== 1
        ) {
            throw new RuntimeException(
                'Testbeveiliging: onveilige technische '
                .'database-identificatiecode.'
            );
        }
    }

    /**
     * Controleer een optioneel boolean-configuratieveld.
     *
     * @param  array<string, mixed>  $configuration
     */
    private static function assertOptionalBoolean(
        array $configuration,
        string $key
    ): void {
        if (
            array_key_exists($key, $configuration)
            && ! is_bool($configuration[$key])
        ) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige boolean-'
                .'databaseconfiguratie.'
            );
        }
    }

    /**
     * Controleer een configuratieveld tegen vaste waarden.
     *
     * @param  array<string, mixed>  $configuration
     * @param  list<mixed>  $allowedValues
     */
    private static function assertOptionalAllowedValue(
        array $configuration,
        string $key,
        array $allowedValues
    ): void {
        if (
            array_key_exists($key, $configuration)
            && ! in_array(
                $configuration[$key],
                $allowedValues,
                true
            )
        ) {
            throw new RuntimeException(
                'Testbeveiliging: niet-toegestane '
                .'databaseconfiguratiewaarde.'
            );
        }
    }

    /**
     * Controleer aanvullende SQLite-instellingen.
     *
     * @param  array<string, mixed>  $configuration
     */
    private static function assertSqliteSettings(
        array $configuration
    ): void {
        self::assertOptionalBoolean(
            $configuration,
            'foreign_key_constraints'
        );

        self::assertOptionalAllowedValue(
            $configuration,
            'transaction_mode',
            ['DEFERRED', 'IMMEDIATE', 'EXCLUSIVE']
        );

        self::assertOptionalAllowedValue(
            $configuration,
            'journal_mode',
            [null, 'MEMORY']
        );

        self::assertOptionalAllowedValue(
            $configuration,
            'synchronous',
            [null, 'OFF', 'NORMAL', 'FULL', 'EXTRA']
        );

        $busyTimeout = $configuration['busy_timeout'] ?? null;

        if (
            $busyTimeout !== null
            && (
                ! is_int($busyTimeout)
                || $busyTimeout < 0
                || $busyTimeout > 60000
            )
        ) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige SQLite busy timeout.'
            );
        }
    }

    /**
     * Controleer aanvullende MariaDB-instellingen.
     *
     * @param  array<string, mixed>  $configuration
     */
    private static function assertMariaDbSettings(
        array $configuration
    ): void {
        self::assertOptionalAllowedValue(
            $configuration,
            'charset',
            ['utf8mb4']
        );

        self::assertOptionalAllowedValue(
            $configuration,
            'collation',
            [
                'utf8mb4_unicode_ci',
                'utf8mb4_general_ci',
            ]
        );

        self::assertOptionalAllowedValue(
            $configuration,
            'engine',
            [null, 'InnoDB']
        );

        self::assertOptionalBoolean(
            $configuration,
            'strict'
        );

        self::assertOptionalAllowedValue(
            $configuration,
            'isolation_level',
            [
                'READ UNCOMMITTED',
                'READ COMMITTED',
                'REPEATABLE READ',
                'SERIALIZABLE',
            ]
        );

        self::assertSafeMariaDbTimezone(
            $configuration['timezone'] ?? null
        );

        self::assertSafeSqlModes($configuration);
    }

    /**
     * Controleer een MariaDB-sessietijdzone.
     */
    private static function assertSafeMariaDbTimezone(
        mixed $timezone
    ): void {
        if (in_array($timezone, [null, 'UTC', 'SYSTEM'], true)) {
            return;
        }

        if (
            ! is_string($timezone)
            || preg_match(
                '/\A([+-])([0-9]{2}):([0-9]{2})\z/',
                $timezone,
                $matches
            ) !== 1
        ) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige MariaDB-tijdzone.'
            );
        }

        $hours = (int) $matches[2];
        $minutes = (int) $matches[3];

        $offset = ($hours * 60) + $minutes;

        if ($matches[1] === '-') {
            $offset *= -1;
        }

        if (
            $minutes > 59
            || $offset < -779
            || $offset > 840
        ) {
            throw new RuntimeException(
                'Testbeveiliging: MariaDB-tijdzone '
                .'valt buiten het toegestane bereik.'
            );
        }
    }

    /**
     * Controleer expliciete MariaDB SQL-modi.
     *
     * @param  array<string, mixed>  $configuration
     */
    private static function assertSafeSqlModes(
        array $configuration
    ): void {
        if (! array_key_exists('modes', $configuration)) {
            return;
        }

        $modes = $configuration['modes'];

        if (! is_array($modes) || ! array_is_list($modes)) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige MariaDB SQL-modi.'
            );
        }

        foreach ($modes as $mode) {
            if (! in_array($mode, self::ALLOWED_SQL_MODES, true)) {
                throw new RuntimeException(
                    'Testbeveiliging: niet-toegestane '
                    .'MariaDB SQL-modus.'
                );
            }
        }
    }

    /**
     * Sta uitsluitend het expliciet uitschakelen van
     * persistente MariaDB-verbindingen toe.
     *
     * @param  array<string, mixed>  $configuration
     */
    private static function assertSafeMariaDbConnectionOptions(
        array $configuration
    ): void {
        $options = $configuration['options'] ?? [];

        if (
            $options !== []
            && $options !== [PDO::ATTR_PERSISTENT => false]
        ) {
            throw new RuntimeException(
                'Testbeveiliging: niet-toegestane '
                .'MariaDB PDO-verbindingsopties.'
            );
        }
    }
}
