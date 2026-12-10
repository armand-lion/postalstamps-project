<?php

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Tests\Support\TestRefreshDatabaseGuard;

beforeEach(function () {
    $this->originalConnections =
        RefreshDatabaseState::$inMemoryConnections;

    $this->originalMigrated =
        RefreshDatabaseState::$migrated;

    $this->originalLazilyRefreshed =
        RefreshDatabaseState::$lazilyRefreshed;

    RefreshDatabaseState::$inMemoryConnections = [];

    RefreshDatabaseState::$migrated = false;

    RefreshDatabaseState::$lazilyRefreshed = false;

    $this->app = new Application(sys_get_temp_dir());

    $this->app->instance('config', new Repository([
        'database' => [
            'default' => 'sqlite',
            'connections' => [
                'sqlite' => [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                ],
            ],
        ],
    ]));
});

afterEach(function () {
    RefreshDatabaseState::$inMemoryConnections =
        $this->originalConnections;

    RefreshDatabaseState::$migrated =
        $this->originalMigrated;

    RefreshDatabaseState::$lazilyRefreshed =
        $this->originalLazilyRefreshed;
});

/*
|--------------------------------------------------------------------------
| Toegestane database-traits
|--------------------------------------------------------------------------
*/

test('de toegestane RefreshDatabase trait wordt geaccepteerd', function () {
    expect(fn () => TestRefreshDatabaseGuard::assertAllowedTraits([
        RefreshDatabase::class => RefreshDatabase::class,
    ]))->not->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Niet-toegestane database-traits
|--------------------------------------------------------------------------
*/

test('niet-ondersteunde database-traits worden geweigerd', function (
    string $trait
) {
    expect(fn () => TestRefreshDatabaseGuard::assertAllowedTraits([
        $trait => $trait,
    ]))->toThrow(RuntimeException::class);
})->with([
    DatabaseMigrations::class,
    DatabaseTransactions::class,
    DatabaseTruncation::class,
    LazilyRefreshDatabase::class,
]);

/*
|--------------------------------------------------------------------------
| Herkennen van RefreshDatabase
|--------------------------------------------------------------------------
*/

test('het gebruik van RefreshDatabase wordt herkend', function () {
    expect(TestRefreshDatabaseGuard::usesRefreshDatabase([
        RefreshDatabase::class => RefreshDatabase::class,
    ]))->toBeTrue();
});

test('het ontbreken van RefreshDatabase wordt herkend', function () {
    expect(TestRefreshDatabaseGuard::usesRefreshDatabase([]))
        ->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Toegestane databaseverbindingen
|--------------------------------------------------------------------------
*/

test('uitsluitend de SQLite verbinding wordt geaccepteerd', function () {
    expect(fn () => TestRefreshDatabaseGuard::assertAllowedTransactionConnections([
        'sqlite',
    ]))->not->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Niet-toegestane databaseverbindingen
|--------------------------------------------------------------------------
*/

test('andere databaseverbindingen worden geweigerd', function (
    mixed $connections
) {
    expect(fn () => TestRefreshDatabaseGuard::assertAllowedTransactionConnections(
        $connections
    ))->toThrow(RuntimeException::class);
})->with([
    'lege lijst' => [[]],
    'mysql' => [['mysql']],
    'mariadb' => [['mariadb']],
    'sqlite en mysql' => [['sqlite', 'mysql']],
    'mysql en sqlite' => [['mysql', 'sqlite']],
    'losse string' => ['sqlite'],
    'null' => [null],
]);

/*
|--------------------------------------------------------------------------
| Opgeslagen databaseverbindingen
|--------------------------------------------------------------------------
*/

test('een lege lijst met opgeslagen verbindingen wordt geaccepteerd', function () {
    expect(fn () => TestRefreshDatabaseGuard::assertSafeStoredConnections(
        $this->app
    ))->not->toThrow(RuntimeException::class);
});

test('een geldige SQLite geheugenverbinding wordt geaccepteerd', function () {
    RefreshDatabaseState::$inMemoryConnections = [
        'sqlite' => new PDO('sqlite::memory:'),
    ];

    expect(fn () => TestRefreshDatabaseGuard::assertSafeStoredConnections(
        $this->app
    ))->not->toThrow(RuntimeException::class);
});

test('een onbekende opgeslagen databaseverbinding wordt geweigerd', function () {
    RefreshDatabaseState::$inMemoryConnections = [
        'mysql' => new PDO('sqlite::memory:'),
    ];

    expect(fn () => TestRefreshDatabaseGuard::assertSafeStoredConnections(
        $this->app
    ))->toThrow(RuntimeException::class);
});

test('een ongeldige opgeslagen PDO-instantie wordt geweigerd', function () {
    RefreshDatabaseState::$inMemoryConnections = [
        'sqlite' => 'geen PDO-verbinding',
    ];

    expect(fn () => TestRefreshDatabaseGuard::assertSafeStoredConnections(
        $this->app
    ))->toThrow(RuntimeException::class);
});

test('een opgeslagen SQLite verbinding met een actieve transactie wordt geweigerd', function () {
    $pdo = new PDO('sqlite::memory:');

    $pdo->beginTransaction();

    RefreshDatabaseState::$inMemoryConnections = [
        'sqlite' => $pdo,
    ];

    expect(fn () => TestRefreshDatabaseGuard::assertSafeStoredConnections(
        $this->app
    ))->toThrow(RuntimeException::class);

    $pdo->rollBack();
});

test('een ongeldige migratiestatus wordt geweigerd', function () {
    RefreshDatabaseState::$migrated = 'ongeldig';

    expect(fn () => TestRefreshDatabaseGuard::assertSafeStoredConnections(
        $this->app
    ))->toThrow(RuntimeException::class);
});

test('een voltooide migratie zonder opgeslagen SQLite verbinding wordt geweigerd', function () {
    RefreshDatabaseState::$migrated = true;

    expect(fn () => TestRefreshDatabaseGuard::assertSafeStoredConnections(
        $this->app
    ))->toThrow(RuntimeException::class);
});

test('een voltooide migratie met een opgeslagen SQLite verbinding wordt geaccepteerd', function () {
    RefreshDatabaseState::$inMemoryConnections = [
        'sqlite' => new PDO('sqlite::memory:'),
    ];

    RefreshDatabaseState::$migrated = true;

    expect(fn () => TestRefreshDatabaseGuard::assertSafeStoredConnections(
        $this->app
    ))->not->toThrow(RuntimeException::class);
});
