<?php

use Tests\Support\TestExecutionGuard;

test('de officiële phpunit configuratie wordt toegestaan', function () {
    $projectRoot = dirname(__DIR__, 2);

    $configuration = $projectRoot
        .DIRECTORY_SEPARATOR
        .'phpunit.xml';

    TestExecutionGuard::assertSafeArguments([
        'artisan',
        'test',
        '--configuration='.$configuration,
    ]);

    expect(true)->toBeTrue();
});

test('een alternatieve phpunit configuratie wordt geweigerd', function () {
    expect(fn () => TestExecutionGuard::assertSafeArguments([
        'artisan',
        'test',
        '--configuration=/tmp/other.xml',
    ]))->toThrow(RuntimeException::class);
});

test('een ontbrekende configuratiewaarde wordt geweigerd', function () {
    expect(fn () => TestExecutionGuard::assertSafeArguments([
        'artisan',
        'test',
        '--configuration',
    ]))->toThrow(RuntimeException::class);
});

test('meerdere configuratieargumenten worden geweigerd', function () {
    $projectRoot = dirname(__DIR__, 2);

    $configuration = $projectRoot
        .DIRECTORY_SEPARATOR
        .'phpunit.xml';

    expect(fn () => TestExecutionGuard::assertSafeArguments([
        'artisan',
        'test',
        '--configuration='.$configuration,
        '--configuration='.$configuration,
    ]))->toThrow(RuntimeException::class);
});

test('de optie no configuration wordt geweigerd', function () {
    expect(fn () => TestExecutionGuard::assertSafeArguments([
        'artisan',
        'test',
        '--no-configuration',
    ]))->toThrow(RuntimeException::class);
});

test('een alternatieve bootstrap wordt geweigerd', function () {
    expect(fn () => TestExecutionGuard::assertSafeArguments([
        'artisan',
        'test',
        '--bootstrap=/tmp/bootstrap.php',
    ]))->toThrow(RuntimeException::class);
});

test('de korte configuratieoptie wordt geweigerd', function (
    string $option
) {
    expect(fn () => TestExecutionGuard::assertSafeArguments([
        'artisan',
        'test',
        $option,
    ]))->toThrow(RuntimeException::class);
})->with([
    '-c',
    '-c=/tmp/other.xml',
    '-c/tmp/other.xml',
]);

test('parallelle testuitvoering wordt geweigerd', function (
    string $option
) {
    expect(fn () => TestExecutionGuard::assertSafeArguments([
        'artisan',
        'test',
        $option,
    ]))->toThrow(RuntimeException::class);
})->with([
    '--parallel',
    '--processes=2',
    '--runner=ParallelRunner',
]);

test('ongeldige procesargumenten worden geweigerd', function () {
    expect(fn () => TestExecutionGuard::assertSafeArguments([
        'artisan',
        'test',
        "ongeldig\0argument",
    ]))->toThrow(RuntimeException::class);
});

test('parallelle omgevingsvariabelen worden geweigerd', function (
    string $name
) {
    expect(fn () => TestExecutionGuard::assertSafeEnvironmentVariables([
        $name => '1',
    ]))->toThrow(RuntimeException::class);
})->with([
    'TEST_TOKEN',
    'UNIQUE_TEST_TOKEN',
    'PARATEST',
    'PARATEST_PROCESSES',
    'LARAVEL_PARALLEL_TESTING',
    'LARAVEL_PARALLEL_TESTING_TOKEN',
]);

test('normale omgevingsvariabelen worden toegestaan', function () {
    TestExecutionGuard::assertSafeEnvironmentVariables([
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => ':memory:',
    ]);

    expect(true)->toBeTrue();
});
