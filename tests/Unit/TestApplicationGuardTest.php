<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Tests\Support\GuardedConnectionFactory;
use Tests\Support\GuardedDatabaseManager;
use Tests\Support\TestApplicationGuard;

beforeEach(function () {
    $this->originalResolver = Model::getConnectionResolver();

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

    $this->registerGuardedServices = function () {
        $factory = new GuardedConnectionFactory($this->app);

        $manager = new GuardedDatabaseManager(
            $this->app,
            $factory
        );

        $this->app->instance('db.factory', $factory);
        $this->app->instance('db', $manager);

        return $manager;
    };
});

afterEach(function () {
    if ($this->originalResolver === null) {
        Model::unsetConnectionResolver();

        return;
    }

    Model::setConnectionResolver($this->originalResolver);
});

/*
|--------------------------------------------------------------------------
| Onbeveiligde databasefactory
|--------------------------------------------------------------------------
*/

test('een onbeveiligde databasefactory wordt geweigerd', function () {
    $factory = new ConnectionFactory($this->app);

    $manager = new DatabaseManager(
        $this->app,
        $factory
    );

    $this->app->instance('db.factory', $factory);
    $this->app->instance('db', $manager);

    expect(fn () => TestApplicationGuard::assertGuardedDatabaseServices(
        $this->app
    ))->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Onbeveiligde databasemanager
|--------------------------------------------------------------------------
*/

test('een onbeveiligde databasemanager wordt geweigerd', function () {
    $factory = new GuardedConnectionFactory($this->app);

    $manager = new DatabaseManager(
        $this->app,
        $factory
    );

    $this->app->instance('db.factory', $factory);
    $this->app->instance('db', $manager);

    expect(fn () => TestApplicationGuard::assertGuardedDatabaseServices(
        $this->app
    ))->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Standaarddatabaseverbinding
|--------------------------------------------------------------------------
*/

test('een afwijkende standaarddatabaseverbinding wordt geweigerd', function () {
    ($this->registerGuardedServices)();

    $this->app->make('config')->set(
        'database.default',
        'mysql'
    );

    expect(fn () => TestApplicationGuard::assertGuardedDatabaseServices(
        $this->app
    ))->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Eloquent databaseverbinding
|--------------------------------------------------------------------------
*/

test('een onbeveiligde Eloquent resolver wordt geweigerd', function () {
    ($this->registerGuardedServices)();

    Model::setConnectionResolver(
        new DatabaseManager(
            $this->app,
            new GuardedConnectionFactory($this->app)
        )
    );

    expect(fn () => TestApplicationGuard::assertGuardedDatabaseServices(
        $this->app,
        true
    ))->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Eloquent gebruikt de beveiligde databaseverbinding
|--------------------------------------------------------------------------
*/

test('Eloquent gebruikt de beveiligde databasemanager', function () {
    $manager = ($this->registerGuardedServices)();

    Model::setConnectionResolver($manager);

    expect(Model::getConnectionResolver())
        ->toBe($manager);

    expect(fn () => TestApplicationGuard::assertGuardedDatabaseServices(
        $this->app,
        true
    ))->not->toThrow(RuntimeException::class);
});
