<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Foundation\Application;
use Tests\Support\GuardedConnectionFactory;
use Tests\Support\GuardedDatabaseManager;
use Tests\Support\TestDatabaseGuard;

beforeEach(function () {
    $this->app = new Application(sys_get_temp_dir());

    $this->app->instance('config', new Repository([
        'database' => [
            'default' => 'sqlite',
            'connections' => [
                'sqlite' => [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                    'prefix' => '',
                    'foreign_key_constraints' => true,
                ],
            ],
        ],
    ]));

    $this->factory = new GuardedConnectionFactory(
        $this->app
    );

    $this->manager = new GuardedDatabaseManager(
        $this->app,
        $this->factory
    );

    $this->originalMariaDbEnvironment = [
        'process' => getenv('RUN_MARIADB_TESTS'),
        'env_exists' => array_key_exists('RUN_MARIADB_TESTS', $_ENV),
        'env' => $_ENV['RUN_MARIADB_TESTS'] ?? null,
        'server_exists' => array_key_exists('RUN_MARIADB_TESTS', $_SERVER),
        'server' => $_SERVER['RUN_MARIADB_TESTS'] ?? null,
    ];

    $this->setMariaDbPermission = static function (
        string $value
    ): void {
        putenv('RUN_MARIADB_TESTS='.$value);

        $_ENV['RUN_MARIADB_TESTS'] = $value;
        $_SERVER['RUN_MARIADB_TESTS'] = $value;
    };

    ($this->setMariaDbPermission)('0');

    $this->mariaDbConfiguration = static function (
        string $profile
    ): array {
        $profiles = [
            'timestamp' => [
                'database' => TestDatabaseGuard::ALLOWED_MARIADB_DATABASE,
                'username' => TestDatabaseGuard::ALLOWED_MARIADB_USERNAME,
                'password' => 'simulated-timestamp-password',
            ],
            'images' => [
                'database' => TestDatabaseGuard::ALLOWED_IMAGES_MARIADB_DATABASE,
                'username' => TestDatabaseGuard::ALLOWED_IMAGES_MARIADB_USERNAME,
                'password' => 'simulated-images-password',
            ],
        ];

        if (! isset($profiles[$profile])) {
            throw new RuntimeException('Onbekend testprofiel.');
        }

        return array_merge($profiles[$profile], [
            'driver' => 'mariadb',
            'url' => null,
            'host' => '127.0.0.1',
            'port' => 3306,
            'unix_socket' => '',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'timezone' => '+00:00',
            'engine' => null,
            'options' => [
                PDO::ATTR_PERSISTENT => false,
            ],
        ]);
    };
});

afterEach(function () {
    if (isset($this->manager)) {
        $this->manager->disconnect('sqlite');
    }

    $original = $this->originalMariaDbEnvironment;

    if ($original['process'] === false) {
        putenv('RUN_MARIADB_TESTS');
    } else {
        putenv('RUN_MARIADB_TESTS='.$original['process']);
    }

    if ($original['env_exists']) {
        $_ENV['RUN_MARIADB_TESTS'] = $original['env'];
    } else {
        unset($_ENV['RUN_MARIADB_TESTS']);
    }

    if ($original['server_exists']) {
        $_SERVER['RUN_MARIADB_TESTS'] = $original['server'];
    } else {
        unset($_SERVER['RUN_MARIADB_TESTS']);
    }
});

/*
|--------------------------------------------------------------------------
| Constructorbeveiliging
|--------------------------------------------------------------------------
*/

test('een beveiligde connection factory wordt geaccepteerd', function () {
    expect($this->manager)
        ->toBeInstanceOf(GuardedDatabaseManager::class);
});

test('een onbeveiligde connection factory wordt geweigerd', function () {
    $factory = new ConnectionFactory($this->app);

    expect(fn () => new GuardedDatabaseManager(
        $this->app,
        $factory
    ))->toThrow(
        RuntimeException::class,
        'vereist de beveiligde verbindingsfactory'
    );
});

/*
|--------------------------------------------------------------------------
| Standaarddatabaseverbinding
|--------------------------------------------------------------------------
*/

test('de standaarddatabaseverbinding is SQLite', function () {
    expect($this->manager->getDefaultConnection())
        ->toBe('sqlite');
});

test('een veilige SQLite verbinding wordt geaccepteerd', function () {
    $connection = $this->manager->connection('sqlite');

    expect($connection->getDatabaseName())
        ->toBe(':memory:')
        ->and($connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME))
        ->toBe('sqlite');
});

test('een onbekende databaseverbinding wordt geweigerd', function () {
    expect(fn () => $this->manager->connection('unknown'))
        ->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Dynamische MariaDB-verbindingen
|--------------------------------------------------------------------------
*/

test('een veilige timestampverbinding kan dynamisch worden opgebouwd', function () {
    ($this->setMariaDbPermission)('1');

    $config = ($this->mariaDbConfiguration)('timestamp');

    $connection = $this->manager->build($config);

    expect($connection->getDriverName())
        ->toBe('mariadb')
        ->and($connection->getDatabaseName())
        ->toBe('postzegels_timestamp_test')
        ->and($connection->getConfig()['username'])
        ->toBe('postzegels_test');
});

test('een veilige images verbinding kan dynamisch worden opgebouwd', function () {
    ($this->setMariaDbPermission)('1');

    $config = ($this->mariaDbConfiguration)('images');

    $connection = $this->manager->build($config);

    expect($connection->getDriverName())
        ->toBe('mariadb')
        ->and($connection->getDatabaseName())
        ->toBe('postzegels_images_test')
        ->and($connection->getConfig()['username'])
        ->toBe('postzegels_images_test');
});

test('een dynamische MariaDB verbinding zonder expliciete toestemming wordt geweigerd', function () {
    ($this->setMariaDbPermission)('0');

    $config = ($this->mariaDbConfiguration)('images');

    expect(fn () => $this->manager->build($config))
        ->toThrow(
            RuntimeException::class,
            'zijn niet expliciet toegestaan'
        );
});

test('een veilige timestampverbinding kan rechtstreeks worden gekoppeld', function () {
    ($this->setMariaDbPermission)('1');

    $config = ($this->mariaDbConfiguration)('timestamp');

    $connection = $this->manager->connectUsing(
        'timestamp_direct',
        $config
    );

    expect($connection->getDriverName())
        ->toBe('mariadb')
        ->and($connection->getDatabaseName())
        ->toBe('postzegels_timestamp_test');
});

test('een veilige images verbinding kan rechtstreeks worden gekoppeld', function () {
    ($this->setMariaDbPermission)('1');

    $config = ($this->mariaDbConfiguration)('images');

    $connection = $this->manager->connectUsing(
        'images_direct',
        $config
    );

    expect($connection->getDriverName())
        ->toBe('mariadb')
        ->and($connection->getDatabaseName())
        ->toBe('postzegels_images_test');
});

test('een rechtstreekse MariaDB verbinding zonder toestemming wordt geweigerd', function () {
    ($this->setMariaDbPermission)('0');

    $config = ($this->mariaDbConfiguration)('images');

    expect(fn () => $this->manager->connectUsing(
        'images_direct',
        $config
    ))->toThrow(
        RuntimeException::class,
        'zijn niet expliciet toegestaan'
    );
});

test('een dynamische verbinding met een afwijkende database wordt geweigerd', function () {
    ($this->setMariaDbPermission)('1');

    $config = ($this->mariaDbConfiguration)('images');

    $config['database'] = 'postzegels';

    expect(fn () => $this->manager->build($config))
        ->toThrow(RuntimeException::class);
});

test('een dynamische verbinding met een afwijkende gebruiker wordt geweigerd', function () {
    ($this->setMariaDbPermission)('1');

    $config = ($this->mariaDbConfiguration)('images');

    $config['username'] = 'root';

    expect(fn () => $this->manager->build($config))
        ->toThrow(RuntimeException::class);
});

test('een dynamische verbinding met een afwijkende database en gebruiker wordt geweigerd', function () {
    ($this->setMariaDbPermission)('1');

    $config = ($this->mariaDbConfiguration)('timestamp');

    $config['database'] = 'postzegels_images_test';

    expect(fn () => $this->manager->connectUsing(
        'unsafe_connection',
        $config
    ))->toThrow(RuntimeException::class);
});

test('een dynamische verbinding met een afwijkende configuratienaam wordt geweigerd', function () {
    ($this->setMariaDbPermission)('1');

    $config = ($this->mariaDbConfiguration)('images');

    $config['name'] = 'another_connection';

    expect(fn () => $this->manager->connectUsing(
        'images_direct',
        $config
    ))->toThrow(
        RuntimeException::class,
        'configuratienaam wijkt af'
    );
});

test('een ongeldige dynamische verbindingsnaam wordt geweigerd', function () {
    ($this->setMariaDbPermission)('1');

    $config = ($this->mariaDbConfiguration)('images');

    expect(fn () => $this->manager->connectUsing(
        'images-direct',
        $config
    ))->toThrow(
        RuntimeException::class,
        'niet-toegestane databaseverbindingsnaam'
    );
});

/*
|--------------------------------------------------------------------------
| Wijzigen van de standaardverbinding
|--------------------------------------------------------------------------
*/

test('de veilige SQLite standaardverbinding blijft toegestaan', function () {
    expect(fn () => $this->manager->setDefaultConnection('sqlite'))
        ->not->toThrow(RuntimeException::class);

    expect($this->manager->getDefaultConnection())
        ->toBe('sqlite');
});

test('een MariaDB verbinding mag niet de standaardverbinding worden', function () {
    ($this->setMariaDbPermission)('1');

    expect(fn () => $this->manager->setDefaultConnection('timestamp'))
        ->toThrow(RuntimeException::class);
});

test('een onbekende standaardverbinding wordt geweigerd', function () {
    expect(fn () => $this->manager->setDefaultConnection('unknown'))
        ->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Opnieuw verbinden
|--------------------------------------------------------------------------
*/

test('een veilige SQLite verbinding kan opnieuw worden opgebouwd', function () {
    $connection = $this->manager->connection('sqlite');

    $this->manager->reconnect('sqlite');

    $reconnected = $this->manager->connection('sqlite');

    expect($reconnected->getDatabaseName())
        ->toBe(':memory:')
        ->and($reconnected->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME))
        ->toBe('sqlite');
});

test('een MariaDB verbinding zonder toestemming kan niet opnieuw worden opgebouwd', function () {
    ($this->setMariaDbPermission)('1');

    $config = ($this->mariaDbConfiguration)('images');

    $connection = $this->manager->build($config);

    ($this->setMariaDbPermission)('0');

    expect(fn () => $this->manager->reconnect(
        $connection->getName()
    ))->toThrow(RuntimeException::class);
});

test('een onbekende verbinding kan niet opnieuw worden opgebouwd', function () {
    expect(fn () => $this->manager->reconnect('unknown'))
        ->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Aangepaste database-extensies
|--------------------------------------------------------------------------
*/

test('aangepaste database-extensies worden geweigerd', function () {
    expect(fn () => $this->manager->extend(
        'mysql',
        fn () => null
    ))->toThrow(
        RuntimeException::class,
        'aangepaste database-extensies zijn niet toegestaan'
    );
});

test('aangepaste reconnect callbacks worden geweigerd', function () {
    expect(fn () => $this->manager->setReconnector(
        fn () => null
    ))->toThrow(
        RuntimeException::class,
        'aangepaste reconnect-callbacks zijn niet toegestaan'
    );
});
