<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\Connectors\MariaDbConnector;
use Illuminate\Database\Connectors\MySqlConnector;
use Illuminate\Database\Connectors\SQLiteConnector;
use PDO;
use RuntimeException;

final class GuardedConnectionFactory extends ConnectionFactory
{
    /**
     * Controleer de oorspronkelijke configuratie voordat
     * Laravel een databaseverbinding aanmaakt.
     */
    public function make(array $config, $name = null)
    {
        self::assertSafeConfiguration($config);

        return parent::make($config, $name);
    }

    /**
     * Controleer ook de door Laravel aangevulde configuratie.
     */
    protected function parseConfig(array $config, $name)
    {
        $configuration = parent::parseConfig($config, $name);

        self::assertSafeConfiguration($configuration);

        return $configuration;
    }

    /**
     * Beveilig het moment waarop de daadwerkelijke
     * PDO-verbinding wordt geopend.
     */
    protected function createPdoResolver(array $config)
    {
        self::assertSafeConfiguration($config);

        $resolver = parent::createPdoResolver($config);

        return static function () use ($config, $resolver): PDO {
            self::assertSafeConfiguration($config);

            $pdo = $resolver();

            if (! $pdo instanceof PDO) {
                throw new RuntimeException(
                    'Testbeveiliging: ongeldige PDO-verbinding.'
                );
            }

            self::assertActualPdoIdentity($pdo, $config);

            return $pdo;
        };
    }

    /**
     * Sta uitsluitend de standaard Laravel-connectors toe.
     */
    public function createConnector(array $config)
    {
        self::assertSafeConfiguration($config);

        $driver = $config['driver'];

        if ($this->container->bound("db.connector.{$driver}")) {
            throw new RuntimeException(
                'Testbeveiliging: aangepaste databaseconnectors '
                .'zijn niet toegestaan.'
            );
        }

        return match ($driver) {
            'sqlite' => new SQLiteConnector,
            'mysql' => new MySqlConnector,
            'mariadb' => new MariaDbConnector,
            default => throw new RuntimeException(
                'Testbeveiliging: niet-toegestane databaseconnector.'
            ),
        };
    }

    /**
     * Blokkeer aangepaste connection resolvers voordat
     * Laravel een databaseverbinding initialiseert.
     */
    protected function createConnection(
        $driver,
        $connection,
        $database,
        $prefix = '',
        array $config = []
    ) {
        self::assertSafeConfiguration($config);

        if (
            $driver !== ($config['driver'] ?? null)
            || $database !== ($config['database'] ?? null)
            || $prefix !== ($config['prefix'] ?? '')
        ) {
            throw new RuntimeException(
                'Testbeveiliging: afwijkende verbindingsparameters.'
            );
        }

        if (Connection::getResolver($driver) !== null) {
            throw new RuntimeException(
                'Testbeveiliging: aangepaste connection resolvers '
                .'zijn niet toegestaan.'
            );
        }

        $guardedConnection = parent::createConnection(
            $driver,
            $connection,
            $database,
            $prefix,
            $config
        );

        $guardedConnection->beforeExecuting(
            static function (
                $query,
                $bindings,
                Connection $connection
            ): void {
                self::assertSafeExistingConnection($connection);
            }
        );

        $guardedConnection->beforeStartingTransaction(
            static function (
                Connection $connection
            ): void {
                self::assertSafeExistingConnection($connection);
            }
        );

        self::assertSafeExistingConnection($guardedConnection);

        return $guardedConnection;
    }

    /**
     * Controleer de databaseconfiguratie en de actuele
     * toestemming voor MariaDB-integratietests.
     *
     * @param  array<string, mixed>  $configuration
     */
    private static function assertSafeConfiguration(
        array $configuration
    ): void {
        TestDatabaseGuard::assertSafeConnectionConfiguration(
            $configuration,
            TestEnvironmentGuard::mariaDbTestsEnabled()
        );
    }

    /**
     * Controleer de werkelijke identiteit van de geopende
     * PDO-verbinding voordat Laravel deze ontvangt.
     *
     * @param  array<string, mixed>  $configuration
     */
    public static function assertActualPdoIdentity(
        PDO $pdo,
        array $configuration
    ): void {
        self::assertSafeConfiguration($configuration);

        $driver = $configuration['driver'];

        $actualDriver = $pdo->getAttribute(
            PDO::ATTR_DRIVER_NAME
        );

        if ($driver === 'sqlite') {
            if ($actualDriver !== 'sqlite') {
                throw new RuntimeException(
                    'Testbeveiliging: onverwachte SQLite PDO-driver.'
                );
            }

            self::assertActualSqliteIdentity($pdo);

            return;
        }

        if (
            ! in_array($driver, ['mysql', 'mariadb'], true)
            || $actualDriver !== 'mysql'
        ) {
            throw new RuntimeException(
                'Testbeveiliging: onverwachte MariaDB PDO-driver.'
            );
        }

        self::assertActualMariaDbIdentity($pdo);
    }

    /**
     * Controleer dat SQLite geen fysieke databasebestanden
     * heeft geopend of gekoppeld.
     */
    private static function assertActualSqliteIdentity(
        PDO $pdo
    ): void {
        $statement = $pdo->query('PRAGMA database_list');

        if ($statement === false) {
            throw new RuntimeException(
                'Testbeveiliging: SQLite-identiteit '
                .'kan niet worden gecontroleerd.'
            );
        }

        try {
            $databases = $statement->fetchAll(PDO::FETCH_ASSOC);
        } finally {
            $statement->closeCursor();
        }

        $mainDatabaseFound = false;

        foreach ($databases as $database) {
            $name = $database['name'] ?? null;
            $file = $database['file'] ?? null;

            if (
                ! in_array($name, ['main', 'temp'], true)
                || $file !== ''
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: SQLite gebruikt '
                    .'een niet-toegestane database.'
                );
            }

            if ($name === 'main') {
                $mainDatabaseFound = true;
            }
        }

        if (! $mainDatabaseFound) {
            throw new RuntimeException(
                'Testbeveiliging: SQLite-hoofddatabase ontbreekt.'
            );
        }
    }

    /**
     * Controleer de werkelijk geselecteerde database en
     * geauthenticeerde MariaDB-gebruiker.
     */
    private static function assertActualMariaDbIdentity(
        PDO $pdo
    ): void {
        $statement = $pdo->query(
            'SELECT DATABASE() AS database_name, '
            .'CURRENT_USER() AS authenticated_user'
        );

        if ($statement === false) {
            throw new RuntimeException(
                'Testbeveiliging: MariaDB-identiteit '
                .'kan niet worden gecontroleerd.'
            );
        }

        try {
            $identity = $statement->fetch(PDO::FETCH_ASSOC);
        } finally {
            $statement->closeCursor();
        }

        if (! is_array($identity)) {
            throw new RuntimeException(
                'Testbeveiliging: MariaDB-identiteit ontbreekt.'
            );
        }

        TestDatabaseGuard::assertActualMariaDbIdentity(
            $identity['database_name'] ?? null,
            $identity['authenticated_user'] ?? null
        );
    }

    /**
     * Controleer een bestaande Laravel-verbinding zonder
     * uitgestelde PDO-verbindingen te openen.
     */
    public static function assertSafeExistingConnection(
        Connection $connection
    ): void {
        $configuration = $connection->getConfig();

        self::assertSafeConfiguration($configuration);

        if (
            $connection->getDatabaseName()
            !== $configuration['database']
        ) {
            throw new RuntimeException(
                'Testbeveiliging: afwijkende databasenaam '
                .'van een bestaande verbinding.'
            );
        }

        $pdoInstances = [
            $connection->getRawPdo(),
            $connection->getRawReadPdo(),
            $connection->getRawDirectPdo(),
        ];

        $checkedInstances = [];

        foreach ($pdoInstances as $pdo) {
            if ($pdo === null || $pdo instanceof \Closure) {
                continue;
            }

            if (! $pdo instanceof PDO) {
                throw new RuntimeException(
                    'Testbeveiliging: ongeldige bestaande '
                    .'PDO-instantie.'
                );
            }

            $objectId = spl_object_id($pdo);

            if (isset($checkedInstances[$objectId])) {
                continue;
            }

            self::assertActualPdoIdentity(
                $pdo,
                $configuration
            );

            $checkedInstances[$objectId] = true;
        }
    }
}
