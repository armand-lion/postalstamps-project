<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\SQLiteConnector;
use Illuminate\Database\SQLiteConnection;
use Tests\Support\GuardedConnectionFactory;
use Tests\Support\TestDatabaseGuard;

beforeEach(function () {
    $this->container = new Container;

    $this->factory = new GuardedConnectionFactory(
        $this->container
    );

    $this->sqliteConfiguration = [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ];

    $this->mariaDbConfiguration = [
        'driver' => 'mariadb',
        'database' => TestDatabaseGuard::ALLOWED_MARIADB_DATABASE,
        'username' => TestDatabaseGuard::ALLOWED_MARIADB_USERNAME,
        'password' => 'simulated-test-password',
        'host' => '127.0.0.1',
        'port' => 3306,
        'prefix' => '',
    ];

    $this->resolverProperty = new ReflectionProperty(
        Connection::class,
        'resolvers'
    );

    $this->originalResolvers = $this->resolverProperty
        ->getValue();

    $this->resolverProperty->setValue(null, []);

    $this->originalProcessValue = getenv('RUN_MARIADB_TESTS');

    $this->originalEnvExists = array_key_exists(
        'RUN_MARIADB_TESTS',
        $_ENV
    );

    $this->originalEnvValue = $_ENV['RUN_MARIADB_TESTS'] ?? null;

    $this->originalServerExists = array_key_exists(
        'RUN_MARIADB_TESTS',
        $_SERVER
    );

    $this->originalServerValue = $_SERVER['RUN_MARIADB_TESTS'] ?? null;

    $this->temporaryFiles = [];

    $this->setMariaDbPermission = static function (
        string $value
    ): void {
        putenv('RUN_MARIADB_TESTS='.$value);

        $_ENV['RUN_MARIADB_TESTS'] = $value;
        $_SERVER['RUN_MARIADB_TESTS'] = $value;
    };

    ($this->setMariaDbPermission)('0');

    $this->createMemoryPdo = static function (): PDO {
        return new PDO('sqlite::memory:');
    };

    $this->createTemporaryDatabase = function (): string {
        $path = tempnam(
            sys_get_temp_dir(),
            'guarded-connection-test-'
        );

        if ($path === false) {
            throw new RuntimeException(
                'Tijdelijk testbestand kon niet worden aangemaakt.'
            );
        }

        $this->temporaryFiles[] = $path;

        return $path;
    };

    $this->createExistingConnection = function (
        PDO|Closure|null $pdo = null
    ): SQLiteConnection {
        return new SQLiteConnection(
            $pdo ?? ($this->createMemoryPdo)(),
            ':memory:',
            '',
            $this->sqliteConfiguration
        );
    };
});

afterEach(function () {
    $this->resolverProperty->setValue(
        null,
        $this->originalResolvers
    );

    if ($this->originalProcessValue === false) {
        putenv('RUN_MARIADB_TESTS');
    } else {
        putenv(
            'RUN_MARIADB_TESTS='.$this->originalProcessValue
        );
    }

    if ($this->originalEnvExists) {
        $_ENV['RUN_MARIADB_TESTS'] = $this->originalEnvValue;
    } else {
        unset($_ENV['RUN_MARIADB_TESTS']);
    }

    if ($this->originalServerExists) {
        $_SERVER['RUN_MARIADB_TESTS'] = $this->originalServerValue;
    } else {
        unset($_SERVER['RUN_MARIADB_TESTS']);
    }

    foreach ($this->temporaryFiles as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
});

/*
|--------------------------------------------------------------------------
| A. Configuratie en aanmaken van verbindingen
|--------------------------------------------------------------------------
*/

test('een geldige SQLite configuratie wordt geaccepteerd', function () {
    $connection = $this->factory->make(
        $this->sqliteConfiguration,
        'sqlite'
    );

    expect($connection)
        ->toBeInstanceOf(SQLiteConnection::class)
        ->and($connection->getDatabaseName())
        ->toBe(':memory:');
});

test('een fysieke SQLite database in de configuratie wordt geweigerd', function () {
    $configuration = $this->sqliteConfiguration;

    $configuration['database'] = ($this->createTemporaryDatabase)();

    expect(fn () => $this->factory->make($configuration, 'sqlite'))
        ->toThrow(
            RuntimeException::class,
            'uitsluitend SQLite :memory:'
        );
});

test('een niet toegestane databasedriver wordt geweigerd', function () {
    $configuration = $this->sqliteConfiguration;

    $configuration['driver'] = 'pgsql';

    expect(fn () => $this->factory->make($configuration, 'pgsql'))
        ->toThrow(
            RuntimeException::class,
            'onbekende of niet-toegestane databasedriver'
        );
});

test('MariaDB zonder expliciete toestemming wordt geweigerd', function () {
    expect(fn () => $this->factory->make(
        $this->mariaDbConfiguration,
        'mariadb'
    ))->toThrow(
        RuntimeException::class,
        'MariaDB-integratietests zijn niet expliciet toegestaan'
    );
});

test('de standaard SQLite connector wordt geaccepteerd', function () {
    expect(
        $this->factory->createConnector(
            $this->sqliteConfiguration
        )
    )->toBeInstanceOf(SQLiteConnector::class);
});

test('een aangepaste databaseconnector wordt geweigerd', function () {
    $this->container->bind(
        'db.connector.sqlite',
        static function () {
            throw new LogicException(
                'De aangepaste connector mag niet worden aangeroepen.'
            );
        }
    );

    expect(fn () => $this->factory->createConnector(
        $this->sqliteConfiguration
    ))->toThrow(
        RuntimeException::class,
        'aangepaste databaseconnectors zijn niet toegestaan'
    );
});

test('een aangepaste connection resolver wordt geweigerd', function () {
    Connection::resolverFor(
        'sqlite',
        static function () {
            throw new LogicException(
                'De aangepaste resolver mag niet worden aangeroepen.'
            );
        }
    );

    expect(fn () => $this->factory->make(
        $this->sqliteConfiguration,
        'sqlite'
    ))->toThrow(
        RuntimeException::class,
        'aangepaste connection resolvers zijn niet toegestaan'
    );
});

test('een geldige uitgestelde PDO verbinding wordt veilig geopend', function () {
    $connection = $this->factory->make(
        $this->sqliteConfiguration,
        'sqlite'
    );

    expect($connection->getRawPdo())
        ->toBeInstanceOf(Closure::class)
        ->and($connection->getPdo())
        ->toBeInstanceOf(PDO::class)
        ->and($connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME))
        ->toBe('sqlite');
});

/*
|--------------------------------------------------------------------------
| B. Werkelijke PDO-identiteit
|--------------------------------------------------------------------------
*/

test('een SQLite geheugendatabase wordt geaccepteerd', function () {
    $pdo = ($this->createMemoryPdo)();

    expect(fn () => GuardedConnectionFactory::assertActualPdoIdentity(
        $pdo,
        $this->sqliteConfiguration
    ))->not->toThrow(RuntimeException::class);
});

test('een fysieke tijdelijke SQLite database wordt geweigerd', function () {
    $path = ($this->createTemporaryDatabase)();

    $pdo = new PDO('sqlite:'.$path);

    expect(fn () => GuardedConnectionFactory::assertActualPdoIdentity(
        $pdo,
        $this->sqliteConfiguration
    ))->toThrow(
        RuntimeException::class,
        'SQLite gebruikt een niet-toegestane database'
    );
});

test('een gekoppelde SQLite geheugendatabase wordt geweigerd', function () {
    $pdo = ($this->createMemoryPdo)();

    $pdo->exec("ATTACH DATABASE ':memory:' AS extra_database");

    expect(fn () => GuardedConnectionFactory::assertActualPdoIdentity(
        $pdo,
        $this->sqliteConfiguration
    ))->toThrow(
        RuntimeException::class,
        'SQLite gebruikt een niet-toegestane database'
    );
});

test('een gekoppelde fysieke tijdelijke SQLite database wordt geweigerd', function () {
    $pdo = ($this->createMemoryPdo)();

    $path = ($this->createTemporaryDatabase)();

    $pdo->exec(
        'ATTACH DATABASE '.$pdo->quote($path).' AS extra_database'
    );

    expect(fn () => GuardedConnectionFactory::assertActualPdoIdentity(
        $pdo,
        $this->sqliteConfiguration
    ))->toThrow(
        RuntimeException::class,
        'SQLite gebruikt een niet-toegestane database'
    );
});

test('een afwijkende werkelijke PDO driver wordt geweigerd', function () {
    $pdo = Mockery::mock(PDO::class);

    $pdo->shouldReceive('getAttribute')
        ->once()
        ->with(PDO::ATTR_DRIVER_NAME)
        ->andReturn('mysql');

    expect(fn () => GuardedConnectionFactory::assertActualPdoIdentity(
        $pdo,
        $this->sqliteConfiguration
    ))->toThrow(
        RuntimeException::class,
        'onverwachte SQLite PDO-driver'
    );
});

test('een ontbrekende SQLite hoofddatabase wordt geweigerd', function () {
    $statement = Mockery::mock(PDOStatement::class);

    $statement->shouldReceive('fetchAll')
        ->once()
        ->with(PDO::FETCH_ASSOC)
        ->andReturn([]);

    $statement->shouldReceive('closeCursor')
        ->once()
        ->andReturn(true);

    $pdo = Mockery::mock(PDO::class);

    $pdo->shouldReceive('getAttribute')
        ->once()
        ->with(PDO::ATTR_DRIVER_NAME)
        ->andReturn('sqlite');

    $pdo->shouldReceive('query')
        ->once()
        ->with('PRAGMA database_list')
        ->andReturn($statement);

    expect(fn () => GuardedConnectionFactory::assertActualPdoIdentity(
        $pdo,
        $this->sqliteConfiguration
    ))->toThrow(
        RuntimeException::class,
        'SQLite-hoofddatabase ontbreekt'
    );
});

test('een mislukte SQLite identiteitscontrole wordt geweigerd', function () {
    $pdo = Mockery::mock(PDO::class);

    $pdo->shouldReceive('getAttribute')
        ->once()
        ->with(PDO::ATTR_DRIVER_NAME)
        ->andReturn('sqlite');

    $pdo->shouldReceive('query')
        ->once()
        ->with('PRAGMA database_list')
        ->andReturn(false);

    expect(fn () => GuardedConnectionFactory::assertActualPdoIdentity(
        $pdo,
        $this->sqliteConfiguration
    ))->toThrow(
        RuntimeException::class,
        'SQLite-identiteit kan niet worden gecontroleerd'
    );
});

/*
|--------------------------------------------------------------------------
| C. Bestaande Laravel-verbindingen
|--------------------------------------------------------------------------
*/

test('een geldige bestaande Laravel verbinding wordt geaccepteerd', function () {
    $connection = ($this->createExistingConnection)();

    expect(fn () => GuardedConnectionFactory::assertSafeExistingConnection(
        $connection
    ))->not->toThrow(RuntimeException::class);
});

test('een afwijkende databasenaam wordt geweigerd', function () {
    $connection = ($this->createExistingConnection)();

    $connection->setDatabaseName('afwijkende_testdatabase');

    expect(fn () => GuardedConnectionFactory::assertSafeExistingConnection(
        $connection
    ))->toThrow(
        RuntimeException::class,
        'afwijkende databasenaam'
    );
});

test('een onveilige bestaande verbindingsconfiguratie wordt geweigerd', function () {
    $configuration = $this->sqliteConfiguration;

    $configuration['database'] = 'ongeldige_testdatabase';

    $connection = new SQLiteConnection(
        ($this->createMemoryPdo)(),
        'ongeldige_testdatabase',
        '',
        $configuration
    );

    expect(fn () => GuardedConnectionFactory::assertSafeExistingConnection(
        $connection
    ))->toThrow(
        RuntimeException::class,
        'uitsluitend SQLite :memory:'
    );
});

test('een onveilige bestaande PDO instantie wordt geweigerd', function () {
    $pdo = ($this->createMemoryPdo)();

    $pdo->exec("ATTACH DATABASE ':memory:' AS extra_database");

    $connection = ($this->createExistingConnection)($pdo);

    expect(fn () => GuardedConnectionFactory::assertSafeExistingConnection(
        $connection
    ))->toThrow(
        RuntimeException::class,
        'SQLite gebruikt een niet-toegestane database'
    );
});

test('een ongeldige bestaande PDO instantie wordt geweigerd', function () {
    $connection = ($this->createExistingConnection)();

    $connection->setPdo(new stdClass);

    expect(fn () => GuardedConnectionFactory::assertSafeExistingConnection(
        $connection
    ))->toThrow(
        RuntimeException::class,
        'ongeldige bestaande PDO-instantie'
    );
});

test('een uitgestelde hoofdverbinding wordt niet voortijdig geopend', function () {
    $resolver = static function (): PDO {
        throw new LogicException(
            'De uitgestelde hoofdverbinding mag niet worden geopend.'
        );
    };

    $connection = ($this->createExistingConnection)($resolver);

    GuardedConnectionFactory::assertSafeExistingConnection(
        $connection
    );

    expect($connection->getRawPdo())->toBe($resolver);
});

test('een uitgestelde read verbinding wordt niet voortijdig geopend', function () {
    $connection = ($this->createExistingConnection)();

    $resolver = static function (): PDO {
        throw new LogicException(
            'De uitgestelde read-verbinding mag niet worden geopend.'
        );
    };

    $connection->setReadPdo($resolver);

    GuardedConnectionFactory::assertSafeExistingConnection(
        $connection
    );

    expect($connection->getRawReadPdo())->toBe($resolver);
});

test('een uitgestelde direct verbinding wordt niet voortijdig geopend', function () {
    $connection = ($this->createExistingConnection)();

    $resolver = static function (): PDO {
        throw new LogicException(
            'De uitgestelde direct-verbinding mag niet worden geopend.'
        );
    };

    $connection->setDirectPdo($resolver);

    GuardedConnectionFactory::assertSafeExistingConnection(
        $connection
    );

    expect($connection->getRawDirectPdo())->toBe($resolver);
});

test('dezelfde PDO instantie wordt slechts eenmaal gecontroleerd', function () {
    $statement = Mockery::mock(PDOStatement::class);

    $statement->shouldReceive('fetchAll')
        ->once()
        ->with(PDO::FETCH_ASSOC)
        ->andReturn([
            [
                'name' => 'main',
                'file' => '',
            ],
        ]);

    $statement->shouldReceive('closeCursor')
        ->once()
        ->andReturn(true);

    $pdo = Mockery::mock(PDO::class);

    $pdo->shouldReceive('getAttribute')
        ->once()
        ->with(PDO::ATTR_DRIVER_NAME)
        ->andReturn('sqlite');

    $pdo->shouldReceive('query')
        ->once()
        ->with('PRAGMA database_list')
        ->andReturn($statement);

    $connection = ($this->createExistingConnection)($pdo);

    $connection->setReadPdo($pdo);
    $connection->setDirectPdo($pdo);

    expect(fn () => GuardedConnectionFactory::assertSafeExistingConnection(
        $connection
    ))->not->toThrow(RuntimeException::class);
});

test('een onveilige read PDO verbinding wordt geweigerd', function () {
    $connection = ($this->createExistingConnection)();

    $pdo = ($this->createMemoryPdo)();

    $pdo->exec("ATTACH DATABASE ':memory:' AS extra_database");

    $connection->setReadPdo($pdo);

    expect(fn () => GuardedConnectionFactory::assertSafeExistingConnection(
        $connection
    ))->toThrow(
        RuntimeException::class,
        'SQLite gebruikt een niet-toegestane database'
    );
});

test('een onveilige direct PDO verbinding wordt geweigerd', function () {
    $connection = ($this->createExistingConnection)();

    $pdo = ($this->createMemoryPdo)();

    $pdo->exec("ATTACH DATABASE ':memory:' AS extra_database");

    $connection->setDirectPdo($pdo);

    expect(fn () => GuardedConnectionFactory::assertSafeExistingConnection(
        $connection
    ))->toThrow(
        RuntimeException::class,
        'SQLite gebruikt een niet-toegestane database'
    );
});

/*
|--------------------------------------------------------------------------
| D. Beveiligingscallbacks
|--------------------------------------------------------------------------
*/

test('een query op een veilige verbinding wordt toegestaan', function () {
    $connection = $this->factory->make(
        $this->sqliteConfiguration,
        'sqlite'
    );

    $result = $connection->selectOne('SELECT 1 AS test_value');

    expect((int) $result->test_value)->toBe(1);
});

test('een query na wijziging van de databasenaam wordt geweigerd', function () {
    $connection = $this->factory->make(
        $this->sqliteConfiguration,
        'sqlite'
    );

    $connection->setDatabaseName('afwijkende_testdatabase');

    expect(fn () => $connection->selectOne('SELECT 1'))
        ->toThrow(
            RuntimeException::class,
            'afwijkende databasenaam'
        );
});

test('een query na het onveilig maken van de PDO instantie wordt geweigerd', function () {
    $connection = $this->factory->make(
        $this->sqliteConfiguration,
        'sqlite'
    );

    $connection->getPdo()->exec(
        "ATTACH DATABASE ':memory:' AS extra_database"
    );

    expect(fn () => $connection->selectOne('SELECT 1'))
        ->toThrow(
            RuntimeException::class,
            'SQLite gebruikt een niet-toegestane database'
        );
});

test('een transactie op een veilige verbinding wordt toegestaan', function () {
    $connection = $this->factory->make(
        $this->sqliteConfiguration,
        'sqlite'
    );

    $connection->beginTransaction();

    try {
        expect($connection->transactionLevel())->toBe(1);
    } finally {
        $connection->rollBack();
    }

    expect($connection->transactionLevel())->toBe(0);
});

test('een transactie na wijziging van de databasenaam wordt geweigerd', function () {
    $connection = $this->factory->make(
        $this->sqliteConfiguration,
        'sqlite'
    );

    $connection->setDatabaseName('afwijkende_testdatabase');

    expect(fn () => $connection->beginTransaction())
        ->toThrow(
            RuntimeException::class,
            'afwijkende databasenaam'
        );

    expect($connection->transactionLevel())->toBe(0);
});

test('een transactie na het onveilig maken van de PDO instantie wordt geweigerd', function () {
    $connection = $this->factory->make(
        $this->sqliteConfiguration,
        'sqlite'
    );

    $connection->getPdo()->exec(
        "ATTACH DATABASE ':memory:' AS extra_database"
    );

    expect(fn () => $connection->beginTransaction())
        ->toThrow(
            RuntimeException::class,
            'SQLite gebruikt een niet-toegestane database'
        );

    expect($connection->transactionLevel())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| E. Gesimuleerde MariaDB-identiteitscontrole
|--------------------------------------------------------------------------
*/

test('een geldige gesimuleerde MariaDB identiteit wordt geaccepteerd', function () {
    ($this->setMariaDbPermission)('1');

    $statement = Mockery::mock(PDOStatement::class);

    $statement->shouldReceive('fetch')
        ->once()
        ->with(PDO::FETCH_ASSOC)
        ->andReturn([
            'database_name' => TestDatabaseGuard::ALLOWED_MARIADB_DATABASE,
            'authenticated_user' => TestDatabaseGuard::ALLOWED_MARIADB_USERNAME.'@localhost',
        ]);

    $statement->shouldReceive('closeCursor')
        ->once()
        ->andReturn(true);

    $pdo = Mockery::mock(PDO::class);

    $pdo->shouldReceive('getAttribute')
        ->once()
        ->with(PDO::ATTR_DRIVER_NAME)
        ->andReturn('mysql');

    $pdo->shouldReceive('query')
        ->once()
        ->with(
            'SELECT DATABASE() AS database_name, '
            .'CURRENT_USER() AS authenticated_user'
        )
        ->andReturn($statement);

    expect(fn () => GuardedConnectionFactory::assertActualPdoIdentity(
        $pdo,
        $this->mariaDbConfiguration
    ))->not->toThrow(RuntimeException::class);
});

test('een afwijkende gesimuleerde MariaDB databasenaam wordt geweigerd', function () {
    ($this->setMariaDbPermission)('1');

    $statement = Mockery::mock(PDOStatement::class);

    $statement->shouldReceive('fetch')
        ->once()
        ->with(PDO::FETCH_ASSOC)
        ->andReturn([
            'database_name' => 'afwijkende_testdatabase',
            'authenticated_user' => TestDatabaseGuard::ALLOWED_MARIADB_USERNAME.'@localhost',
        ]);

    $statement->shouldReceive('closeCursor')
        ->once()
        ->andReturn(true);

    $pdo = Mockery::mock(PDO::class);

    $pdo->shouldReceive('getAttribute')
        ->once()
        ->with(PDO::ATTR_DRIVER_NAME)
        ->andReturn('mysql');

    $pdo->shouldReceive('query')
        ->once()
        ->with(
            'SELECT DATABASE() AS database_name, '
            .'CURRENT_USER() AS authenticated_user'
        )
        ->andReturn($statement);

    expect(fn () => GuardedConnectionFactory::assertActualPdoIdentity(
        $pdo,
        $this->mariaDbConfiguration
    ))->toThrow(
        RuntimeException::class,
        'niet-toegestane combinatie van MariaDB-database en testgebruiker'
    );
});

test('een afwijkende gesimuleerde MariaDB gebruiker wordt geweigerd', function () {
    ($this->setMariaDbPermission)('1');

    $statement = Mockery::mock(PDOStatement::class);

    $statement->shouldReceive('fetch')
        ->once()
        ->with(PDO::FETCH_ASSOC)
        ->andReturn([
            'database_name' => TestDatabaseGuard::ALLOWED_MARIADB_DATABASE,
            'authenticated_user' => 'afwijkende_testgebruiker@localhost',
        ]);

    $statement->shouldReceive('closeCursor')
        ->once()
        ->andReturn(true);

    $pdo = Mockery::mock(PDO::class);

    $pdo->shouldReceive('getAttribute')
        ->once()
        ->with(PDO::ATTR_DRIVER_NAME)
        ->andReturn('mysql');

    $pdo->shouldReceive('query')
        ->once()
        ->with(
            'SELECT DATABASE() AS database_name, '
            .'CURRENT_USER() AS authenticated_user'
        )
        ->andReturn($statement);

    expect(fn () => GuardedConnectionFactory::assertActualPdoIdentity(
        $pdo,
        $this->mariaDbConfiguration
    ))->toThrow(
        RuntimeException::class,
        'niet-toegestane combinatie van MariaDB-database en testgebruiker'
    );
});

test('een ontbrekende gesimuleerde MariaDB identiteit wordt geweigerd', function () {
    ($this->setMariaDbPermission)('1');

    $statement = Mockery::mock(PDOStatement::class);

    $statement->shouldReceive('fetch')
        ->once()
        ->with(PDO::FETCH_ASSOC)
        ->andReturn(false);

    $statement->shouldReceive('closeCursor')
        ->once()
        ->andReturn(true);

    $pdo = Mockery::mock(PDO::class);

    $pdo->shouldReceive('getAttribute')
        ->once()
        ->with(PDO::ATTR_DRIVER_NAME)
        ->andReturn('mysql');

    $pdo->shouldReceive('query')
        ->once()
        ->with(
            'SELECT DATABASE() AS database_name, '
            .'CURRENT_USER() AS authenticated_user'
        )
        ->andReturn($statement);

    expect(fn () => GuardedConnectionFactory::assertActualPdoIdentity(
        $pdo,
        $this->mariaDbConfiguration
    ))->toThrow(
        RuntimeException::class,
        'MariaDB-identiteit ontbreekt'
    );
});

test('een mislukte gesimuleerde MariaDB identiteitscontrole wordt geweigerd', function () {
    ($this->setMariaDbPermission)('1');

    $pdo = Mockery::mock(PDO::class);

    $pdo->shouldReceive('getAttribute')
        ->once()
        ->with(PDO::ATTR_DRIVER_NAME)
        ->andReturn('mysql');

    $pdo->shouldReceive('query')
        ->once()
        ->with(
            'SELECT DATABASE() AS database_name, '
            .'CURRENT_USER() AS authenticated_user'
        )
        ->andReturn(false);

    expect(fn () => GuardedConnectionFactory::assertActualPdoIdentity(
        $pdo,
        $this->mariaDbConfiguration
    ))->toThrow(
        RuntimeException::class,
        'MariaDB-identiteit kan niet worden gecontroleerd'
    );
});
