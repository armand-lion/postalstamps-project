<?php

use App\Data\TimestampCorrection\TimestampCorrectionExecutionContext;
use App\Data\TimestampCorrection\TimestampHistoricalEvidence;
use App\Data\TimestampCorrection\TimestampInventoryItem;
use App\Services\TimestampClassificationService;
use App\Services\TimestampConversionService;
use App\Services\TimestampCorrectionExecutionService;
use App\Services\TimestampCorrectionTransactionService;
use App\Services\TimestampEvidenceVerificationService;
use App\Services\TimestampInventoryService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
        ->create('timestamp_execution_fixture', function (Blueprint $table) {
            $table->engine = 'InnoDB';

            $table->id();
            $table->string('name');
            $table->timestamps();
        });

    $this->fixtureCreated = true;

    config([
        'timestamp-correction.allowed_tables' => [
            'test' => ['timestamp_execution_fixture'],
        ],
    ]);

    $this->inventoryService = app(TimestampInventoryService::class);

    $this->inventoryService->setUtcSession('timestamp_test');

    $this->connection
        ->table('timestamp_execution_fixture')
        ->insert([
            [
                'id' => 1,
                'name' => 'Eerste record',
                'created_at' => '2026-01-15 11:00:00',
                'updated_at' => '2026-01-15 13:00:00',
            ],
            [
                'id' => 2,
                'name' => 'Tweede record',
                'created_at' => '2026-01-15 11:00:00',
                'updated_at' => '2026-01-15 13:00:00',
            ],
        ]);

    $verificationService = new class extends TimestampEvidenceVerificationService
    {
        public function verify(
            TimestampHistoricalEvidence $historicalEvidence,
        ): bool {
            return true;
        }
    };

    $this->verifiedClassificationService = new TimestampClassificationService(
        new TimestampConversionService,
        $verificationService,
    );

    $this->app->instance(
        TimestampClassificationService::class,
        $this->verifiedClassificationService,
    );

    $this->executionService = app(
        TimestampCorrectionExecutionService::class,
    );

    $this->transactionService = app(
        TimestampCorrectionTransactionService::class,
    );

    $this->createProposal = function (
        string $id = '1',
        string $column = 'created_at',
        string $table = 'timestamp_execution_fixture',
        string $connectionName = 'timestamp_test',
        bool $verified = true,
    ) {
        $original = $column === 'updated_at'
            ? '2026-01-15 13:00:00'
            : '2026-01-15 11:00:00';

        $originalUnix = strtotime($original.' UTC');

        $proposedUnix = $originalUnix + 3600;

        $item = new TimestampInventoryItem(
            $connectionName,
            'postzegels_timestamp_test',
            $table,
            ['id' => $id],
            $column,
            $original,
            $originalUnix,
        );

        if (! $verified) {
            return $this->verifiedClassificationService
                ->classify($item);
        }

        $evidence = new TimestampHistoricalEvidence(
            $item,
            gmdate('Y-m-d H:i:s', $proposedUnix),
            $proposedUnix,
            [
                [
                    'type' => 'test_source',
                    'reference' => 'execution-test-'.$id.'-'.$column,
                    'reliability' => 'conclusive',
                    'finding' => 'Fictief historisch bewijs',
                    'supports' => ['verified_timestamp'],
                    'limitations' => [],
                ],
            ],
            [
                [
                    'type' => 'record_identity',
                    'reference' => 'execution-test-'.$id,
                    'finding' => 'Controle van de recordidentiteit',
                    'passed' => true,
                ],
            ],
            [],
            [],
            [],
        );

        return $this->verifiedClassificationService->classify(
            $item,
            null,
            $evidence,
        );
    };

    $this->invokeCorrections = function (
        TimestampCorrectionExecutionContext $context,
        array $proposals,
    ) {
        return (new ReflectionMethod(
            $this->executionService,
            'applyCorrections',
        ))->invoke(
            $this->executionService,
            $context,
            'timestamp_test',
            $proposals,
        );
    };

    $this->applyCorrections = function (array $proposals) {
        return $this->transactionService->withExclusiveLock(
            'timestamp_test',
            fn (TimestampCorrectionExecutionContext $context) => $this->transactionService->executeTransaction(
                $context,
                fn () => ($this->invokeCorrections)(
                    $context,
                    $proposals,
                ),
            ),
        );
    };

    $this->getRecord = function (string $id = '1') {
        return $this->connection
            ->table('timestamp_execution_fixture')
            ->where('id', $id)
            ->first();
    };

    $this->assertOriginalRecords = function () {
        foreach (['1', '2'] as $id) {
            $record = ($this->getRecord)($id);

            expect($record->created_at)
                ->toBe('2026-01-15 11:00:00')
                ->and($record->updated_at)
                ->toBe('2026-01-15 13:00:00');
        }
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
                    ->dropIfExists('timestamp_execution_fixture');
            }
        }
    } finally {
        DB::purge('timestamp_test');
    }
});

test('een afzonderlijke timestamp wordt succesvol gecorrigeerd', function () {
    $result = ($this->applyCorrections)([
        ($this->createProposal)(),
    ]);

    $record = ($this->getRecord)();

    expect($result)->toBe([
        'corrected_table_count' => 1,
        'corrected_record_count' => 1,
        'corrected_timestamp_count' => 1,
        'verified_timestamp_count' => 1,
        'verified_timestamps' => [
            [
                'table_name' => 'timestamp_execution_fixture',
                'record_key' => ['id' => '1'],
                'column_name' => 'created_at',
                'applied_utc' => '2026-01-15 12:00:00',
                'applied_unix_timestamp' => 1768478400,
            ],
        ],
    ])->and($record->created_at)
        ->toBe('2026-01-15 12:00:00');
});

test('meerdere timestamps van hetzelfde record worden met één update gecorrigeerd', function () {
    $result = $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            return $this->transactionService->executeTransaction(
                $context,
                function (string $name) use ($context) {
                    $connection = DB::connection($name);

                    $connection->enableQueryLog();
                    $connection->flushQueryLog();

                    $result = ($this->invokeCorrections)(
                        $context,
                        [
                            ($this->createProposal)(),
                            ($this->createProposal)('1', 'updated_at'),
                        ],
                    );

                    $updates = collect($connection->getQueryLog())
                        ->filter(
                            fn (array $query) => str_starts_with(
                                strtolower(ltrim($query['query'])),
                                'update ',
                            ),
                        );

                    expect($updates->count())->toBe(1);

                    $connection->disableQueryLog();

                    return $result;
                },
            );
        },
    );

    $record = ($this->getRecord)();

    expect($result)->toBe([
        'corrected_table_count' => 1,
        'corrected_record_count' => 1,
        'corrected_timestamp_count' => 2,
        'verified_timestamp_count' => 2,
        'verified_timestamps' => [
            [
                'table_name' => 'timestamp_execution_fixture',
                'record_key' => ['id' => '1'],
                'column_name' => 'created_at',
                'applied_utc' => '2026-01-15 12:00:00',
                'applied_unix_timestamp' => 1768478400,
            ],
            [
                'table_name' => 'timestamp_execution_fixture',
                'record_key' => ['id' => '1'],
                'column_name' => 'updated_at',
                'applied_utc' => '2026-01-15 14:00:00',
                'applied_unix_timestamp' => 1768485600,
            ],
        ],
    ])->and($record->created_at)
        ->toBe('2026-01-15 12:00:00')
        ->and($record->updated_at)
        ->toBe('2026-01-15 14:00:00');
});

test('timestamps van meerdere records worden gezamenlijk gecorrigeerd', function () {
    $result = ($this->applyCorrections)([
        ($this->createProposal)('2'),
        ($this->createProposal)('1'),
    ]);

    expect($result)->toBe([
        'corrected_table_count' => 1,
        'corrected_record_count' => 2,
        'corrected_timestamp_count' => 2,
        'verified_timestamp_count' => 2,
        'verified_timestamps' => [
            [
                'table_name' => 'timestamp_execution_fixture',
                'record_key' => ['id' => '1'],
                'column_name' => 'created_at',
                'applied_utc' => '2026-01-15 12:00:00',
                'applied_unix_timestamp' => 1768478400,
            ],
            [
                'table_name' => 'timestamp_execution_fixture',
                'record_key' => ['id' => '2'],
                'column_name' => 'created_at',
                'applied_utc' => '2026-01-15 12:00:00',
                'applied_unix_timestamp' => 1768478400,
            ],
        ],
    ])->and(($this->getRecord)('1')->created_at)
        ->toBe('2026-01-15 12:00:00')
        ->and(($this->getRecord)('2')->created_at)
        ->toBe('2026-01-15 12:00:00');
});

test('niet geselecteerde kolommen en records blijven ongewijzigd', function () {
    ($this->applyCorrections)([
        ($this->createProposal)(),
    ]);

    $first = ($this->getRecord)('1');
    $second = ($this->getRecord)('2');

    expect($first->name)
        ->toBe('Eerste record')
        ->and($first->updated_at)
        ->toBe('2026-01-15 13:00:00')
        ->and($second->name)
        ->toBe('Tweede record')
        ->and($second->created_at)
        ->toBe('2026-01-15 11:00:00')
        ->and($second->updated_at)
        ->toBe('2026-01-15 13:00:00');
});

test('een lege correctieselectie wordt geweigerd', function () {
    expect(fn () => ($this->applyCorrections)([]))
        ->toThrow(
            RuntimeException::class,
            'Er zijn geen correctievoorstellen beschikbaar.',
        );

    ($this->assertOriginalRecords)();
});

test('een ongeldig correctievoorstel wordt geweigerd', function () {
    expect(fn () => ($this->applyCorrections)(['ongeldig']))
        ->toThrow(
            RuntimeException::class,
            'De correctieselectie bevat een ongeldig voorstel.',
        );

    ($this->assertOriginalRecords)();
});

test('dubbele timestampcorrecties worden geweigerd', function () {
    $proposal = ($this->createProposal)();

    expect(fn () => ($this->applyCorrections)([
        $proposal,
        $proposal,
    ]))->toThrow(
        RuntimeException::class,
        'De correctieselectie bevat een dubbele timestamp.',
    );

    ($this->assertOriginalRecords)();
});

test('een onbewezen correctievoorstel wordt geweigerd', function () {
    expect(fn () => ($this->applyCorrections)([
        ($this->createProposal)(verified: false),
    ]))->toThrow(
        RuntimeException::class,
        'Alleen bewezen noodzakelijke correcties',
    );

    ($this->assertOriginalRecords)();
});

test('een correctievoorstel voor een andere verbinding wordt geweigerd', function () {
    expect(fn () => ($this->applyCorrections)([
        ($this->createProposal)(connectionName: 'andere_verbinding'),
    ]))->toThrow(
        RuntimeException::class,
        'Het correctievoorstel behoort tot een andere database.',
    );

    ($this->assertOriginalRecords)();
});

test('een niet toegestane tabel wordt geweigerd', function () {
    expect(fn () => ($this->applyCorrections)([
        ($this->createProposal)(table: 'niet_toegestane_tabel'),
    ]))->toThrow(
        RuntimeException::class,
        'De tabel of kolom is niet toegestaan',
    );

    ($this->assertOriginalRecords)();
});

test('een niet toegestane kolom wordt geweigerd', function () {
    expect(fn () => ($this->applyCorrections)([
        ($this->createProposal)(column: 'name'),
    ]))->toThrow(
        RuntimeException::class,
        'De tabel of kolom is niet toegestaan',
    );

    ($this->assertOriginalRecords)();
});

test('een ontbrekend oorspronkelijk record verhindert alle correcties', function () {
    expect(fn () => ($this->applyCorrections)([
        ($this->createProposal)('1'),
        ($this->createProposal)('999'),
    ]))->toThrow(
        RuntimeException::class,
        'Het oorspronkelijke databaserecord bestaat niet meer.',
    );

    ($this->assertOriginalRecords)();
});

test('een gewijzigde oorspronkelijke timestamp verhindert alle correcties', function () {
    $this->connection
        ->table('timestamp_execution_fixture')
        ->where('id', 2)
        ->update([
            'created_at' => '2026-01-15 10:00:00',
        ]);

    expect(fn () => ($this->applyCorrections)([
        ($this->createProposal)('1'),
        ($this->createProposal)('2'),
    ]))->toThrow(
        RuntimeException::class,
        'De oorspronkelijke timestamp is gewijzigd sinds de inventarisatie.',
    );

    expect(($this->getRecord)('1')->created_at)
        ->toBe('2026-01-15 11:00:00')
        ->and(($this->getRecord)('2')->created_at)
        ->toBe('2026-01-15 10:00:00');
});

test('een reeds uitgevoerde timestampcorrectie kan niet opnieuw worden toegepast', function () {
    $proposal = ($this->createProposal)();

    ($this->applyCorrections)([$proposal]);

    expect(fn () => ($this->applyCorrections)([$proposal]))
        ->toThrow(
            RuntimeException::class,
            'De oorspronkelijke timestamp is gewijzigd sinds de inventarisatie.',
        );

    expect(($this->getRecord)()->created_at)
        ->toBe('2026-01-15 12:00:00');
});

test('alle timestampcorrecties worden bij een latere fout teruggedraaid', function () {
    expect(fn () => $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            $this->transactionService->executeTransaction(
                $context,
                function () use ($context) {
                    ($this->invokeCorrections)(
                        $context,
                        [
                            ($this->createProposal)('1'),
                            ($this->createProposal)('2'),
                        ],
                    );

                    throw new RuntimeException(
                        'Gesimuleerde fout na timestampcorrecties'
                    );
                },
            );
        },
    ))->toThrow(
        RuntimeException::class,
        'Gesimuleerde fout na timestampcorrecties',
    );

    ($this->assertOriginalRecords)();
});

test('timestampcorrecties zonder actieve transactie worden geweigerd', function () {
    $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            expect(fn () => ($this->invokeCorrections)(
                $context,
                [($this->createProposal)()],
            ))->toThrow(
                RuntimeException::class,
                'Timestampcorrecties vereisen een actieve vergrendelde UTC-transactie.',
            );
        },
    );

    ($this->assertOriginalRecords)();
});

test('timestampcorrecties zonder exclusieve vergrendeling worden geweigerd', function () {
    expect(fn () => $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            $this->transactionService->executeTransaction(
                $context,
                function (string $name) use ($context) {
                    DB::connection($name)->selectOne(
                        'SELECT RELEASE_LOCK(?) AS released',
                        [$context->lockName],
                    );

                    expect(fn () => ($this->invokeCorrections)(
                        $context,
                        [($this->createProposal)()],
                    ))->toThrow(
                        RuntimeException::class,
                        'De exclusieve databasevergrendeling ontbreekt.',
                    );

                    throw new RuntimeException(
                        'Afgebroken correctietransactie'
                    );
                },
            );
        },
    ))->toThrow(RuntimeException::class);

    ($this->assertOriginalRecords)();
});

test('een afwijkende opgeslagen timestamp veroorzaakt een volledige rollback', function () {
    expect(fn () => $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            $this->transactionService->executeTransaction(
                $context,
                function (string $name) use ($context) {
                    $connection = DB::connection($name);

                    $connection->listen(
                        function (QueryExecuted $event) use ($connection) {
                            if ($event->connection !== $connection) {
                                return;
                            }

                            $query = $event->sql;
                            if (
                                str_starts_with(
                                    strtolower(ltrim($query)),
                                    'update ',
                                )
                                && str_contains($query, 'timestamp_execution_fixture')
                                && str_contains($query, '`created_at`')
                            ) {
                                $statement = $connection->getPdo()->prepare(
                                    'UPDATE timestamp_execution_fixture
                                     SET created_at = ?
                                     WHERE id = ?'
                                );

                                $statement->execute([
                                    '2026-01-15 10:00:00',
                                    1,
                                ]);
                            }
                        },
                    );

                    ($this->invokeCorrections)(
                        $context,
                        [
                            ($this->createProposal)('1'),
                            ($this->createProposal)('2'),
                        ],
                    );
                },
            );
        },
    ))->toThrow(
        RuntimeException::class,
        'wijkt af van het correctievoorstel.',
    );

    ($this->assertOriginalRecords)();
});

test('een verdwenen gecorrigeerd record veroorzaakt een volledige rollback', function () {
    expect(fn () => $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (TimestampCorrectionExecutionContext $context) {
            $this->transactionService->executeTransaction(
                $context,
                function (string $name) use ($context) {
                    $connection = DB::connection($name);

                    $connection->listen(
                        function (QueryExecuted $event) use ($connection) {
                            if ($event->connection !== $connection) {
                                return;
                            }

                            $query = $event->sql;
                            if (
                                str_starts_with(
                                    strtolower(ltrim($query)),
                                    'update ',
                                )
                                && str_contains($query, 'timestamp_execution_fixture')
                            ) {
                                $connection->getPdo()->exec(
                                    'DELETE FROM timestamp_execution_fixture
                                     WHERE id = 1'
                                );
                            }
                        },
                    );

                    ($this->invokeCorrections)(
                        $context,
                        [
                            ($this->createProposal)('1'),
                            ($this->createProposal)('2'),
                        ],
                    );
                },
            );
        },
    ))->toThrow(
        RuntimeException::class,
        'bestaat niet meer.',
    );

    ($this->assertOriginalRecords)();

    expect($this->connection
        ->table('timestamp_execution_fixture')
        ->count())
        ->toBe(2);
});
