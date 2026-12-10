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
    public static function make(string $driver = 'mysql'): array
    {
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

        $configuration = [
            'driver' => $driver,
            'url' => null,
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => TestDatabaseGuard::ALLOWED_MARIADB_DATABASE,
            'username' => TestDatabaseGuard::ALLOWED_MARIADB_USERNAME,
            'password' => self::resolvePassword(),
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
    private static function resolvePassword(): string
    {
        $values = [];

        $processValue = getenv(self::PASSWORD_VARIABLE);

        if ($processValue !== false) {
            $values[] = $processValue;
        }

        foreach ([$_ENV, $_SERVER] as $environment) {
            if (array_key_exists(
                self::PASSWORD_VARIABLE,
                $environment
            )) {
                $values[] = $environment[self::PASSWORD_VARIABLE];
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
