<?php

use App\Data\TimestampCorrection\TimestampCorrectionExecutionContext;
use App\Services\TimestampCorrectionTransactionService;
use App\Services\TimestampInventoryService;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    if (getenv('RUN_MARIADB_TESTS') !== '1') {
        $this->markTestSkipped(
            'MariaDB-integratietests zijn niet geactiveerd.'
        );
    }

    $config = config('database.connections.mysql');

    $config['database'] = 'postzegels_timestamp_test';
    $config['url'] = null;

    config([
        'database.connections.timestamp_test' => $config,
    ]);

    DB::purge('timestamp_test');

    $this->connection = DB::connection('timestamp_test');

    if (
        $this->connection->selectOne('SELECT DATABASE() AS name')->name
        !== 'postzegels_timestamp_test'
    ) {
        throw new RuntimeException(
            'Onveilige databaseverbinding voor MariaDB-integratietests.'
        );
    }

    Schema::connection('timestamp_test')
        ->create('timestamp_transaction_fixture', function (Blueprint $table) {
            $table->engine = 'InnoDB';

            $table->id();
            $table->timestamps();
        });

    $this->fixtureCreated = true;

    config([
        'timestamp-correction.allowed_tables' => [
            'test' => ['timestamp_transaction_fixture'],
        ],
    ]);

    $this->inventoryService = app(TimestampInventoryService::class);

    $this->transactionService = app(
        TimestampCorrectionTransactionService::class,
    );

    $this->lockName = 'timestamp_correction_'.substr(
        hash('sha256', 'postzegels_timestamp_test'),
        0,
        40,
    );

    $this->isLockFree = function () {
        return (int) $this->connection->selectOne(
            'SELECT IS_FREE_LOCK(?) AS released',
            [$this->lockName],
        )->released === 1;
    };

    $this->temporaryConnections = function () {
        return array_values(array_filter(
            array_keys(DB::getConnections()),
            fn (string $name) => str_starts_with(
                $name,
                'timestamp_correction_',
            ),
        ));
    };
});

afterEach(function () {
    try {
        if (
            isset($this->fixtureCreated)
            && $this->fixtureCreated
            && config('database.connections.timestamp_test.database')
                === 'postzegels_timestamp_test'
        ) {
            $connection = DB::connection('timestamp_test');

            if (
                $connection->selectOne('SELECT DATABASE() AS name')->name
                === 'postzegels_timestamp_test'
            ) {
                Schema::connection('timestamp_test')
                    ->dropIfExists('timestamp_transaction_fixture');
            }
        }
    } finally {
        DB::purge('timestamp_test');
    }
});

test('een schrijftransactie gebruikt een afzonderlijke UTC-verbinding', function () {
    $originalPdo = $this->connection->getPdo();

    $result = $this->transactionService->execute(
        'timestamp_test',
        function (string $name, array $schema) use ($originalPdo) {
            $connection = DB::connection($name);

            expect($name)
                ->toStartWith('timestamp_correction_')
                ->and($connection->getPdo())
                ->not->toBe($originalPdo)
                ->and($schema['database'])
                ->toBe('postzegels_timestamp_test')
                ->and($connection->transactionLevel())
                ->toBe(1)
                ->and($connection->getPdo()->inTransaction())
                ->toBeTrue()
                ->and($this->inventoryService->getSessionTimezone($name))
                ->toBe('+00:00');

            return 'succes';
        },
    );

    expect($result)->toBe('succes');
});

test('de oorspronkelijke sessietijdzone blijft ongewijzigd', function () {
    $this->connection->statement(
        "SET SESSION time_zone = '+02:00'"
    );

    $this->transactionService->execute(
        'timestamp_test',
        function (string $name) {
            expect($this->inventoryService->getSessionTimezone($name))
                ->toBe('+00:00');
        },
    );

    expect($this->inventoryService->getSessionTimezone('timestamp_test'))
        ->toBe('+02:00');
});

test('een succesvolle schrijftransactie wordt opgeslagen', function () {
    $this->transactionService->execute(
        'timestamp_test',
        function (string $name) {
            DB::connection($name)
                ->table('timestamp_transaction_fixture')
                ->insert([
                    'created_at' => '2026-12-01 12:00:00',
                    'updated_at' => '2026-12-01 12:00:00',
                ]);
        },
    );

    expect($this->connection->table('timestamp_transaction_fixture')->count())
        ->toBe(1);

    $record = $this->connection->selectOne(
        'SELECT UNIX_TIMESTAMP(created_at) AS value
         FROM timestamp_transaction_fixture'
    );

    expect((int) $record->value)->toBe(1796126400);
});

test('een mislukte schrijftransactie wordt volledig teruggedraaid', function () {
    expect(fn () => $this->transactionService->execute(
        'timestamp_test',
        function (string $name) {
            DB::connection($name)
                ->table('timestamp_transaction_fixture')
                ->insert([
                    'created_at' => '2026-12-01 12:00:00',
                ]);

            throw new RuntimeException(
                'Gesimuleerde transactiefout'
            );
        },
    ))->toThrow(
        RuntimeException::class,
        'Gesimuleerde transactiefout',
    );

    expect($this->connection->table('timestamp_transaction_fixture')->count())
        ->toBe(0);
});

test('een bestaande registratie blijft behouden na een rollback', function () {
    $this->connection
        ->table('timestamp_transaction_fixture')
        ->insert(['id' => 1]);

    expect(fn () => $this->transactionService->execute(
        'timestamp_test',
        function (string $name) {
            DB::connection($name)
                ->table('timestamp_transaction_fixture')
                ->where('id', 1)
                ->delete();

            throw new RuntimeException('Gesimuleerde verwijderfout');
        },
    ))->toThrow(
        RuntimeException::class,
        'Gesimuleerde verwijderfout',
    );

    expect($this->connection->table('timestamp_transaction_fixture')->count())
        ->toBe(1);
});

test('de schrijftransactie bezit de exclusieve databasevergrendeling', function () {
    $this->transactionService->execute(
        'timestamp_test',
        function (string $name) {
            $result = DB::connection($name)->selectOne(
                'SELECT IS_USED_LOCK(?) = CONNECTION_ID() AS owned',
                [$this->lockName],
            );

            expect((int) $result->owned)
                ->toBe(1)
                ->and(($this->isLockFree)())
                ->toBeFalse();
        },
    );

    expect(($this->isLockFree)())->toBeTrue();
});

test('een databasevergrendeling wordt na een fout vrijgegeven', function () {
    expect(fn () => $this->transactionService->execute(
        'timestamp_test',
        function () {
            throw new RuntimeException('Gesimuleerde fout');
        },
    ))->toThrow(RuntimeException::class, 'Gesimuleerde fout');

    expect(($this->isLockFree)())->toBeTrue();
});

test('een reeds bezette databasevergrendeling verhindert een schrijftransactie', function () {
    $result = $this->connection->selectOne(
        'SELECT GET_LOCK(?, 0) AS acquired',
        [$this->lockName],
    );

    expect((int) $result->acquired)->toBe(1);

    $callbackExecuted = false;

    try {
        expect(fn () => $this->transactionService->execute(
            'timestamp_test',
            function () use (&$callbackExecuted) {
                $callbackExecuted = true;
            },
        ))->toThrow(RuntimeException::class);

        expect($callbackExecuted)->toBeFalse();
    } finally {
        $this->connection->selectOne(
            'SELECT RELEASE_LOCK(?) AS released',
            [$this->lockName],
        );
    }

    expect(($this->isLockFree)())->toBeTrue();
});

test('een actieve oorspronkelijke transactie wordt geweigerd', function () {
    $this->connection->beginTransaction();

    try {
        expect(fn () => $this->transactionService->execute(
            'timestamp_test',
            fn () => null,
        ))->toThrow(RuntimeException::class);

        expect($this->connection->transactionLevel())->toBe(1);
    } finally {
        $this->connection->rollBack();
    }
});

test('een ontbrekende allowlisttabel verhindert de schrijftransactie', function () {
    config([
        'timestamp-correction.allowed_tables' => [
            'test' => ['timestamp_nonexistent_fixture'],
        ],
    ]);

    $callbackExecuted = false;

    expect(fn () => $this->transactionService->execute(
        'timestamp_test',
        function () use (&$callbackExecuted) {
            $callbackExecuted = true;
        },
    ))->toThrow(RuntimeException::class);

    expect($callbackExecuted)
        ->toBeFalse()
        ->and(($this->isLockFree)())
        ->toBeTrue()
        ->and(($this->temporaryConnections)())
        ->toBe([]);
});

test('een gewijzigde sessietijdzone veroorzaakt een rollback', function () {
    expect(fn () => $this->transactionService->execute(
        'timestamp_test',
        function (string $name) {
            $connection = DB::connection($name);

            $connection
                ->table('timestamp_transaction_fixture')
                ->insert(['id' => 1]);

            $connection->statement(
                "SET SESSION time_zone = '+02:00'"
            );
        },
    ))->toThrow(RuntimeException::class);

    expect($this->connection->table('timestamp_transaction_fixture')->count())
        ->toBe(0)
        ->and(($this->isLockFree)())
        ->toBeTrue();
});

test('een voortijdig vrijgegeven databasevergrendeling veroorzaakt een rollback', function () {
    expect(fn () => $this->transactionService->execute(
        'timestamp_test',
        function (string $name) {
            $connection = DB::connection($name);

            $connection
                ->table('timestamp_transaction_fixture')
                ->insert(['id' => 1]);

            $connection->selectOne(
                'SELECT RELEASE_LOCK(?) AS released',
                [$this->lockName],
            );
        },
    ))->toThrow(RuntimeException::class);

    expect($this->connection->table('timestamp_transaction_fixture')->count())
        ->toBe(0);
});

test('een tijdelijke verbinding wordt na succes opgeruimd', function () {
    $this->transactionService->execute(
        'timestamp_test',
        fn () => null,
    );

    expect(($this->temporaryConnections)())
        ->toBe([])
        ->and(($this->isLockFree)())
        ->toBeTrue();
});

test('een tijdelijke verbinding wordt na een fout opgeruimd', function () {
    expect(fn () => $this->transactionService->execute(
        'timestamp_test',
        function () {
            throw new RuntimeException('Gesimuleerde fout');
        },
    ))->toThrow(RuntimeException::class);

    expect(($this->temporaryConnections)())
        ->toBe([])
        ->and(($this->isLockFree)())
        ->toBeTrue();
});

test('meerdere transacties gebruiken dezelfde fysieke correctiesessie', function () {
    $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            $connectionIds = [];

            for ($id = 1; $id <= 3; $id++) {
                $connectionIds[] = $this->transactionService
                    ->executeTransaction(
                        $context,
                        function (string $name) use ($context, $id) {
                            $connection = DB::connection($name);

                            expect($connection->getPdo())
                                ->toBe($context->pdo)
                                ->and($connection->transactionLevel())
                                ->toBe(1);

                            $connection
                                ->table('timestamp_transaction_fixture')
                                ->insert(['id' => $id]);

                            return $connection->selectOne(
                                'SELECT CONNECTION_ID() AS id'
                            )->id;
                        },
                    );

                expect($context->pdo->inTransaction())
                    ->toBeFalse()
                    ->and(($this->isLockFree)())
                    ->toBeFalse();
            }

            expect(array_unique($connectionIds))
                ->toHaveCount(1);
        },
    );

    expect($this->connection
        ->table('timestamp_transaction_fixture')
        ->count())
        ->toBe(3)
        ->and(($this->isLockFree)())
        ->toBeTrue();
});

test('een concurrerende correctiebewerking wordt tussen transacties geweigerd', function () {
    $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            $this->transactionService->executeTransaction(
                $context,
                fn () => null,
            );

            expect(fn () => $this->transactionService->execute(
                'timestamp_test',
                fn () => null,
            ))->toThrow(RuntimeException::class);

            expect($context->isUsable())
                ->toBeTrue()
                ->and(($this->isLockFree)())
                ->toBeFalse();
        },
    );

    expect(($this->isLockFree)())->toBeTrue();
});

test('een latere rollback laat eerder vastgelegde transacties intact', function () {
    $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            $this->transactionService->executeTransaction(
                $context,
                function (string $name) {
                    DB::connection($name)
                        ->table('timestamp_transaction_fixture')
                        ->insert(['id' => 1]);
                },
            );

            expect(fn () => $this->transactionService
                ->executeTransaction(
                    $context,
                    function (string $name) {
                        DB::connection($name)
                            ->table('timestamp_transaction_fixture')
                            ->insert(['id' => 2]);

                        throw new RuntimeException(
                            'Gesimuleerde correctiefout'
                        );
                    },
                ))->toThrow(
                    RuntimeException::class,
                    'Gesimuleerde correctiefout',
                );

            expect($context->isUsable())
                ->toBeTrue()
                ->and($context->pdo->inTransaction())
                ->toBeFalse()
                ->and(($this->isLockFree)())
                ->toBeFalse();

            expect($this->connection
                ->table('timestamp_transaction_fixture')
                ->pluck('id')
                ->all())
                ->toBe([1]);

            $this->transactionService->executeTransaction(
                $context,
                function (string $name) {
                    DB::connection($name)
                        ->table('timestamp_transaction_fixture')
                        ->insert(['id' => 3]);
                },
            );
        },
    );

    expect($this->connection
        ->table('timestamp_transaction_fixture')
        ->orderBy('id')
        ->pluck('id')
        ->all())
        ->toBe([1, 3]);
});

test('de vergrendeling wordt na een fout vrijgegeven ondanks een bewaarde context', function () {
    $savedContext = null;

    expect(function () use (&$savedContext) {
        $this->transactionService->withExclusiveLock(
            'timestamp_test',
            function (TimestampCorrectionExecutionContext $context) use (&$savedContext) {
                $savedContext = $context;

                throw new RuntimeException(
                    'Gesimuleerde uitvoeringsfout'
                );
            },
        );
    })->toThrow(
        RuntimeException::class,
        'Gesimuleerde uitvoeringsfout',
    );

    expect($savedContext)
        ->toBeInstanceOf(TimestampCorrectionExecutionContext::class);

    assert($savedContext instanceof TimestampCorrectionExecutionContext);

    expect($savedContext->isUsable())
        ->toBeFalse()
        ->and(($this->isLockFree)())
        ->toBeTrue()
        ->and(($this->temporaryConnections)())
        ->toBe([]);
});

test('verlies van de vergrendeling tussen transacties maakt de context onbruikbaar', function () {
    expect(fn () => $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            DB::connection($context->connectionName)->selectOne(
                'SELECT RELEASE_LOCK(?) AS released',
                [$context->lockName],
            );

            $callbackExecuted = false;

            expect(fn () => $this->transactionService
                ->executeTransaction(
                    $context,
                    function () use (&$callbackExecuted) {
                        $callbackExecuted = true;
                    },
                ))->toThrow(RuntimeException::class);

            expect($context->isUsable())
                ->toBeFalse()
                ->and($callbackExecuted)
                ->toBeFalse();
        },
    ))->toThrow(RuntimeException::class);

    expect(($this->isLockFree)())->toBeTrue();
});

test('een gewijzigde tijdzone tussen transacties maakt de context onbruikbaar', function () {
    expect(fn () => $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            DB::connection($context->connectionName)->statement(
                "SET SESSION time_zone = '+02:00'"
            );

            expect(fn () => $this->transactionService
                ->executeTransaction(
                    $context,
                    fn () => null,
                ))->toThrow(RuntimeException::class);

            expect($context->isUsable())->toBeFalse();
        },
    ))->toThrow(RuntimeException::class);

    expect(($this->isLockFree)())->toBeTrue();
});

test('een beëindigde correctiecontext kan niet opnieuw worden gebruikt', function () {
    $context = $this->transactionService->withExclusiveLock(
        'timestamp_test',
        fn (TimestampCorrectionExecutionContext $context) => $context,
    );

    expect($context->isUsable())
        ->toBeFalse()
        ->and($context->getInvalidationReason())
        ->not->toBeNull()
        ->and(($this->isLockFree)())
        ->toBeTrue()
        ->and(($this->temporaryConnections)())
        ->toBe([]);

    expect(fn () => $this->transactionService->executeTransaction(
        $context,
        fn () => null,
    ))->toThrow(RuntimeException::class);
});

test('een uitzondering onmiddellijk na de commit vereist herstelcontrole', function () {
    expect(fn () => $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            Event::listen(
                TransactionCommitted::class,
                function (TransactionCommitted $event) use ($context) {
                    if ($event->connectionName === $context->connectionName) {
                        throw new RuntimeException(
                            'Gesimuleerde fout na commit'
                        );
                    }
                },
            );

            expect(fn () => $this->transactionService
                ->executeTransaction(
                    $context,
                    function (string $name) {
                        DB::connection($name)
                            ->table('timestamp_transaction_fixture')
                            ->insert(['id' => 1]);
                    },
                ))->toThrow(
                    RuntimeException::class,
                    'De uitkomst van de correctietransactie is onzeker.',
                );

            expect($context->isUsable())->toBeFalse();

            expect(fn () => $this->transactionService
                ->executeTransaction(
                    $context,
                    fn () => null,
                ))->toThrow(RuntimeException::class);
        },
    ))->toThrow(RuntimeException::class);

    expect($this->connection
        ->table('timestamp_transaction_fixture')
        ->count())
        ->toBe(1)
        ->and(($this->isLockFree)())
        ->toBeTrue()
        ->and(($this->temporaryConnections)())
        ->toBe([]);
});

test('een uitzondering tijdens de rollbackafhandeling blokkeert verdere transacties', function () {
    expect(fn () => $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            Event::listen(
                TransactionRolledBack::class,
                function (TransactionRolledBack $event) use ($context) {
                    if ($event->connectionName === $context->connectionName) {
                        throw new RuntimeException(
                            'Gesimuleerde rollbackfout'
                        );
                    }
                },
            );

            expect(fn () => $this->transactionService
                ->executeTransaction(
                    $context,
                    function (string $name) {
                        DB::connection($name)
                            ->table('timestamp_transaction_fixture')
                            ->insert(['id' => 1]);

                        throw new RuntimeException(
                            'Gesimuleerde correctiefout'
                        );
                    },
                ))->toThrow(
                    RuntimeException::class,
                    'Herstelcontrole is noodzakelijk.',
                );

            expect($context->isUsable())->toBeFalse();

            expect(fn () => $this->transactionService
                ->executeTransaction(
                    $context,
                    fn () => null,
                ))->toThrow(RuntimeException::class);
        },
    ))->toThrow(RuntimeException::class);

    expect($this->connection
        ->table('timestamp_transaction_fixture')
        ->count())
        ->toBe(0)
        ->and(($this->isLockFree)())
        ->toBeTrue()
        ->and(($this->temporaryConnections)())
        ->toBe([]);
});

test('een verbroken databaseverbinding tussen transacties blokkeert de context', function () {
    expect(fn () => $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            $connectionId = (int) DB::connection(
                $context->connectionName
            )->selectOne(
                'SELECT CONNECTION_ID() AS id'
            )->id;

            $this->connection->statement(
                'KILL CONNECTION '.$connectionId
            );

            expect(fn () => $this->transactionService
                ->executeTransaction(
                    $context,
                    fn () => null,
                ))->toThrow(RuntimeException::class);

            expect($context->isUsable())->toBeFalse();
        },
    ))->toThrow(RuntimeException::class);

    expect(($this->isLockFree)())
        ->toBeTrue()
        ->and(($this->temporaryConnections)())
        ->toBe([]);
});

test('een verbroken databaseverbinding tijdens een transactie vereist herstelcontrole', function () {
    expect(fn () => $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            expect(fn () => $this->transactionService
                ->executeTransaction(
                    $context,
                    function (string $name) {
                        $connection = DB::connection($name);

                        $connection
                            ->table('timestamp_transaction_fixture')
                            ->insert(['id' => 1]);

                        $connectionId = (int) $connection
                            ->selectOne(
                                'SELECT CONNECTION_ID() AS id'
                            )->id;

                        $this->connection->statement(
                            'KILL CONNECTION '.$connectionId
                        );

                        $connection->selectOne('SELECT 1');
                    },
                ))->toThrow(
                    RuntimeException::class,
                    'Herstelcontrole is noodzakelijk.',
                );

            expect($context->isUsable())->toBeFalse();
        },
    ))->toThrow(RuntimeException::class);

    expect($this->connection
        ->table('timestamp_transaction_fixture')
        ->count())
        ->toBe(0)
        ->and(($this->isLockFree)())
        ->toBeTrue()
        ->and(($this->temporaryConnections)())
        ->toBe([]);
});
