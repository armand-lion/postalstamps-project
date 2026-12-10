<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class TestExecutionGuard
{
    private const PROHIBITED_ENVIRONMENT_VARIABLES = [
        'LARAVEL_PARALLEL_TESTING',
        'TEST_TOKEN',
        'UNIQUE_TEST_TOKEN',
        'PARATEST',
    ];

    private const PROHIBITED_ENVIRONMENT_PREFIXES = [
        'LARAVEL_PARALLEL_TESTING_',
        'PARATEST_',
    ];

    private const PROHIBITED_LONG_OPTIONS = [
        '--parallel',
        '--processes',
        '--runner',
        '--functional',
        '--configuration',
        '--no-configuration',
        '--bootstrap',
        '--no-bootstrap',
        '--process-isolation',
        '--env',
        '--mutate',
        '--shard',
        '--prepend',
        '--recreate-databases',
        '--drop-databases',
        '--without-databases',
        '--passthru',
        '--passthru-php',
    ];

    private const PROHIBITED_SHORT_OPTIONS = [
        '-p',
        '-c',
    ];

    /**
     * Controleer de uitvoeringsomgeving voordat
     * Laravel of een testdatabase wordt opgestart.
     */
    public static function assertSafeExecution(): void
    {
        self::assertSequentialExecution();

        self::assertSafeProcessArguments();
    }

    /**
     * Blokkeer omgevingsvariabelen die wijzen op
     * parallelle of afwijkende testuitvoering.
     */
    public static function assertSequentialExecution(): void
    {
        $processEnvironment = getenv();

        if (! is_array($processEnvironment)) {
            throw new RuntimeException(
                'Testbeveiliging: de procesomgeving '
                .'kan niet worden gecontroleerd.'
            );
        }

        foreach (
            [
                $processEnvironment,
                $_ENV,
                $_SERVER,
            ] as $environment
        ) {
            self::assertSafeEnvironmentVariables(
                $environment
            );
        }
    }

    /**
     * Controleer uitsluitend de namen van omgevingsvariabelen.
     * Ook lege of uitgeschakelde parallelle instellingen
     * worden uit voorzorg geweigerd.
     *
     * @param  array<array-key, mixed>  $environment
     */
    public static function assertSafeEnvironmentVariables(
        array $environment
    ): void {
        foreach (array_keys($environment) as $name) {
            if (! is_string($name)) {
                continue;
            }

            if (
                in_array(
                    $name,
                    self::PROHIBITED_ENVIRONMENT_VARIABLES,
                    true
                )
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: parallelle testuitvoering '
                    .'is niet toegestaan. Omgevingsvariabele: '
                    .$name.'.'
                );
            }

            foreach (
                self::PROHIBITED_ENVIRONMENT_PREFIXES as $prefix
            ) {
                if (str_starts_with($name, $prefix)) {
                    throw new RuntimeException(
                        'Testbeveiliging: parallelle testuitvoering '
                        .'is niet toegestaan. Omgevingsvariabele: '
                        .$name.'.'
                    );
                }
            }
        }
    }

    /**
     * Controleer de daadwerkelijke procesargumenten.
     */
    public static function assertSafeProcessArguments(): void
    {
        if (PHP_SAPI !== 'cli') {
            throw new RuntimeException(
                'Testbeveiliging: tests mogen uitsluitend '
                .'via PHP CLI worden uitgevoerd.'
            );
        }

        $arguments = $_SERVER['argv'] ?? null;

        if (
            ! is_array($arguments)
            || $arguments === []
        ) {
            throw new RuntimeException(
                'Testbeveiliging: procesargumenten ontbreken.'
            );
        }

        self::assertSafeArguments($arguments);
    }

    /**
     * Blokkeer bekende onveilige startargumenten.
     *
     * De centrale teststarter zal daarnaast uitsluitend
     * expliciet toegestane argumenten accepteren.
     *
     * @param  array<array-key, mixed>  $arguments
     */
    public static function assertSafeArguments(
        array $arguments
    ): void {
        $configurationOptionCount = 0;

        foreach ($arguments as $argument) {
            if (
                ! is_string($argument)
                || str_contains($argument, "\0")
            ) {
                throw new RuntimeException(
                    'Testbeveiliging: ongeldig procesargument.'
                );
            }

            if (
                str_starts_with(
                    $argument,
                    '--configuration='
                )
            ) {
                $configurationOptionCount++;

                if ($configurationOptionCount > 1) {
                    throw new RuntimeException(
                        'Testbeveiliging: meerdere PHPUnit-configuraties '
                        .'zijn niet toegestaan.'
                    );
                }

                $projectRoot = realpath(
                    dirname(__DIR__, 2)
                );

                if ($projectRoot === false) {
                    throw new RuntimeException(
                        'Testbeveiliging: projectpad kan niet '
                        .'worden vastgesteld.'
                    );
                }

                $configurationPath = $projectRoot
                    .DIRECTORY_SEPARATOR
                    .'phpunit.xml';

                if (
                    ! is_file($configurationPath)
                    || is_link($configurationPath)
                    || $argument !== '--configuration='.$configurationPath
                ) {
                    throw new RuntimeException(
                        'Testbeveiliging: uitsluitend de officiële '
                        .'phpunit.xml is toegestaan.'
                    );
                }

                continue;
            }

            foreach (
                self::PROHIBITED_LONG_OPTIONS as $option
            ) {
                if (
                    $argument === $option
                    || str_starts_with(
                        $argument,
                        $option.'='
                    )
                ) {
                    throw new RuntimeException(
                        'Testbeveiliging: niet-toegestane '
                        .'testoptie: '.$option.'.'
                    );
                }
            }

            foreach (
                self::PROHIBITED_SHORT_OPTIONS as $option
            ) {
                if (str_starts_with($argument, $option)) {
                    throw new RuntimeException(
                        'Testbeveiliging: niet-toegestane '
                        .'korte testoptie: '.$option.'.'
                    );
                }
            }
        }
    }
}
