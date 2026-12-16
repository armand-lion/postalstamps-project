<?php

use Tests\Support\TestDatabaseGuard;

beforeEach(function () {
    $this->sqliteConfiguration = [
        'driver' => 'sqlite',
        'database' => ':memory:',
    ];

    $this->mariaDbConfiguration = [
        'driver' => 'mysql',
        'host' => 'localhost',
        'port' => 3306,
        'database' => TestDatabaseGuard::ALLOWED_MARIADB_DATABASE,
        'username' => TestDatabaseGuard::ALLOWED_MARIADB_USERNAME,
        'password' => 'test-password',
    ];
});

/*
|--------------------------------------------------------------------------
| Standaarddatabaseverbinding
|--------------------------------------------------------------------------
*/

test('een veilige SQLite standaardverbinding wordt geaccepteerd', function () {
    expect(fn () => TestDatabaseGuard::assertSafeDefaultConnection([
        'default' => 'sqlite',
        'connections' => [
            'sqlite' => $this->sqliteConfiguration,
        ],
    ]))->not->toThrow(RuntimeException::class);
});

test('een andere standaarddatabaseverbinding wordt geweigerd', function (
    string $driver
) {
    expect(fn () => TestDatabaseGuard::assertSafeDefaultConnection([
        'default' => $driver,
        'connections' => [
            'sqlite' => $this->sqliteConfiguration,
        ],
    ]))->toThrow(RuntimeException::class);
})->with([
    'mysql',
    'mariadb',
    'pgsql',
    'sqlite3',
    '',
]);

test('een ontbrekende databaseverbinding wordt geweigerd', function () {
    expect(fn () => TestDatabaseGuard::assertSafeDefaultConnection([
        'default' => 'sqlite',
    ]))->toThrow(RuntimeException::class);
});

test('een ontbrekende SQLite-configuratie wordt geweigerd', function () {
    expect(fn () => TestDatabaseGuard::assertSafeDefaultConnection([
        'default' => 'sqlite',
        'connections' => [],
    ]))->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Algemene databaseconfiguratie
|--------------------------------------------------------------------------
*/

test('een veilige SQLite-configuratie wordt geaccepteerd', function () {
    expect(fn () => TestDatabaseGuard::assertSafeConnectionConfiguration(
        $this->sqliteConfiguration,
        false
    ))->not->toThrow(RuntimeException::class);
});

test('een onbekende databasedriver wordt geweigerd', function (
    string $driver
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['driver' => $driver]
    );

    expect(fn () => TestDatabaseGuard::assertSafeConnectionConfiguration(
        $configuration,
        false
    ))->toThrow(RuntimeException::class);
})->with([
    'pgsql',
    'sqlsrv',
    'mongodb',
    '',
]);

test('een MariaDB-configuratie wordt zonder expliciete toestemming geweigerd', function () {
    expect(fn () => TestDatabaseGuard::assertSafeConnectionConfiguration(
        $this->mariaDbConfiguration,
        false
    ))->toThrow(RuntimeException::class);
});

test('een MariaDB-configuratie wordt met expliciete toestemming geaccepteerd', function () {
    expect(fn () => TestDatabaseGuard::assertSafeConnectionConfiguration(
        $this->mariaDbConfiguration,
        true
    ))->not->toThrow(RuntimeException::class);
});

test('beide toegestane MariaDB-drivers worden geaccepteerd', function (
    string $driver
) {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['driver' => $driver]
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->not->toThrow(RuntimeException::class);
})->with([
    'mysql',
    'mariadb',
]);

/*
|--------------------------------------------------------------------------
| SQLite-configuratie
|--------------------------------------------------------------------------
*/

test('uitsluitend SQLite in geheugen wordt geaccepteerd', function () {
    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $this->sqliteConfiguration
    ))->not->toThrow(RuntimeException::class);
});

test('SQLite-configuraties met een ander databasepad worden geweigerd', function (
    mixed $database
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['database' => $database]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->toThrow(RuntimeException::class);
})->with([
    'leeg' => [''],
    'bestand' => ['/tmp/postzegels.sqlite'],
    'relatief pad' => ['database.sqlite'],
    'null' => [null],
    'andere database' => ['postzegels'],
]);

test('een afwijkende SQLite-driver wordt geweigerd', function () {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['driver' => 'mysql']
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->toThrow(RuntimeException::class);
});

test('een database-URL in SQLite wordt geweigerd', function (
    mixed $url
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['url' => $url]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->toThrow(RuntimeException::class);
})->with([
    'database URL' => ['sqlite:///tmp/database.sqlite'],
    'alternatieve URL' => ['mysql://localhost/database'],
]);

test('lege en ontbrekende SQLite database-URLs worden geaccepteerd', function (
    mixed $url
) {
    $configuration = $this->sqliteConfiguration;

    if ($url !== null) {
        $configuration['url'] = $url;
    }

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->not->toThrow(RuntimeException::class);
})->with([
    'ontbrekend' => [null],
    'leeg' => [''],
]);

test('read write direct en pooled overrides worden geweigerd', function (
    string $key
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        [$key => null]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->toThrow(RuntimeException::class);
})->with([
    'read',
    'write',
    'direct',
    'pooled',
]);

test('SQLite staat geen aanvullende PDO-opties toe', function () {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['options' => [PDO::ATTR_TIMEOUT => 5]]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->toThrow(RuntimeException::class);
});

test('een lege SQLite PDO-optielijst wordt geaccepteerd', function () {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['options' => []]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->not->toThrow(RuntimeException::class);
});

test('onbekende SQLite-configuratievelden worden geweigerd', function () {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['onbekend_veld' => true]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| SQLite aanvullende instellingen
|--------------------------------------------------------------------------
*/

test('geldige SQLite busy timeouts worden geaccepteerd', function (
    int $timeout
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['busy_timeout' => $timeout]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->not->toThrow(RuntimeException::class);
})->with([
    0,
    1,
    5000,
    60000,
]);

test('ongeldige SQLite busy timeouts worden geweigerd', function (
    mixed $timeout
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['busy_timeout' => $timeout]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->toThrow(RuntimeException::class);
})->with([
    -1,
    60001,
    1.5,
    '5000',
]);

test('geldige SQLite journal modes worden geaccepteerd', function (
    mixed $mode
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['journal_mode' => $mode]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->not->toThrow(RuntimeException::class);
})->with([
    'MEMORY',
    null,
]);

test('een ongeldige SQLite journal mode wordt geweigerd', function (
    string $mode
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['journal_mode' => $mode]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->toThrow(RuntimeException::class);
})->with([
    'WAL',
    'DELETE',
    'memory',
]);

test('geldige SQLite synchronous instellingen worden geaccepteerd', function (
    mixed $value
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['synchronous' => $value]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->not->toThrow(RuntimeException::class);
})->with([
    'OFF',
    'NORMAL',
    'FULL',
    'EXTRA',
    null,
]);

test('ongeldige SQLite synchronous instellingen worden geweigerd', function (
    string $value
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['synchronous' => $value]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->toThrow(RuntimeException::class);
})->with([
    'OFFLINE',
    'normal',
    'UNKNOWN',
]);

test('geldige SQLite transaction modes worden geaccepteerd', function (
    string $mode
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['transaction_mode' => $mode]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->not->toThrow(RuntimeException::class);
})->with([
    'DEFERRED',
    'IMMEDIATE',
    'EXCLUSIVE',
]);

test('ongeldige SQLite transaction modes worden geweigerd', function (
    string $mode
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['transaction_mode' => $mode]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->toThrow(RuntimeException::class);
})->with([
    'deferred',
    'READ',
    'UNKNOWN',
]);

test('SQLite boolean instellingen worden gecontroleerd', function (
    mixed $value
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['foreign_key_constraints' => $value]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->toThrow(RuntimeException::class);
})->with([
    1,
    0,
    'true',
    null,
]);

/*
|--------------------------------------------------------------------------
| MariaDB database-identificatie
|--------------------------------------------------------------------------
*/

test('de toegestane MariaDB database wordt geaccepteerd', function () {
    expect(fn () => TestDatabaseGuard::assertAllowedMariaDbDatabase(
        'postzegels_timestamp_test'
    ))->not->toThrow(RuntimeException::class);
});

test('de afbeeldingsdatabase wordt geaccepteerd', function () {
    expect(fn () => TestDatabaseGuard::assertAllowedMariaDbDatabase(
        TestDatabaseGuard::ALLOWED_IMAGES_MARIADB_DATABASE
    ))->not->toThrow(RuntimeException::class);
});

test('andere MariaDB databases worden geweigerd', function (
    mixed $database
) {
    expect(fn () => TestDatabaseGuard::assertAllowedMariaDbDatabase(
        $database
    ))->toThrow(RuntimeException::class);
})->with([
    'productiedatabase' => ['postzegels'],
    'herstelbackup' => ['postzegels_incident_restore_20261205'],
    'lege database' => [''],
    'null' => [null],
]);

test('de afzonderlijke MariaDB testgebruiker wordt geaccepteerd', function () {
    expect(fn () => TestDatabaseGuard::assertAllowedMariaDbUsername(
        'postzegels_test'
    ))->not->toThrow(RuntimeException::class);
});

test('de afzonderlijke afbeeldingsdatabasegebruiker wordt geaccepteerd', function () {
    expect(fn () => TestDatabaseGuard::assertAllowedMariaDbUsername(
        TestDatabaseGuard::ALLOWED_IMAGES_MARIADB_USERNAME
    ))->not->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| MariaDB database-gebruikercombinaties
|--------------------------------------------------------------------------
*/

test('beide toegestane MariaDB database-gebruikercombinaties worden geaccepteerd', function (
    string $database,
    string $username
) {
    expect(fn () => TestDatabaseGuard::assertAllowedMariaDbIdentity(
        $database,
        $username
    ))->not->toThrow(RuntimeException::class);
})->with([
    'timestampdatabase' => [
        TestDatabaseGuard::ALLOWED_MARIADB_DATABASE,
        TestDatabaseGuard::ALLOWED_MARIADB_USERNAME,
    ],
    'afbeeldingendatabase' => [
        TestDatabaseGuard::ALLOWED_IMAGES_MARIADB_DATABASE,
        TestDatabaseGuard::ALLOWED_IMAGES_MARIADB_USERNAME,
    ],
]);

test('niet-toegestane MariaDB database-gebruikercombinaties worden geweigerd', function (
    string $database,
    string $username
) {
    expect(fn () => TestDatabaseGuard::assertAllowedMariaDbIdentity(
        $database,
        $username
    ))->toThrow(RuntimeException::class);
})->with([
    'timestampdatabase met afbeeldingsgebruiker' => [
        TestDatabaseGuard::ALLOWED_MARIADB_DATABASE,
        TestDatabaseGuard::ALLOWED_IMAGES_MARIADB_USERNAME,
    ],
    'afbeeldingendatabase met timestampgebruiker' => [
        TestDatabaseGuard::ALLOWED_IMAGES_MARIADB_DATABASE,
        TestDatabaseGuard::ALLOWED_MARIADB_USERNAME,
    ],
    'productiedatabase' => [
        'postzegels',
        'root',
    ],
]);

test('andere MariaDB gebruikers worden geweigerd', function (
    mixed $username
) {
    expect(fn () => TestDatabaseGuard::assertAllowedMariaDbUsername(
        $username
    ))->toThrow(RuntimeException::class);
})->with([
    'root',
    'armand',
    'lege gebruiker' => [''],
    'null' => [null],
]);

/*
|--------------------------------------------------------------------------
| MariaDB host en verbinding
|--------------------------------------------------------------------------
*/

test('toegestane lokale MariaDB hosts worden geaccepteerd', function (
    string $host
) {
    expect(fn () => TestDatabaseGuard::assertAllowedMariaDbHost(
        $host
    ))->not->toThrow(RuntimeException::class);
})->with([
    'localhost',
    '127.0.0.1',
]);

test('niet lokale MariaDB hosts worden geweigerd', function (
    mixed $host
) {
    expect(fn () => TestDatabaseGuard::assertAllowedMariaDbHost(
        $host
    ))->toThrow(RuntimeException::class);
})->with([
    'remote.example.com',
    '192.168.1.10',
    '::1',
    '',
    null,
    127001,
]);

test('de standaard MariaDB poort wordt geaccepteerd', function (
    mixed $port
) {
    expect(fn () => TestDatabaseGuard::assertAllowedMariaDbPort(
        $port
    ))->not->toThrow(RuntimeException::class);
})->with([
    3306,
    '3306',
]);

test('andere MariaDB poorten worden geweigerd', function (
    mixed $port
) {
    expect(fn () => TestDatabaseGuard::assertAllowedMariaDbPort(
        $port
    ))->toThrow(RuntimeException::class);
})->with([
    3307,
    33060,
    '3307',
    '03306',
    '',
    null,
]);

test('een ontbrekend of leeg MariaDB socketpad wordt geaccepteerd', function (
    mixed $socket
) {
    expect(fn () => TestDatabaseGuard::assertAllowedMariaDbSocket(
        $socket
    ))->not->toThrow(RuntimeException::class);
})->with([
    null,
    '',
]);

test('een expliciet MariaDB socketpad wordt geweigerd', function (
    string $socket
) {
    expect(fn () => TestDatabaseGuard::assertAllowedMariaDbSocket(
        $socket
    ))->toThrow(RuntimeException::class);
})->with([
    '/var/run/mysqld/mysqld.sock',
    '/tmp/mysql.sock',
]);

test('een afzonderlijk MariaDB testwachtwoord wordt geaccepteerd', function () {
    expect(fn () => TestDatabaseGuard::assertMariaDbPasswordPresent(
        'test-password'
    ))->not->toThrow(RuntimeException::class);
});

test('een ontbrekend MariaDB wachtwoord wordt geweigerd', function (
    mixed $password
) {
    expect(fn () => TestDatabaseGuard::assertMariaDbPasswordPresent(
        $password
    ))->toThrow(RuntimeException::class);
})->with([
    '',
    null,
    12345,
]);

/*
|--------------------------------------------------------------------------
| Volledige MariaDB-configuratie
|--------------------------------------------------------------------------
*/

test('een veilige volledige MariaDB-configuratie wordt geaccepteerd', function () {
    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $this->mariaDbConfiguration,
        true
    ))->not->toThrow(RuntimeException::class);
});

test('een database-URL in MariaDB wordt geweigerd', function () {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['url' => 'mysql://localhost/postzegels']
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->toThrow(RuntimeException::class);
});

test('een read write override in MariaDB wordt geweigerd', function (
    string $key
) {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        [$key => null]
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->toThrow(RuntimeException::class);
})->with([
    'read',
    'write',
    'direct',
    'pooled',
]);

test('onbekende MariaDB configuratievelden worden geweigerd', function () {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['onbekend_veld' => true]
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->toThrow(RuntimeException::class);
});

test('de MariaDB persistente PDO optie uitschakelen wordt geaccepteerd', function () {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['options' => [PDO::ATTR_PERSISTENT => false]]
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->not->toThrow(RuntimeException::class);
});

test('persistente MariaDB PDO verbindingen worden geweigerd', function () {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['options' => [PDO::ATTR_PERSISTENT => true]]
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->toThrow(RuntimeException::class);
});

test('andere MariaDB PDO opties worden geweigerd', function () {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['options' => [PDO::ATTR_TIMEOUT => 5]]
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| MariaDB aanvullende instellingen
|--------------------------------------------------------------------------
*/

test('geldige MariaDB tijdzones worden geaccepteerd', function (
    ?string $timezone
) {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['timezone' => $timezone]
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->not->toThrow(RuntimeException::class);
})->with([
    'UTC',
    'SYSTEM',
    '+00:00',
    '+01:00',
    '+14:00',
    '-12:59',
    null,
]);

test('ongeldige MariaDB tijdzones worden geweigerd', function (
    mixed $timezone
) {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['timezone' => $timezone]
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->toThrow(RuntimeException::class);
})->with([
    '+14:01',
    '-13:00',
    '+01:60',
    '+99:99',
    'Europe/Amsterdam',
    'UTC+1',
    3600,
]);

test('toegestane MariaDB SQL modi worden geaccepteerd', function () {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        [
            'modes' => [
                'ONLY_FULL_GROUP_BY',
                'STRICT_TRANS_TABLES',
                'STRICT_ALL_TABLES',
                'NO_ZERO_IN_DATE',
                'NO_ZERO_DATE',
                'ERROR_FOR_DIVISION_BY_ZERO',
                'NO_ENGINE_SUBSTITUTION',
                'NO_AUTO_CREATE_USER',
            ],
        ]
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->not->toThrow(RuntimeException::class);
});

test('een lege MariaDB SQL moduslijst wordt geaccepteerd', function () {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['modes' => []]
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->not->toThrow(RuntimeException::class);
});

test('een onbekende MariaDB SQL modus wordt geweigerd', function () {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['modes' => ['UNSAFE_SQL_MODE']]
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->toThrow(RuntimeException::class);
});

test('een associatieve MariaDB SQL moduslijst wordt geweigerd', function () {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['modes' => ['mode' => 'STRICT_TRANS_TABLES']]
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->toThrow(RuntimeException::class);
});

test('geldige MariaDB charset en collation worden geaccepteerd', function () {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        [
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'engine' => 'InnoDB',
            'strict' => true,
            'isolation_level' => 'REPEATABLE READ',
        ]
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->not->toThrow(RuntimeException::class);
});

test('ongeldige MariaDB charset wordt geweigerd', function () {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['charset' => 'latin1']
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->toThrow(RuntimeException::class);
});

test('ongeldige MariaDB collation wordt geweigerd', function () {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['collation' => 'utf8mb4_bin']
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->toThrow(RuntimeException::class);
});

test('ongeldige MariaDB engine wordt geweigerd', function () {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['engine' => 'MyISAM']
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->toThrow(RuntimeException::class);
});

test('ongeldige MariaDB isolation level wordt geweigerd', function () {
    $configuration = array_merge(
        $this->mariaDbConfiguration,
        ['isolation_level' => 'READ UNCOMMITTED PLUS']
    );

    expect(fn () => TestDatabaseGuard::assertSafeMariaDbConfiguration(
        $configuration,
        true
    ))->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Gemeenschappelijke identificaties
|--------------------------------------------------------------------------
*/

test('veilige database identificaties worden geaccepteerd', function (
    string $identifier
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        [
            'name' => $identifier,
            'prefix' => $identifier,
        ]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->not->toThrow(RuntimeException::class);
})->with([
    'database',
    'test_database',
    '_database',
    'Database123',
]);

test('een lege database prefix wordt geaccepteerd', function () {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['prefix' => '']
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->not->toThrow(RuntimeException::class);
});

test('onveilige database identificaties worden geweigerd', function (
    mixed $identifier
) {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['name' => $identifier]
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->toThrow(RuntimeException::class);
})->with([
    '123database',
    'database-name',
    'database.name',
    'database name',
    '',
    null,
    123,
]);

test('ongeldige prefix indexes instellingen worden geweigerd', function () {
    $configuration = array_merge(
        $this->sqliteConfiguration,
        ['prefix_indexes' => 'true']
    );

    expect(fn () => TestDatabaseGuard::assertSafeSqliteConfiguration(
        $configuration
    ))->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Werkelijke MariaDB-identiteit
|--------------------------------------------------------------------------
*/

test('de werkelijk geselecteerde testdatabase en gebruiker worden geaccepteerd', function () {
    expect(fn () => TestDatabaseGuard::assertActualMariaDbIdentity(
        'postzegels_timestamp_test',
        'postzegels_test@localhost'
    ))->not->toThrow(RuntimeException::class);
});

test('de werkelijk geselecteerde images testdatabase en gebruiker worden geaccepteerd', function () {
    expect(fn () => TestDatabaseGuard::assertActualMariaDbIdentity(
        'postzegels_images_test',
        'postzegels_images_test@localhost'
    ))->not->toThrow(RuntimeException::class);
});

test('een verkeerde combinatie van MariaDB testdatabase en gebruiker wordt geweigerd', function (
    string $database,
    string $username
) {
    expect(fn () => TestDatabaseGuard::assertActualMariaDbIdentity(
        $database,
        $username
    ))->toThrow(RuntimeException::class);
})->with([
    'timestamp database met images gebruiker' => [
        'postzegels_timestamp_test',
        'postzegels_images_test@localhost',
    ],
    'images database met timestamp gebruiker' => [
        'postzegels_images_test',
        'postzegels_test@localhost',
    ],
]);

test('een andere werkelijk geselecteerde database wordt geweigerd', function () {
    expect(fn () => TestDatabaseGuard::assertActualMariaDbIdentity(
        'postzegels',
        'postzegels_test@localhost'
    ))->toThrow(RuntimeException::class);
});

test('een andere werkelijk geauthenticeerde gebruiker wordt geweigerd', function (
    string $username
) {
    expect(fn () => TestDatabaseGuard::assertActualMariaDbIdentity(
        'postzegels_timestamp_test',
        $username
    ))->toThrow(RuntimeException::class);
})->with([
    'root@localhost',
    'postzegels@localhost',
    'postzegels_test@127.0.0.1',
    'postzegels_test',
]);
