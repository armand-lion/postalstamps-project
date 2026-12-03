<?php

use App\Data\TimestampCorrection\TimestampCorrectionExecutionContext;
use App\Data\TimestampCorrection\TimestampCorrectionProposal;
use App\Data\TimestampCorrection\TimestampInventoryItem;
use App\Enums\TimestampCorrectionClassification;
use App\Services\TimestampCorrectionChronologyService;
use App\Services\TimestampCorrectionTransactionService;
use App\Services\TimestampInventoryService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    if (getenv('RUN_MARIADB_TESTS') !== '1') {
        $this->markTestSkipped(
            'MariaDB-integratietests zijn niet geactiveerd.'
        );
    }

    $this->createdTables = [];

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

    $this->historyRelations = [
        'catalog_change_logs' => [
            'batch_table' => 'catalog_change_batches',
            'foreign_key' => 'catalog_change_batch_id',
        ],
        'stamp_change_logs' => [
            'batch_table' => 'stamp_change_batches',
            'foreign_key' => 'stamp_change_batch_id',
        ],
        'personal_collection_change_logs' => [
            'batch_table' => 'personal_collection_change_batches',
            'foreign_key' => 'personal_collection_change_batch_id',
        ],
    ];

    $tables = [
        'timestamp_chronology_fixture' => null,
    ];

    foreach ($this->historyRelations as $logTable => $relation) {
        $tables[$relation['batch_table']] = null;
        $tables[$logTable] = $relation['foreign_key'];
    }

    $schema = Schema::connection('timestamp_test');

    foreach ($tables as $tableName => $foreignKey) {
        if ($schema->hasTable($tableName)) {
            throw new RuntimeException(
                "De testtabel {$tableName} bestaat al."
            );
        }
    }

    foreach ($tables as $tableName => $foreignKey) {
        $schema->create(
            $tableName,
            function (Blueprint $table) use ($foreignKey) {
                $table->engine = 'InnoDB';

                $table->id();

                if ($foreignKey !== null) {
                    $table->unsignedBigInteger($foreignKey)
                        ->index('history_batch_idx');
                }

                $table->timestamps();
            },
        );

        $this->createdTables[] = $tableName;
    }

    config([
        'timestamp-correction.allowed_tables' => [
            'test' => array_keys($tables),
        ],
    ]);

    app(TimestampInventoryService::class)
        ->setUtcSession('timestamp_test');

    $this->chronologyService = app(
        TimestampCorrectionChronologyService::class,
    );

    $this->transactionService = app(
        TimestampCorrectionTransactionService::class,
    );

    $this->insertRecord = function (
        string $table,
        ?string $createdAt,
        ?string $updatedAt,
        array $additionalValues = [],
    ): void {
        $this->connection->table($table)->insert([
            'id' => 1,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
            ...$additionalValues,
        ]);
    };

    $this->createProposal = function (
        string $column,
        string $original,
        string $proposed,
        string $table = 'timestamp_chronology_fixture',
        string $id = '1',
    ): TimestampCorrectionProposal {
        $originalUnix = strtotime($original.' UTC');
        $proposedUnix = strtotime($proposed.' UTC');

        $item = new TimestampInventoryItem(
            'timestamp_test',
            'postzegels_timestamp_test',
            $table,
            ['id' => $id],
            $column,
            $original,
            $originalUnix,
        );

        return new TimestampCorrectionProposal(
            inventoryItem: $item,
            classification: TimestampCorrectionClassification::CorrectionRequired,
            sourceTimezone: null,
            historicalLocalTime: null,
            historicalOffsetSeconds: null,
            proposedUtc: $proposed,
            proposedUnixTimestamp: $proposedUnix,
            differenceSeconds: $proposedUnix - $originalUnix,
            isAmbiguous: false,
            reason: 'Fictief correctievoorstel voor chronologiecontrole.',
            evidence: [
                'test' => true,
            ],
        );
    };

    $this->runTransaction = function (Closure $callback) {
        return $this->transactionService->withExclusiveLock(
            'timestamp_test',
            fn (TimestampCorrectionExecutionContext $context) => $this->transactionService->executeTransaction(
                $context,
                fn () => $callback($context),
            ),
        );
    };

    $this->validateBefore = function (array $proposals): array {
        return ($this->runTransaction)(
            fn (TimestampCorrectionExecutionContext $context) => $this->chronologyService->validateBeforeCorrection(
                $context,
                $proposals,
            ),
        );
    };

    $this->insertHistory = function (
        string $logTable,
        string $batchCreatedAt,
        string $logCreatedAt,
    ): void {
        $relation = $this->historyRelations[$logTable];

        ($this->insertRecord)(
            $relation['batch_table'],
            $batchCreatedAt,
            '2026-01-15 18:00:00',
        );

        ($this->insertRecord)(
            $logTable,
            $logCreatedAt,
            '2026-01-15 18:00:00',
            [
                $relation['foreign_key'] => 1,
            ],
        );
    };
});

afterEach(function () {
    try {
        if (
            ! empty($this->createdTables)
            && config('database.connections.timestamp_test.database')
                === 'postzegels_timestamp_test'
        ) {
            $connection = DB::connection('timestamp_test');

            if (
                $connection->selectOne('SELECT DATABASE() AS name')->name
                === 'postzegels_timestamp_test'
            ) {
                foreach (array_reverse($this->createdTables) as $table) {
                    Schema::connection('timestamp_test')
                        ->dropIfExists($table);
                }
            }
        }
    } finally {
        DB::purge('timestamp_test');
    }
});

test('een geldige recordchronologie blijft geldig', function () {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        '2026-01-15 11:00:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 11:00:00',
        '2026-01-15 12:00:00',
    );

    $result = ($this->validateBefore)([$proposal]);

    $check = $result['checks'][
        'record:timestamp_chronology_fixture:1'
    ];

    expect($result['checked_record_count'])->toBe(1)
        ->and($result['check_count'])->toBe(1)
        ->and($check['status'])->toBe('valid')
        ->and($check['original_violation_seconds'])->toBe(0)
        ->and($check['proposed_violation_seconds'])->toBe(0);
});

test('gelijke aanmaak en wijzigingstimestamps zijn toegestaan', function () {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        '2026-01-15 11:00:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 11:00:00',
        '2026-01-15 13:00:00',
    );

    $result = ($this->validateBefore)([$proposal]);

    expect($result['checks'][
        'record:timestamp_chronology_fixture:1'
    ]['status'])->toBe('valid');
});

test('een ontbrekende timestamp maakt de chronologieregel niet toepasbaar', function (
    ?string $createdAt,
    ?string $updatedAt,
    string $column,
) {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        $createdAt,
        $updatedAt,
    );

    $proposal = ($this->createProposal)(
        $column,
        '2026-01-15 11:00:00',
        '2026-01-15 12:00:00',
    );

    $result = ($this->validateBefore)([$proposal]);

    $check = $result['checks'][
        'record:timestamp_chronology_fixture:1'
    ];

    expect($check['status'])->toBe('not_applicable')
        ->and($check['original_violation_seconds'])->toBeNull()
        ->and($check['proposed_violation_seconds'])->toBeNull();
})->with([
    'created_at ontbreekt' => [
        null,
        '2026-01-15 11:00:00',
        'updated_at',
    ],
    'updated_at ontbreekt' => [
        '2026-01-15 11:00:00',
        null,
        'created_at',
    ],
]);

test('een bestaande chronologische afwijking mag gelijk blijven', function () {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        '2026-01-15 13:00:00',
        '2026-01-15 11:00:00',
    );

    $proposals = [
        ($this->createProposal)(
            'created_at',
            '2026-01-15 13:00:00',
            '2026-01-15 14:00:00',
        ),
        ($this->createProposal)(
            'updated_at',
            '2026-01-15 11:00:00',
            '2026-01-15 12:00:00',
        ),
    ];

    $result = ($this->validateBefore)($proposals);

    $check = $result['checks'][
        'record:timestamp_chronology_fixture:1'
    ];

    expect($check['status'])->toBe('existing_violation')
        ->and($check['original_violation_seconds'])->toBe(7200)
        ->and($check['proposed_violation_seconds'])->toBe(7200);
});

test('een bestaande chronologische afwijking mag verbeteren of verdwijnen', function (
    string $proposed,
    string $expectedStatus,
    int $expectedViolation,
) {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        '2026-01-15 13:00:00',
        '2026-01-15 11:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 13:00:00',
        $proposed,
    );

    $result = ($this->validateBefore)([$proposal]);

    $check = $result['checks'][
        'record:timestamp_chronology_fixture:1'
    ];

    expect($check['status'])->toBe($expectedStatus)
        ->and($check['original_violation_seconds'])->toBe(7200)
        ->and($check['proposed_violation_seconds'])
        ->toBe($expectedViolation);
})->with([
    'verbeterd' => [
        '2026-01-15 12:00:00',
        'improved_violation',
        3600,
    ],
    'opgelost door gelijkheid' => [
        '2026-01-15 11:00:00',
        'resolved_violation',
        0,
    ],
    'volledig hersteld' => [
        '2026-01-15 10:00:00',
        'resolved_violation',
        0,
    ],
]);

test('een nieuwe of verslechterde chronologische afwijking wordt geblokkeerd', function (
    string $createdAt,
    string $updatedAt,
    string $proposed,
) {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        $createdAt,
        $updatedAt,
    );

    $proposal = ($this->createProposal)(
        'created_at',
        $createdAt,
        $proposed,
    );

    expect(fn () => ($this->validateBefore)([$proposal]))
        ->toThrow(
            RuntimeException::class,
            'ontoelaatbare chronologische afwijking',
        );
})->with([
    'nieuwe afwijking' => [
        '2026-01-15 11:00:00',
        '2026-01-15 13:00:00',
        '2026-01-15 14:00:00',
    ],
    'verslechterde afwijking' => [
        '2026-01-15 13:00:00',
        '2026-01-15 11:00:00',
        '2026-01-15 14:00:00',
    ],
]);

test('een dubbele timestamp binnen dezelfde controle wordt geweigerd', function () {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        '2026-01-15 11:00:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 11:00:00',
        '2026-01-15 12:00:00',
    );

    expect(fn () => ($this->validateBefore)([
        $proposal,
        $proposal,
    ]))->toThrow(
        RuntimeException::class,
        'dubbele timestamp',
    );
});

test('een gewijzigde oorspronkelijke timestamp wordt geweigerd', function () {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        '2026-01-15 10:00:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 11:00:00',
        '2026-01-15 12:00:00',
    );

    expect(fn () => ($this->validateBefore)([$proposal]))
        ->toThrow(
            RuntimeException::class,
            'De oorspronkelijke timestamp wijkt af',
        );
});

test('een ontbrekend record wordt geweigerd', function () {
    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 11:00:00',
        '2026-01-15 12:00:00',
    );

    expect(fn () => ($this->validateBefore)([$proposal]))
        ->toThrow(
            RuntimeException::class,
            'ontbreekt bij de chronologiecontrole',
        );
});

test('een lege verzameling correctievoorstellen wordt geweigerd', function () {
    expect(fn () => ($this->validateBefore)([]))
        ->toThrow(
            RuntimeException::class,
            'geen correctievoorstellen',
        );
});

test('bij een geschiedenislog wordt ook de bijbehorende batch gecontroleerd', function (
    string $logTable,
) {
    ($this->insertHistory)(
        $logTable,
        '2026-01-15 11:00:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 13:00:00',
        '2026-01-15 12:00:00',
        $logTable,
    );

    $result = ($this->validateBefore)([$proposal]);

    $check = $result['checks']['history:'.$logTable.':1'];

    expect($result['checked_record_count'])->toBe(2)
        ->and($result['check_count'])->toBe(3)
        ->and($check['status'])->toBe('valid')
        ->and($check['batch_id'])->toBe('1')
        ->and($check['batch_table'])->toBe(
            $this->historyRelations[$logTable]['batch_table'],
        );
})->with([
    'catalogusgeschiedenis' => ['catalog_change_logs'],
    'postzegelgeschiedenis' => ['stamp_change_logs'],
    'persoonlijke geschiedenis' => ['personal_collection_change_logs'],
]);

test('een geschiedenislog mag niet voor zijn batch worden geplaatst', function (
    string $logTable,
) {
    ($this->insertHistory)(
        $logTable,
        '2026-01-15 11:00:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 13:00:00',
        '2026-01-15 10:00:00',
        $logTable,
    );

    expect(fn () => ($this->validateBefore)([$proposal]))
        ->toThrow(
            RuntimeException::class,
            'ontoelaatbare chronologische afwijking',
        );
})->with([
    'catalogusgeschiedenis' => ['catalog_change_logs'],
    'postzegelgeschiedenis' => ['stamp_change_logs'],
    'persoonlijke geschiedenis' => ['personal_collection_change_logs'],
]);

test('bij een geschiedenisbatch worden alle bijbehorende logs gecontroleerd', function (
    string $logTable,
) {
    ($this->insertHistory)(
        $logTable,
        '2026-01-15 11:00:00',
        '2026-01-15 13:00:00',
    );

    $relation = $this->historyRelations[$logTable];

    $this->connection->table($logTable)->insert([
        'id' => 2,
        $relation['foreign_key'] => 1,
        'created_at' => '2026-01-15 15:00:00',
        'updated_at' => '2026-01-15 18:00:00',
    ]);

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 11:00:00',
        '2026-01-15 12:00:00',
        $relation['batch_table'],
    );

    $result = ($this->validateBefore)([$proposal]);

    expect($result['checked_record_count'])->toBe(3)
        ->and($result['check_count'])->toBe(5)
        ->and($result['checks'][
            'history:'.$logTable.':1'
        ]['status'])->toBe('valid')
        ->and($result['checks'][
            'history:'.$logTable.':2'
        ]['status'])->toBe('valid');
})->with([
    'catalogusgeschiedenis' => ['catalog_change_logs'],
    'postzegelgeschiedenis' => ['stamp_change_logs'],
    'persoonlijke geschiedenis' => ['personal_collection_change_logs'],
]);

test('een geschiedenisbatch mag niet na een bijbehorende log worden geplaatst', function (
    string $logTable,
) {
    ($this->insertHistory)(
        $logTable,
        '2026-01-15 11:00:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 11:00:00',
        '2026-01-15 14:00:00',
        $this->historyRelations[$logTable]['batch_table'],
    );

    expect(fn () => ($this->validateBefore)([$proposal]))
        ->toThrow(
            RuntimeException::class,
            'ontoelaatbare chronologische afwijking',
        );
})->with([
    'catalogusgeschiedenis' => ['catalog_change_logs'],
    'postzegelgeschiedenis' => ['stamp_change_logs'],
    'persoonlijke geschiedenis' => ['personal_collection_change_logs'],
]);

test('een geschiedenisbatch en log mogen gezamenlijk worden gecorrigeerd', function () {
    ($this->insertHistory)(
        'catalog_change_logs',
        '2026-01-15 11:00:00',
        '2026-01-15 13:00:00',
    );

    $proposals = [
        ($this->createProposal)(
            'created_at',
            '2026-01-15 11:00:00',
            '2026-01-15 14:00:00',
            'catalog_change_batches',
        ),
        ($this->createProposal)(
            'created_at',
            '2026-01-15 13:00:00',
            '2026-01-15 15:00:00',
            'catalog_change_logs',
        ),
    ];

    $result = ($this->validateBefore)($proposals);

    expect($result['checked_record_count'])->toBe(2)
        ->and($result['check_count'])->toBe(3)
        ->and($result['checks'][
            'history:catalog_change_logs:1'
        ]['status'])->toBe('valid');
});

test('een correcte opgeslagen situatie doorstaat de nacontrole', function () {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        '2026-01-15 11:00:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 11:00:00',
        '2026-01-15 12:00:00',
    );

    $result = ($this->runTransaction)(
        function (TimestampCorrectionExecutionContext $context) use ($proposal) {
            $before = $this->chronologyService
                ->validateBeforeCorrection(
                    $context,
                    [$proposal],
                );

            DB::connection($context->connectionName)
                ->table('timestamp_chronology_fixture')
                ->where('id', 1)
                ->update([
                    'created_at' => '2026-01-15 12:00:00',
                ]);

            return $this->chronologyService
                ->validateAfterCorrection(
                    $context,
                    [$proposal],
                    $before,
                );
        },
    );

    expect($result['checked_record_count'])->toBe(1)
        ->and($result['check_count'])->toBe(1)
        ->and($result['checks'][
            'record:timestamp_chronology_fixture:1'
        ]['status'])->toBe('valid')
        ->and(
            $this->connection
                ->table('timestamp_chronology_fixture')
                ->where('id', 1)
                ->value('created_at')
        )->toBe('2026-01-15 12:00:00');
});

test('een afwijkende opgeslagen situatie veroorzaakt een volledige rollback', function (
    array $unexpectedValues,
) {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        '2026-01-15 11:00:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 11:00:00',
        '2026-01-15 12:00:00',
    );

    expect(fn () => ($this->runTransaction)(
        function (TimestampCorrectionExecutionContext $context) use (
            $proposal,
            $unexpectedValues,
        ) {
            $before = $this->chronologyService
                ->validateBeforeCorrection(
                    $context,
                    [$proposal],
                );

            DB::connection($context->connectionName)
                ->table('timestamp_chronology_fixture')
                ->where('id', 1)
                ->update([
                    'created_at' => '2026-01-15 12:00:00',
                    ...$unexpectedValues,
                ]);

            $this->chronologyService
                ->validateAfterCorrection(
                    $context,
                    [$proposal],
                    $before,
                );
        },
    ))->toThrow(
        RuntimeException::class,
        'De opgeslagen situatie wijkt af',
    );

    $record = $this->connection
        ->table('timestamp_chronology_fixture')
        ->where('id', 1)
        ->first();

    expect($record->created_at)->toBe('2026-01-15 11:00:00')
        ->and($record->updated_at)->toBe('2026-01-15 13:00:00');
})->with([
    'afwijkende gecorrigeerde timestamp' => [[
        'created_at' => '2026-01-15 12:30:00',
    ]],
    'onverwacht gewijzigde andere timestamp' => [[
        'updated_at' => '2026-01-15 14:00:00',
    ]],
    'nieuwe chronologische afwijking' => [[
        'updated_at' => '2026-01-15 10:00:00',
    ]],
]);

test('een geldige chronologie blijft geldig bij herstel', function () {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        '2026-01-15 12:00:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 11:00:00',
        '2026-01-15 12:00:00',
    );

    $result = ($this->runTransaction)(
        fn (TimestampCorrectionExecutionContext $context) => $this->chronologyService->validateBeforeReversion(
            $context,
            [$proposal],
        ),
    );

    $key = 'timestamp_chronology_fixture:1';

    expect($result['checked_record_count'])->toBe(1)
        ->and($result['check_count'])->toBe(1)
        ->and($result['checks']['record:'.$key]['status'])->toBe('valid')
        ->and($result['original_records'][$key]['created_at'])
        ->toBe($proposal->proposedUnixTimestamp)
        ->and($result['proposed_records'][$key]['created_at'])
        ->toBe($proposal->inventoryItem->originalUnixTimestamp);
});

test('herstel met een nieuwe of verergerde chronologische afwijking wordt geblokkeerd', function (
    string $original,
    string $applied,
    string $updatedAt,
) {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        $applied,
        $updatedAt,
    );

    $proposal = ($this->createProposal)(
        'created_at',
        $original,
        $applied,
    );

    expect(fn () => ($this->runTransaction)(
        fn (TimestampCorrectionExecutionContext $context) => $this->chronologyService->validateBeforeReversion(
            $context,
            [$proposal],
        ),
    ))->toThrow(
        RuntimeException::class,
        'ontoelaatbare chronologische afwijking',
    );
})->with([
    'nieuwe afwijking' => [
        '2026-01-15 14:00:00',
        '2026-01-15 12:00:00',
        '2026-01-15 13:00:00',
    ],
    'verergerde afwijking' => [
        '2026-01-15 15:00:00',
        '2026-01-15 14:00:00',
        '2026-01-15 13:00:00',
    ],
]);

test('een gewijzigde toegepaste timestamp wordt bij herstel geweigerd', function () {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        '2026-01-15 12:30:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 11:00:00',
        '2026-01-15 12:00:00',
    );

    expect(fn () => ($this->runTransaction)(
        fn (TimestampCorrectionExecutionContext $context) => $this->chronologyService->validateBeforeReversion(
            $context,
            [$proposal],
        ),
    ))->toThrow(RuntimeException::class);
});

test('een geschiedenislog mag bij herstel niet voor zijn batch worden geplaatst', function (
    string $logTable,
) {
    ($this->insertHistory)(
        $logTable,
        '2026-01-15 11:00:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 10:00:00',
        '2026-01-15 13:00:00',
        $logTable,
    );

    expect(fn () => ($this->runTransaction)(
        fn (TimestampCorrectionExecutionContext $context) => $this->chronologyService->validateBeforeReversion(
            $context,
            [$proposal],
        ),
    ))->toThrow(
        RuntimeException::class,
        'ontoelaatbare chronologische afwijking',
    );
})->with([
    'catalogusgeschiedenis' => ['catalog_change_logs'],
    'postzegelgeschiedenis' => ['stamp_change_logs'],
    'persoonlijke geschiedenis' => ['personal_collection_change_logs'],
]);

test('een geschiedenisbatch mag bij herstel niet na zijn logs worden geplaatst', function (
    string $logTable,
) {
    ($this->insertHistory)(
        $logTable,
        '2026-01-15 11:00:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 14:00:00',
        '2026-01-15 11:00:00',
        $this->historyRelations[$logTable]['batch_table'],
    );

    expect(fn () => ($this->runTransaction)(
        fn (TimestampCorrectionExecutionContext $context) => $this->chronologyService->validateBeforeReversion(
            $context,
            [$proposal],
        ),
    ))->toThrow(
        RuntimeException::class,
        'ontoelaatbare chronologische afwijking',
    );
})->with([
    'catalogusgeschiedenis' => ['catalog_change_logs'],
    'postzegelgeschiedenis' => ['stamp_change_logs'],
    'persoonlijke geschiedenis' => ['personal_collection_change_logs'],
]);

test('een geschiedenisbatch en log mogen gezamenlijk worden hersteld', function (
    string $logTable,
) {
    ($this->insertHistory)(
        $logTable,
        '2026-01-15 14:00:00',
        '2026-01-15 15:00:00',
    );

    $proposals = [
        ($this->createProposal)(
            'created_at',
            '2026-01-15 11:00:00',
            '2026-01-15 14:00:00',
            $this->historyRelations[$logTable]['batch_table'],
        ),
        ($this->createProposal)(
            'created_at',
            '2026-01-15 13:00:00',
            '2026-01-15 15:00:00',
            $logTable,
        ),
    ];

    $result = ($this->runTransaction)(
        fn (TimestampCorrectionExecutionContext $context) => $this->chronologyService->validateBeforeReversion(
            $context,
            $proposals,
        ),
    );

    expect($result['checked_record_count'])->toBe(2)
        ->and($result['check_count'])->toBe(3)
        ->and($result['checks']['history:'.$logTable.':1']['status'])
        ->toBe('valid');
})->with([
    'catalogusgeschiedenis' => ['catalog_change_logs'],
    'postzegelgeschiedenis' => ['stamp_change_logs'],
    'persoonlijke geschiedenis' => ['personal_collection_change_logs'],
]);

test('een correct herstelde situatie doorstaat de nacontrole', function () {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        '2026-01-15 12:00:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 11:00:00',
        '2026-01-15 12:00:00',
    );

    $result = ($this->runTransaction)(
        function (TimestampCorrectionExecutionContext $context) use ($proposal) {
            $before = $this->chronologyService
                ->validateBeforeReversion(
                    $context,
                    [$proposal],
                );

            DB::connection($context->connectionName)
                ->table('timestamp_chronology_fixture')
                ->where('id', 1)
                ->update([
                    'created_at' => '2026-01-15 11:00:00',
                ]);

            return $this->chronologyService
                ->validateAfterReversion(
                    $context,
                    [$proposal],
                    $before,
                );
        },
    );

    expect($result['checked_record_count'])->toBe(1)
        ->and($result['check_count'])->toBe(1)
        ->and($result['checks'][
            'record:timestamp_chronology_fixture:1'
        ]['status'])->toBe('valid')
        ->and(
            $this->connection
                ->table('timestamp_chronology_fixture')
                ->where('id', 1)
                ->value('created_at')
        )->toBe('2026-01-15 11:00:00');
});

test('een afwijkende herstelde situatie veroorzaakt een volledige rollback', function (
    array $unexpectedValues,
) {
    ($this->insertRecord)(
        'timestamp_chronology_fixture',
        '2026-01-15 12:00:00',
        '2026-01-15 13:00:00',
    );

    $proposal = ($this->createProposal)(
        'created_at',
        '2026-01-15 11:00:00',
        '2026-01-15 12:00:00',
    );

    expect(fn () => ($this->runTransaction)(
        function (TimestampCorrectionExecutionContext $context) use (
            $proposal,
            $unexpectedValues,
        ) {
            $before = $this->chronologyService
                ->validateBeforeReversion(
                    $context,
                    [$proposal],
                );

            DB::connection($context->connectionName)
                ->table('timestamp_chronology_fixture')
                ->where('id', 1)
                ->update([
                    'created_at' => '2026-01-15 11:00:00',
                    ...$unexpectedValues,
                ]);

            $this->chronologyService
                ->validateAfterReversion(
                    $context,
                    [$proposal],
                    $before,
                );
        },
    ))->toThrow(
        RuntimeException::class,
        'De opgeslagen situatie wijkt af',
    );

    $record = $this->connection
        ->table('timestamp_chronology_fixture')
        ->where('id', 1)
        ->first();

    expect($record->created_at)->toBe('2026-01-15 12:00:00')
        ->and($record->updated_at)->toBe('2026-01-15 13:00:00');
})->with([
    'afwijkende herstelde timestamp' => [[
        'created_at' => '2026-01-15 11:30:00',
    ]],
    'onverwacht gewijzigde andere timestamp' => [[
        'updated_at' => '2026-01-15 14:00:00',
    ]],
    'nieuwe chronologische afwijking' => [[
        'updated_at' => '2026-01-15 10:00:00',
    ]],
]);
