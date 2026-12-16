<?php

declare(strict_types=1);

namespace Tests\Support;

use PDO;
use RuntimeException;

final class TestMariaDbConfiguration
{
    private const PASSWORD_VARIABLE = 'TEST_MARIADB_PASSWORD';

    /**
     * Stel een zelfstandige, beveiligde MariaDB-testconfiguratie
     * samen zonder de ontwikkelingsconfiguratie over te nemen.
     *
     * @return array<string, mixed>
     */
    public static function make(
        string $driver = 'mysql',
        string $profile = 'timestamp'
    ): array {
        if (! TestEnvironmentGuard::mariaDbTestsEnabled()) {
            throw new RuntimeException(
                'Testbeveiliging: MariaDB-integratietests '
                .'zijn niet expliciet toegestaan.'
            );
        }

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige MariaDB-testdriver.'
            );
        }

        $profiles = [
            'timestamp' => [
                'database' => TestDatabaseGuard::ALLOWED_MARIADB_DATABASE,
                'username' => TestDatabaseGuard::ALLOWED_MARIADB_USERNAME,
                'password_variable' => self::PASSWORD_VARIABLE,
            ],
            'images' => [
                'database' => TestDatabaseGuard::ALLOWED_IMAGES_MARIADB_DATABASE,
                'username' => TestDatabaseGuard::ALLOWED_IMAGES_MARIADB_USERNAME,
                'password_variable' => 'TEST_IMAGES_MARIADB_PASSWORD',
            ],
        ];

        if (! isset($profiles[$profile])) {
            throw new RuntimeException(
                'Testbeveiliging: onbekend MariaDB-testprofiel.'
            );
        }

        $selectedProfile = $profiles[$profile];

        $configuration = [
            'driver' => $driver,
            'url' => null,
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => $selectedProfile['database'],
            'username' => $selectedProfile['username'],
            'password' => self::resolvePassword(
                $selectedProfile['password_variable']
            ),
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
        ];

        TestDatabaseGuard::assertSafeMariaDbConfiguration(
            $configuration,
            true
        );

        return $configuration;
    }

    /**
     * Lees uitsluitend het afzonderlijke MariaDB-testwachtwoord.
     *
     * Tegenstrijdige omgevingswaarden worden geweigerd.
     */
    private static function resolvePassword(
        string $passwordVariable
    ): string {
        $values = [];

        $processValue = getenv($passwordVariable);

        if ($processValue !== false) {
            $values[] = $processValue;
        }

        foreach ([$_ENV, $_SERVER] as $environment) {
            if (array_key_exists(
                $passwordVariable,
                $environment
            )) {
                $values[] = $environment[$passwordVariable];
            }
        }

        if ($values === []) {
            throw new RuntimeException(
                'Testbeveiliging: het afzonderlijke '
                .'MariaDB-testwachtwoord ontbreekt.'
            );
        }

        foreach ($values as $value) {
            TestDatabaseGuard::assertMariaDbPasswordPresent(
                $value
            );
        }

        $password = $values[0];

        foreach ($values as $value) {
            if ($value !== $password) {
                throw new RuntimeException(
                    'Testbeveiliging: tegenstrijdige '
                    .'MariaDB-testwachtwoorden.'
                );
            }
        }

        if (! is_string($password)) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldig MariaDB-testwachtwoord.'
            );
        }

        return $password;
    }
}
