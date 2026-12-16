<?php

declare(strict_types=1);

use Tests\Support\TestMariaDbConfiguration;

beforeEach(function () {
    $this->mariaDbEnvironmentVariableNames = [
        'RUN_MARIADB_TESTS',
        'TEST_MARIADB_PASSWORD',
        'TEST_IMAGES_MARIADB_PASSWORD',
    ];

    $this->originalEnvironment = [];

    foreach ($this->mariaDbEnvironmentVariableNames as $variable) {
        $this->originalEnvironment[$variable] = [
            'process' => getenv($variable),
            'env_exists' => array_key_exists($variable, $_ENV),
            'env' => $_ENV[$variable] ?? null,
            'server_exists' => array_key_exists($variable, $_SERVER),
            'server' => $_SERVER[$variable] ?? null,
        ];

        putenv($variable);

        unset($_ENV[$variable], $_SERVER[$variable]);
    }

    $this->setEnvironmentVariable = static function (
        string $variable,
        string $value
    ): void {
        putenv("{$variable}={$value}");

        $_ENV[$variable] = $value;
        $_SERVER[$variable] = $value;
    };

    ($this->setEnvironmentVariable)('RUN_MARIADB_TESTS', '1');

    ($this->setEnvironmentVariable)(
        'TEST_MARIADB_PASSWORD',
        'simulated-timestamp-password'
    );

    ($this->setEnvironmentVariable)(
        'TEST_IMAGES_MARIADB_PASSWORD',
        'simulated-images-password'
    );
});

afterEach(function () {
    foreach ($this->originalEnvironment as $variable => $original) {
        if ($original['process'] === false) {
            putenv($variable);
        } else {
            putenv("{$variable}={$original['process']}");
        }

        if ($original['env_exists']) {
            $_ENV[$variable] = $original['env'];
        } else {
            unset($_ENV[$variable]);
        }

        if ($original['server_exists']) {
            $_SERVER[$variable] = $original['server'];
        } else {
            unset($_SERVER[$variable]);
        }
    }
});

/*
|--------------------------------------------------------------------------
| MariaDB-testprofielen
|--------------------------------------------------------------------------
*/

test('het standaardprofiel gebruikt de bestaande timestampdatabase', function () {
    $configuration = TestMariaDbConfiguration::make();

    expect($configuration)
        ->driver->toBe('mysql')
        ->database->toBe('postzegels_timestamp_test')
        ->username->toBe('postzegels_test')
        ->password->toBe('simulated-timestamp-password');
});

test('het images profiel gebruikt de afzonderlijke afbeeldingsdatabase', function () {
    $configuration = TestMariaDbConfiguration::make(
        profile: 'images'
    );

    expect($configuration)
        ->database->toBe('postzegels_images_test')
        ->username->toBe('postzegels_images_test')
        ->password->toBe('simulated-images-password');
});

test('de bestaande positionele driverparameter blijft ondersteund', function () {
    $configuration = TestMariaDbConfiguration::make('mariadb');

    expect($configuration)
        ->driver->toBe('mariadb')
        ->database->toBe('postzegels_timestamp_test');
});

test('een onbekend MariaDB-testprofiel wordt geweigerd', function () {
    expect(fn () => TestMariaDbConfiguration::make(
        profile: 'unknown'
    ))->toThrow(
        RuntimeException::class,
        'onbekend MariaDB-testprofiel'
    );
});

test('een onbekende MariaDB-testdriver wordt geweigerd', function () {
    expect(fn () => TestMariaDbConfiguration::make(
        driver: 'pgsql'
    ))->toThrow(
        RuntimeException::class,
        'ongeldige MariaDB-testdriver'
    );
});

test('MariaDB-testprofielen vereisen expliciete toestemming', function (
    string $profile
) {
    ($this->setEnvironmentVariable)('RUN_MARIADB_TESTS', '0');

    expect(fn () => TestMariaDbConfiguration::make(
        profile: $profile
    ))->toThrow(
        RuntimeException::class,
        'zijn niet expliciet toegestaan'
    );
})->with([
    'timestamp',
    'images',
]);

/*
|--------------------------------------------------------------------------
| Gescheiden wachtwoorden
|--------------------------------------------------------------------------
*/

test('het images profiel neemt nooit het timestampwachtwoord over', function () {
    putenv('TEST_IMAGES_MARIADB_PASSWORD');

    unset(
        $_ENV['TEST_IMAGES_MARIADB_PASSWORD'],
        $_SERVER['TEST_IMAGES_MARIADB_PASSWORD']
    );

    expect(fn () => TestMariaDbConfiguration::make(
        profile: 'images'
    ))->toThrow(
        RuntimeException::class,
        'MariaDB-testwachtwoord ontbreekt'
    );
});

test('het timestampprofiel neemt nooit het images wachtwoord over', function () {
    putenv('TEST_MARIADB_PASSWORD');

    unset(
        $_ENV['TEST_MARIADB_PASSWORD'],
        $_SERVER['TEST_MARIADB_PASSWORD']
    );

    expect(fn () => TestMariaDbConfiguration::make(
        profile: 'timestamp'
    ))->toThrow(
        RuntimeException::class,
        'MariaDB-testwachtwoord ontbreekt'
    );
});

test('tegenstrijdige images wachtwoorden worden geweigerd', function () {
    $_ENV['TEST_IMAGES_MARIADB_PASSWORD'] = 'conflicting-password';

    expect(fn () => TestMariaDbConfiguration::make(
        profile: 'images'
    ))->toThrow(
        RuntimeException::class,
        'tegenstrijdige MariaDB-testwachtwoorden'
    );
});

test('tegenstrijdige timestampwachtwoorden worden geweigerd', function () {
    $_SERVER['TEST_MARIADB_PASSWORD'] = 'conflicting-password';

    expect(fn () => TestMariaDbConfiguration::make(
        profile: 'timestamp'
    ))->toThrow(
        RuntimeException::class,
        'tegenstrijdige MariaDB-testwachtwoorden'
    );
});

test('het images wachtwoord kan uitsluitend uit ENV worden gelezen', function () {
    putenv('TEST_IMAGES_MARIADB_PASSWORD');

    unset($_SERVER['TEST_IMAGES_MARIADB_PASSWORD']);

    $configuration = TestMariaDbConfiguration::make(
        profile: 'images'
    );

    expect($configuration['password'])
        ->toBe('simulated-images-password');
});

test('het images wachtwoord kan uitsluitend uit SERVER worden gelezen', function () {
    putenv('TEST_IMAGES_MARIADB_PASSWORD');

    unset($_ENV['TEST_IMAGES_MARIADB_PASSWORD']);

    $configuration = TestMariaDbConfiguration::make(
        profile: 'images'
    );

    expect($configuration['password'])
        ->toBe('simulated-images-password');
});

/*
|--------------------------------------------------------------------------
| Veilige verbindingsinstellingen
|--------------------------------------------------------------------------
*/

test('beide MariaDB-testprofielen gebruiken veilige verbindingsinstellingen', function (
    string $profile
) {
    $configuration = TestMariaDbConfiguration::make(
        profile: $profile
    );

    expect($configuration)
        ->host->toBe('127.0.0.1')
        ->port->toBe(3306)
        ->url->toBeNull()
        ->unix_socket->toBe('')
        ->charset->toBe('utf8mb4')
        ->collation->toBe('utf8mb4_unicode_ci')
        ->timezone->toBe('+00:00')
        ->strict->toBeTrue();

    expect($configuration['options'][PDO::ATTR_PERSISTENT])
        ->toBeFalse();
})->with([
    'timestamp',
    'images',
]);
