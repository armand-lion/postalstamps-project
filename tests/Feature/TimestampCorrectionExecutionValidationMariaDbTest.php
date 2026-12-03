<?php

use App\Data\TimestampCorrection\TimestampHistoricalEvidence;
use App\Data\TimestampCorrection\TimestampInventoryItem;
use App\Models\TimestampCorrectionBatch;
use App\Models\TimestampCorrectionLog;
use App\Services\TimestampClassificationService;
use App\Services\TimestampConversionService;
use App\Services\TimestampCorrectionApprovalService;
use App\Services\TimestampCorrectionExecutionService;
use App\Services\TimestampCorrectionExecutionValidationService;
use App\Services\TimestampCorrectionFileService;
use App\Services\TimestampCorrectionRegistrationService;
use App\Services\TimestampCorrectionReportService;
use App\Services\TimestampCorrectionTransactionService;
use App\Services\TimestampEvidenceVerificationService;
use App\Services\TimestampInventoryService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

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
        'database.connections.timestamp_test_alias' => $config,
    ]);

    DB::purge('timestamp_test');
    DB::purge('timestamp_test_alias');

    $this->connection = DB::connection('timestamp_test');

    if (
        $this->connection->selectOne('SELECT DATABASE() AS name')->name
        !== 'postzegels_timestamp_test'
    ) {
        throw new RuntimeException(
            'Onveilige databaseverbinding voor MariaDB-integratietests.'
        );
    }

    foreach ([
        'timestamp_correction_batches',
        'timestamp_correction_logs',
        'timestamp_correction_reversion_attempts',
    ] as $table) {
        if (
            ! Schema::connection('timestamp_test')->hasTable($table)
            || $this->connection->table($table)->exists()
        ) {
            throw new RuntimeException(
                "Registratietabel {$table} ontbreekt of is niet leeg."
            );
        }
    }

    Schema::connection('timestamp_test')
        ->create('timestamp_registration_fixture', function (Blueprint $table) {
            $table->engine = 'InnoDB';

            $table->id();
            $table->timestamps();
        });

    $this->fixtureCreated = true;

    $this->reportStoragePath = storage_path(
        'app/private/timestamp-registration-test-'.Str::uuid()
    );

    config([
        'timestamp-correction.storage_path' => $this->reportStoragePath,
        'timestamp-correction.allowed_tables' => [
            'test' => ['timestamp_registration_fixture'],
        ],
    ]);

    $this->inventoryService = app(TimestampInventoryService::class);

    $this->inventoryService->setUtcSession('timestamp_test');

    $this->connection
        ->table('timestamp_registration_fixture')
        ->insert([
            [
                'id' => 1,
                'created_at' => '2026-01-15 11:00:00',
                'updated_at' => null,
            ],
            [
                'id' => 2,
                'created_at' => '2026-01-15 11:00:00',
                'updated_at' => null,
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

    $this->reportService = app(TimestampCorrectionReportService::class);

    $this->invokeReportMethod = function (string $method, ...$arguments) {
        return (new ReflectionMethod(
            $this->reportService,
            $method,
        ))->invoke($this->reportService, ...$arguments);
    };

    $this->createProposal = function (
        string $id = '1',
        string $connectionName = 'timestamp_test',
        bool $verified = true,
    ) {
        $item = new TimestampInventoryItem(
            $connectionName,
            'postzegels_timestamp_test',
            'timestamp_registration_fixture',
            ['id' => $id],
            'created_at',
            '2026-01-15 11:00:00',
            1768474800,
        );

        if (! $verified) {
            return app(TimestampClassificationService::class)
                ->classify($item);
        }

        $evidence = new TimestampHistoricalEvidence(
            $item,
            '2026-01-15 12:00:00',
            1768478400,
            [
                [
                    'type' => 'test_source',
                    'reference' => 'registration-test-'.$id,
                    'reliability' => 'conclusive',
                    'finding' => 'Fictief historisch bewijs',
                    'supports' => ['verified_timestamp'],
                    'limitations' => [],
                ],
            ],
            [
                [
                    'type' => 'record_identity',
                    'reference' => 'registration-test-'.$id,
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

    $this->createReport = function (
        array $proposals,
        string $connectionName = 'timestamp_test',
        ?Closure $modifyRecord = null,
    ) {
        $identifier = (string) Str::uuid();

        $directory = ($this->invokeReportMethod)(
            'createTemporaryReportDirectory',
            $identifier,
        );

        $counts = ($this->invokeReportMethod)(
            'initializeClassificationCounts',
        );

        $records = [];
        $content = '';

        foreach ($proposals as $proposal) {
            $record = ($this->invokeReportMethod)(
                'buildInventoryRecord',
                $identifier,
                $proposal,
            );

            if ($modifyRecord !== null) {
                $record = $modifyRecord($record);
            }

            $records[] = $record;

            $counts[$record['classification']]++;

            $content .= ($this->invokeReportMethod)(
                'encodeJson',
                $record,
            )."\n";
        }

        foreach ([
            'inventory.jsonl' => $content,
            'report.txt' => "Registratietestrapport\n",
        ] as $filename => $contents) {
            $handle = ($this->invokeReportMethod)(
                'openSecureFile',
                $directory.'/'.$filename,
            );

            ($this->invokeReportMethod)(
                'writeFileContent',
                $handle,
                $contents,
            );

            ($this->invokeReportMethod)(
                'finalizeFile',
                $handle,
            );
        }

        $schema = $this->inventoryService->validateSchema(
            $connectionName,
        );

        $summary = [
            'schema_version' => 1,
            'report_uuid' => $identifier,
            'status' => 'complete',
            'application' => [
                'application_timezone' => 'UTC',
                'php_timezone' => 'UTC',
            ],
            'database' => [
                'connection_name' => $connectionName,
                'database_name' => $schema['database'],
                'database_version' => $schema['version'],
                'database_session_timezone' => '+00:00',
                'table_count' => $schema['table_count'],
                'tables' => $schema['tables'],
            ],
            'source_timezone' => null,
            'git_commit' => null,
            'timing' => [
                'completed_at' => '2026-12-01T12:00:00.000000Z',
            ],
            'inventory_count' => count($records),
            'classification_counts' => $counts,
            'integrity' => ($this->invokeReportMethod)(
                'buildIntegrityMetadata',
                $directory,
            ),
        ];

        ($this->invokeReportMethod)(
            'writeSummaryFile',
            $directory,
            $summary,
        );

        $hash = ($this->invokeReportMethod)(
            'calculateSummaryHash',
            $directory,
        );

        $path = ($this->invokeReportMethod)(
            'publishReport',
            $directory,
            $identifier,
        );

        return [
            'identifier' => $identifier,
            'hash' => $hash,
            'path' => $path,
            'records' => $records,
            'identities' => array_column($records, 'identity_hash'),
        ];
    };

    $this->app->instance(
        TimestampClassificationService::class,
        $this->verifiedClassificationService,
    );

    $this->registrationService = app(
        TimestampCorrectionRegistrationService::class,
    );

    $this->registerReport = function (
        array $report,
        ?array $selection = null,
        string $connectionName = 'timestamp_test',
        string $operator = 'Testoperator',
    ) {
        return $this->registrationService->register(
            $connectionName,
            $report['identifier'],
            $report['hash'],
            $operator,
            $selection ?? $report['identities'],
        );
    };

    $this->assertNoRegistrations = function () {
        expect($this->connection->table('timestamp_correction_batches')->count())
            ->toBe(0)
            ->and($this->connection->table('timestamp_correction_logs')->count())
            ->toBe(0);
    };

    $this->approvalService = app(
        TimestampCorrectionApprovalService::class,
    );

    $this->createRegisteredBatch = function (int $count = 2) {
        $proposals = [];

        for ($id = 1; $id <= $count; $id++) {
            $proposals[] = ($this->createProposal)((string) $id);
        }

        $report = ($this->createReport)($proposals);

        $registration = ($this->registerReport)($report);

        return [
            'report' => $report,
            'registration' => $registration,
            'batch_uuid' => $registration['batch_uuid'],
            'identities' => $report['identities'],
        ];
    };

    $this->approveBatch = function (
        array $batch,
        ?array $selection = null,
        string $operator = 'Testgoedkeurder',
        ?string $notes = null,
        string $connectionName = 'timestamp_test',
    ) {
        return $this->approvalService->approve(
            $connectionName,
            $batch['batch_uuid'],
            $operator,
            $selection ?? $batch['identities'],
            $notes,
        );
    };

    $this->assertPendingBatch = function (array $batch) {
        $registeredBatch = $this->connection
            ->table('timestamp_correction_batches')
            ->where('uuid', $batch['batch_uuid'])
            ->first();

        $logs = $this->connection
            ->table('timestamp_correction_logs')
            ->where(
                'timestamp_correction_batch_id',
                $registeredBatch->id,
            )
            ->get();

        expect($registeredBatch->status)
            ->toBe('pending')
            ->and((int) $registeredBatch->approved_count)
            ->toBe(0)
            ->and((int) $registeredBatch->skipped_count)
            ->toBe(0)
            ->and($registeredBatch->approved_at)
            ->toBeNull()
            ->and($registeredBatch->approved_by)
            ->toBeNull()
            ->and($logs->count())
            ->toBe(count($batch['identities']));

        foreach ($logs as $log) {
            expect($log->status)
                ->toBe('pending')
                ->and($log->approved_at)
                ->toBeNull()
                ->and($log->skipped_at)
                ->toBeNull();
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
                $connection->table('timestamp_correction_reversion_attempts')
                    ->delete();

                $connection->table('timestamp_correction_logs')
                    ->delete();

                $connection->table('timestamp_correction_batches')
                    ->delete();

                Schema::connection('timestamp_test')
                    ->dropIfExists('timestamp_registration_fixture');
            }
        }
    } finally {
        DB::purge('timestamp_test');
        DB::purge('timestamp_test_alias');

        if (
            isset($this->reportStoragePath)
            && is_dir($this->reportStoragePath)
        ) {
            File::deleteDirectory($this->reportStoragePath);
        }
    }
});

beforeEach(function () {
    $this->executionValidationService = app(
        TimestampCorrectionExecutionValidationService::class
    );

    $this->transactionService = app(
        TimestampCorrectionTransactionService::class
    );

    $this->fileService = app(
        TimestampCorrectionFileService::class
    );

    $this->createApprovedBatch = function (
        bool $partial = false,
    ): array {
        $batch = ($this->createRegisteredBatch)();

        $approval = ($this->approveBatch)(
            $batch,
            $partial ? [$batch['identities'][0]] : null,
        );

        $batch['approval'] = $approval;

        return $batch;
    };

    $this->createBackup = function (array $batch): array {
        $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
            ->where('uuid', $batch['batch_uuid'])
            ->firstOrFail();

        $uuid = (string) Str::uuid();

        $root = $this->reportStoragePath.'/backups';

        if (! is_dir($root)) {
            mkdir($root, 0700);
        }

        $path = $root.'/'.$uuid;

        mkdir($path, 0700);

        $writeFile = function (
            string $filename,
            string $content,
        ) use ($path): void {
            file_put_contents($path.'/'.$filename, $content);

            chmod($path.'/'.$filename, 0600);
        };

        $writeFile(
            'database.sql',
            "-- Gesimuleerde testback-up\nSELECT 1;\n",
        );

        $content = '';

        foreach ($registeredBatch->logs()->get() as $log) {
            if ($log->status->value !== 'approved') {
                continue;
            }

            $content .= json_encode([
                'identity_hash' => $log->identity_hash,
                'table_name' => $log->table_name,
                'record_key' => $log->record_key,
                'column_name' => $log->column_name,
                'original_utc' => $log->original_utc
                    ->format('Y-m-d H:i:s'),
                'original_unix_timestamp' => $log
                    ->original_unix_timestamp,
            ], JSON_THROW_ON_ERROR)."\n";
        }

        $writeFile('selected-timestamps.jsonl', $content);

        $files = [
            'database.sql' => $this->fileService
                ->calculateFileMetadata($path.'/database.sql'),
            'selected-timestamps.jsonl' => $this->fileService
                ->calculateFileMetadata(
                    $path.'/selected-timestamps.jsonl'
                ),
        ];

        $createdAt = gmdate('Y-m-d H:i:s');

        $verification = [
            'status' => 'verified',
            'verified_at' => $createdAt,
            'verified_by' => 'Testcontroleur',
            'restore_database_name' => 'postzegels_timestamp_restore_test',
            'schema_matches' => true,
            'record_counts_match' => true,
            'foreign_keys_valid' => true,
            'timestamps_match' => true,
            'verified_timestamp_count' => $registeredBatch->approved_count,
        ];

        $report = [
            'schema_version' => 1,
            'document_type' => 'timestamp_correction_restore_verification',
            'backup_uuid' => $uuid,
            'batch_uuid' => $registeredBatch->uuid,
            'purpose' => 'execution',
            'connection_name' => $registeredBatch->connection_name,
            'database_name' => $registeredBatch->database_name,
            'database_version' => $registeredBatch->database_version,
            'database_session_timezone' => '+00:00',
            'backup_created_at' => $createdAt,
            'files' => $files,
            ...$verification,
        ];

        $writeFile(
            'restore-verification.json',
            json_encode($report, JSON_THROW_ON_ERROR),
        );

        $verification['verification_report_sha256'] = hash_file(
            'sha256',
            $path.'/restore-verification.json',
        );

        $manifest = [
            'schema_version' => 1,
            'backup_uuid' => $uuid,
            'batch_uuid' => $registeredBatch->uuid,
            'created_at' => $createdAt,
            'created_by' => 'Testoperator',
            'purpose' => 'execution',
            'connection_name' => $registeredBatch->connection_name,
            'database_name' => $registeredBatch->database_name,
            'database_version' => $registeredBatch->database_version,
            'application_timezone' => 'UTC',
            'database_session_timezone' => '+00:00',
            'git_commit' => $registeredBatch->git_commit,
            'files' => $files,
            'restore_verification' => $verification,
        ];

        $writeFile(
            'manifest.json',
            json_encode($manifest, JSON_THROW_ON_ERROR),
        );

        return [
            'uuid' => $uuid,
            'hash' => hash_file('sha256', $path.'/manifest.json'),
            'path' => $path,
        ];
    };

    $this->validateExecution = function (
        array $batch,
        array $backup,
        string $connectionName = 'timestamp_test',
    ): array {
        return $this->transactionService->execute(
            $connectionName,
            function (
                string $temporaryName,
                array $schema,
            ) use (
                $batch,
                $backup,
                $connectionName,
            ): array {
                return $this->executionValidationService
                    ->validateExecution(
                        $connectionName,
                        $temporaryName,
                        $schema,
                        $batch['batch_uuid'],
                        $backup['uuid'],
                        $backup['hash'],
                    );
            },
        );
    };
});

test('een volledig goedgekeurde batch doorstaat de uitvoeringsvalidatie', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $result = ($this->validateExecution)($batch, $backup);

    expect($result['batch']->status->value)
        ->toBe('approved')
        ->and($result['logs'])
        ->toHaveCount(2)
        ->and($result['approved_proposals'])
        ->toHaveCount(2)
        ->and($result['approval_document']['approved_count'])
        ->toBe(2)
        ->and($result['backup']['backup_uuid'])
        ->toBe($backup['uuid'])
        ->and($result['restore_verification']['status'])
        ->toBe('verified');
});

test('een gedeeltelijk goedgekeurde batch bevat uitsluitend goedgekeurde uitvoeringsvoorstellen', function () {
    $batch = ($this->createApprovedBatch)(true);

    $backup = ($this->createBackup)($batch);

    $result = ($this->validateExecution)($batch, $backup);

    expect($result['logs'])
        ->toHaveCount(2)
        ->and($result['approved_proposals'])
        ->toHaveCount(1)
        ->and(array_keys($result['approved_proposals']))
        ->toBe([$batch['identities'][0]]);
});

test('uitvoeringsvalidatie buiten een actieve transactie wordt geweigerd', function () {
    $schema = $this->inventoryService->validateSchema(
        'timestamp_test',
    );

    expect(fn () => $this->executionValidationService
        ->validateExecution(
            'timestamp_test',
            'timestamp_test',
            $schema,
            (string) Str::uuid(),
            (string) Str::uuid(),
            str_repeat('a', 64),
        ))
        ->toThrow(
            RuntimeException::class,
            'De uitvoeringsvalidatie vereist een actieve UTC-transactie.',
        );
});

test('een niet goedgekeurde batch wordt geweigerd', function ($status) {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->update(['status' => $status]);

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'Alleen goedgekeurde correctiebatches mogen worden uitgevoerd.',
        );
})->with([
    'pending',
    'cancelled',
    'executing',
    'applied',
    'failed',
    'reverting',
    'reverted',
]);

test('een onbekende correctiebatch wordt geweigerd', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $batch['batch_uuid'] = (string) Str::uuid();

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'De correctiebatch bestaat niet.',
        );
});

test('een afwijkende databaseomgeving verhindert uitvoeringsvalidatie', function ($field, $value) {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->update([$field => $value]);

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'De databaseomgeving komt niet overeen met de correctiebatch.',
        );
})->with([
    ['connection_name', 'other_connection'],
    ['database_name', 'other_database'],
    ['database_version', 'other_version'],
    ['application_timezone', 'Europe/Amsterdam'],
    ['database_session_timezone', 'SYSTEM'],
]);

test('inconsistente batchaantallen verhinderen uitvoeringsvalidatie', function ($field, $value) {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->update([$field => $value]);

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'De correctiebatch bevat inconsistente aantallen.',
        );
})->with([
    ['approved_count', 0],
    ['selected_count', 999],
    ['skipped_count', 1],
    ['inventory_count', 0],
    ['applied_count', 1],
    ['reverted_count', 1],
]);

test('eerdere uitvoeringsgegevens verhinderen uitvoeringsvalidatie', function ($field, $value) {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->update([$field => $value]);

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'De correctiebatch bevat ongeldige uitvoeringsgegevens.',
        );
})->with([
    ['execution_started_at', '2026-01-15 12:00:00'],
    ['execution_completed_at', '2026-01-15 12:00:00'],
    ['executed_by', 'Andere operator'],
    ['failed_at', '2026-01-15 12:00:00'],
    ['failure_reason', 'Eerdere fout'],
    ['cancelled_at', '2026-01-15 12:00:00'],
    ['reverted_at', '2026-01-15 12:00:00'],
    ['backup_identifier', '11111111-1111-4111-8111-111111111111'],
    ['backup_sha256', str_repeat('a', 64)],
]);

test('een ontbrekend correctielog verhindert uitvoeringsvalidatie', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $this->connection
        ->table('timestamp_correction_logs')
        ->where('identity_hash', $batch['identities'][0])
        ->delete();

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'Het aantal correctielogs komt niet overeen met de batch.',
        );
});

test('een ongeldige logstatus verhindert uitvoeringsvalidatie', function ($status) {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $this->connection
        ->table('timestamp_correction_logs')
        ->where('identity_hash', $batch['identities'][0])
        ->update(['status' => $status]);

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'Een correctielog heeft een ongeldige uitvoeringsstatus.',
        );
})->with([
    'pending',
    'applied',
    'failed',
    'reverted',
]);

test('gewijzigde goedkeuringsgegevens verhinderen uitvoeringsvalidatie', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->update(['approved_by' => 'Andere goedkeurder']);

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'Het goedkeuringsdocument komt inhoudelijk niet overeen',
        );
});

test('een gewijzigd back-upbestand verhindert uitvoeringsvalidatie', function ($filename) {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    file_put_contents(
        $backup['path'].'/'.$filename,
        'Gewijzigde inhoud',
    );

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(RuntimeException::class);
})->with([
    'database.sql',
    'selected-timestamps.jsonl',
    'restore-verification.json',
    'manifest.json',
]);

test('een ontbrekend back-upbestand verhindert uitvoeringsvalidatie', function ($filename) {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    unlink($backup['path'].'/'.$filename);

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(RuntimeException::class);
})->with([
    'database.sql',
    'selected-timestamps.jsonl',
    'restore-verification.json',
    'manifest.json',
]);

test('een afwijkende back-uphash verhindert uitvoeringsvalidatie', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $backup['hash'] = str_repeat('b', 64);

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(RuntimeException::class);
});

test('een gewijzigd inventarisatierapport verhindert uitvoeringsvalidatie', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    file_put_contents(
        $batch['report']['path'].'/inventory.jsonl',
        "Gewijzigde inhoud\n",
        FILE_APPEND,
    );

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(RuntimeException::class);
});

test('een gewijzigde oorspronkelijke timestamp verhindert uitvoeringsvalidatie', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 1)
        ->update([
            'created_at' => '2026-01-15 10:00:00',
        ]);

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(RuntimeException::class);
});

test('een verwijderd oorspronkelijk record verhindert uitvoeringsvalidatie', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 1)
        ->delete();

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(RuntimeException::class);
});

test('een gewijzigde timestamp van een overgeslagen voorstel verhindert uitvoeringsvalidatie niet', function () {
    $batch = ($this->createApprovedBatch)(true);

    $backup = ($this->createBackup)($batch);

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 2)
        ->update([
            'created_at' => '2026-01-15 10:00:00',
        ]);

    $result = ($this->validateExecution)($batch, $backup);

    expect($result['approved_proposals'])
        ->toHaveCount(1);
});

test('een ontbrekende onafhankelijke bewijsverificatie verhindert uitvoeringsvalidatie', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $this->app->instance(
        TimestampClassificationService::class,
        new TimestampClassificationService(
            new TimestampConversionService,
            new TimestampEvidenceVerificationService,
        ),
    );

    $this->executionValidationService = app(
        TimestampCorrectionExecutionValidationService::class
    );

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(RuntimeException::class);
});

test('een verbindingsalias kan de uitvoeringsvalidatie niet omzeilen', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    expect(fn () => ($this->validateExecution)(
        $batch,
        $backup,
        'timestamp_test_alias',
    ))->toThrow(
        RuntimeException::class,
        'De databaseomgeving komt niet overeen met de correctiebatch.',
    );
});

test('uitvoeringsvalidatie verandert geen databasegegevens', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $tables = [
        'timestamp_correction_batches',
        'timestamp_correction_logs',
        'timestamp_correction_reversion_attempts',
        'timestamp_registration_fixture',
    ];

    $before = [];

    foreach ($tables as $table) {
        $before[$table] = $this->connection
            ->table($table)
            ->orderBy('id')
            ->get()
            ->toJson();
    }

    ($this->validateExecution)($batch, $backup);

    foreach ($tables as $table) {
        expect($this->connection
            ->table($table)
            ->orderBy('id')
            ->get()
            ->toJson())
            ->toBe($before[$table]);
    }
});

test('uitvoeringsvalidatie behoudt de oorspronkelijke sessietijdzone', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $this->connection->statement(
        "SET SESSION time_zone = 'SYSTEM'"
    );

    ($this->validateExecution)($batch, $backup);

    expect($this->inventoryService->getSessionTimezone(
        'timestamp_test',
    ))->toBe('SYSTEM');
});

test('uitvoeringsvalidatie retourneert de inhoudelijke timestampback-upcontrole', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $result = ($this->validateExecution)($batch, $backup);

    expect($result['selected_backup_verification']['purpose'])
        ->toBe('execution')
        ->and($result['selected_backup_verification']['verified_count'])
        ->toBe(2)
        ->and($result['selected_backup_verification']['sha256'])
        ->toBe(hash_file(
            'sha256',
            $backup['path'].'/selected-timestamps.jsonl',
        ));
});

test('een gedeeltelijke goedkeuring vereist uitsluitend de goedgekeurde timestamps in de back-up', function () {
    $batch = ($this->createApprovedBatch)(true);

    $backup = ($this->createBackup)($batch);

    $result = ($this->validateExecution)($batch, $backup);

    expect($result['selected_backup_verification']['verified_count'])
        ->toBe(1);
});

test('inhoudelijk afwijkende timestampback-ups worden geweigerd ondanks geldige hashes', function ($scenario) {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $path = $backup['path'];

    $records = array_map(
        fn ($line) => json_decode(
            $line,
            true,
            512,
            JSON_THROW_ON_ERROR,
        ),
        file(
            $path.'/selected-timestamps.jsonl',
            FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES,
        ),
    );

    switch ($scenario) {
        case 'missing':
            array_pop($records);
            break;

        case 'duplicate':
            $records[] = $records[0];
            break;

        case 'identity':
            $records[0]['identity_hash'] = str_repeat('c', 64);
            break;

        case 'table':
            $records[0]['table_name'] = 'other_table';
            break;

        case 'record':
            $records[0]['record_key'] = ['id' => '999'];
            break;

        case 'column':
            $records[0]['column_name'] = 'updated_at';
            break;

        case 'utc':
            $records[0]['original_utc'] = '2026-01-15 12:00:00';
            break;

        case 'unix':
            $records[0]['original_unix_timestamp'] = 1768478400;
            break;
    }

    $content = '';

    foreach ($records as $record) {
        $content .= json_encode(
            $record,
            JSON_THROW_ON_ERROR,
        )."\n";
    }

    file_put_contents(
        $path.'/selected-timestamps.jsonl',
        $content,
    );

    clearstatcache();

    $manifest = json_decode(
        file_get_contents($path.'/manifest.json'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );

    $verification = json_decode(
        file_get_contents($path.'/restore-verification.json'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );

    $metadata = $this->fileService->calculateFileMetadata(
        $path.'/selected-timestamps.jsonl',
    );

    $manifest['files']['selected-timestamps.jsonl'] = $metadata;

    $verification['files']['selected-timestamps.jsonl'] = $metadata;

    file_put_contents(
        $path.'/restore-verification.json',
        json_encode($verification, JSON_THROW_ON_ERROR),
    );

    $manifest['restore_verification']['verification_report_sha256']
        = hash_file(
            'sha256',
            $path.'/restore-verification.json',
        );

    file_put_contents(
        $path.'/manifest.json',
        json_encode($manifest, JSON_THROW_ON_ERROR),
    );

    $backup['hash'] = hash_file(
        'sha256',
        $path.'/manifest.json',
    );

    clearstatcache();

    expect(fn () => ($this->validateExecution)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            match ($scenario) {
                'missing' => 'De timestampback-up bevat niet alle vereiste correctielogs.',
                'duplicate' => 'Dubbele back-upidentiteit',
                'identity' => 'Onbekende back-upidentiteit',
                'table' => 'Afwijkend back-upveld table_name',
                'record' => 'Afwijkend back-upveld record_key',
                'column' => 'Afwijkend back-upveld column_name',
                'utc' => 'Afwijkend back-upveld original_utc',
                'unix' => 'Afwijkend back-upveld original_unix_timestamp',
            },
        );
})->with([
    'ontbrekend record' => 'missing',
    'dubbel record' => 'duplicate',
    'onbekende identiteit' => 'identity',
    'afwijkende tabelnaam' => 'table',
    'afwijkende primaire sleutel' => 'record',
    'afwijkende kolomnaam' => 'column',
    'afwijkende UTC-waarde' => 'utc',
    'afwijkende Unix-timestamp' => 'unix',
]);

function executeTimestampCorrectionTestBatch(
    array $batch,
    array $backup,
): array {
    return app(TimestampCorrectionExecutionService::class)
        ->execute(
            'timestamp_test',
            $batch['batch_uuid'],
            'Testuitvoerder',
            $backup['uuid'],
            $backup['hash'],
            'Test uitvoering timestampcorrecties',
        );
}

function getTimestampCorrectionTestBatch(
    array $batch,
): TimestampCorrectionBatch {
    return TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();
}

test('een volledig goedgekeurde batch wordt succesvol uitgevoerd en geregistreerd', function () {
    $batch = ($this->createApprovedBatch)();
    $backup = ($this->createBackup)($batch);

    $result = executeTimestampCorrectionTestBatch(
        $batch,
        $backup,
    );

    $registeredBatch = getTimestampCorrectionTestBatch($batch);

    expect($result['status'])
        ->toBe('applied')
        ->and($result['applied_count'])
        ->toBe(2)
        ->and($result['corrected_record_count'])
        ->toBe(2)
        ->and($result['corrected_timestamp_count'])
        ->toBe(2)
        ->and($result['verified_timestamp_count'])
        ->toBe(2)
        ->and($registeredBatch->status->value)
        ->toBe('applied')
        ->and($registeredBatch->applied_count)
        ->toBe(2)
        ->and($registeredBatch->executed_by)
        ->toBe('Testuitvoerder')
        ->and($registeredBatch->execution_notes)
        ->toBe('Test uitvoering timestampcorrecties')
        ->and($registeredBatch->backup_identifier)
        ->toBe($backup['uuid'])
        ->and($registeredBatch->backup_sha256)
        ->toBe($backup['hash'])
        ->and($registeredBatch->execution_started_at)
        ->not->toBeNull()
        ->and($registeredBatch->execution_completed_at)
        ->not->toBeNull()
        ->and($registeredBatch->failed_at)
        ->toBeNull();

    expect(
        $registeredBatch->execution_completed_at
            ->greaterThanOrEqualTo(
                $registeredBatch->execution_started_at,
            )
    )->toBeTrue();

    foreach ($registeredBatch->logs()->get() as $log) {
        expect($log->status->value)
            ->toBe('applied')
            ->and($log->applied_utc->format('Y-m-d H:i:s'))
            ->toBe('2026-01-15 12:00:00')
            ->and($log->applied_unix_timestamp)
            ->toBe(1768478400)
            ->and($log->applied_at)
            ->not->toBeNull()
            ->and($log->approved_at)
            ->not->toBeNull();
    }

    $records = $this->connection
        ->table('timestamp_registration_fixture')
        ->orderBy('id')
        ->get();

    foreach ($records as $record) {
        expect($record->created_at)
            ->toBe('2026-01-15 12:00:00')
            ->and($record->updated_at)
            ->toBeNull();
    }
});

test('een gedeeltelijk goedgekeurde batch behoudt alle overgeslagen gegevens', function () {
    $batch = ($this->createApprovedBatch)(true);
    $backup = ($this->createBackup)($batch);

    $registeredBatch = getTimestampCorrectionTestBatch($batch);

    $skippedBefore = $registeredBatch->logs()
        ->where('status', 'skipped')
        ->firstOrFail()
        ->getRawOriginal();

    $result = executeTimestampCorrectionTestBatch(
        $batch,
        $backup,
    );

    $registeredBatch->refresh();

    expect($result['applied_count'])
        ->toBe(1)
        ->and($result['skipped_count'])
        ->toBe(1)
        ->and($result['verified_timestamp_count'])
        ->toBe(1)
        ->and($registeredBatch->status->value)
        ->toBe('applied')
        ->and($registeredBatch->approved_count)
        ->toBe(1)
        ->and($registeredBatch->applied_count)
        ->toBe(1)
        ->and($registeredBatch->skipped_count)
        ->toBe(1);

    $skippedAfter = $registeredBatch->logs()
        ->where('status', 'skipped')
        ->firstOrFail()
        ->getRawOriginal();

    expect($skippedAfter)->toBe($skippedBefore);

    $records = $this->connection
        ->table('timestamp_registration_fixture')
        ->orderBy('id')
        ->get();

    expect($records[0]->created_at)
        ->toBe('2026-01-15 12:00:00')
        ->and($records[1]->created_at)
        ->toBe('2026-01-15 11:00:00');
});

test('de startregistratie is duurzaam opgeslagen voordat de eerste correctie plaatsvindt', function () {
    $batch = ($this->createApprovedBatch)();
    $backup = ($this->createBackup)($batch);

    $observed = false;

    $this->connection->listen(
        function (QueryExecuted $event) use (
            $batch,
            &$observed,
        ): void {
            if (
                ! str_starts_with(
                    strtolower(ltrim($event->sql)),
                    'update ',
                )
                || ! str_contains(
                    $event->sql,
                    'timestamp_registration_fixture',
                )
                || $observed
            ) {
                return;
            }

            $observed = true;

            $registeredBatch = getTimestampCorrectionTestBatch(
                $batch,
            );

            expect($registeredBatch->status->value)
                ->toBe('executing')
                ->and($registeredBatch->execution_started_at)
                ->not->toBeNull()
                ->and($registeredBatch->applied_count)
                ->toBe(0)
                ->and($registeredBatch->execution_completed_at)
                ->toBeNull();

            $record = $this->connection
                ->table('timestamp_registration_fixture')
                ->where('id', 1)
                ->first();

            expect($record->created_at)
                ->toBe('2026-01-15 11:00:00');
        },
    );

    executeTimestampCorrectionTestBatch($batch, $backup);

    expect($observed)->toBeTrue();
});

test('een mislukte resultaatregistratie draait alle correcties en logwijzigingen terug', function () {
    $batch = ($this->createApprovedBatch)();
    $backup = ($this->createBackup)($batch);

    $registeredBatch = getTimestampCorrectionTestBatch($batch);

    $appliedLogs = 0;

    $dispatcher = TimestampCorrectionLog::getEventDispatcher();

    $eventName = 'eloquent.updated: '.TimestampCorrectionLog::class;

    $originalListeners = $dispatcher->getRawListeners()[$eventName] ?? [];

    TimestampCorrectionLog::updated(
        function (TimestampCorrectionLog $log) use (
            &$appliedLogs,
        ): void {
            if ($log->status->value !== 'applied') {
                return;
            }

            $appliedLogs++;

            if ($appliedLogs === 2) {
                throw new RuntimeException(
                    'Gesimuleerde fout tijdens resultaatregistratie.'
                );
            }
        },
    );

    try {
        expect(fn () => executeTimestampCorrectionTestBatch(
            $batch,
            $backup,
        ))->toThrow(
            RuntimeException::class,
            'Gesimuleerde fout tijdens resultaatregistratie.',
        );
    } finally {
        $dispatcher->forget($eventName);

        foreach ($originalListeners as $listener) {
            $dispatcher->listen($eventName, $listener);
        }
    }

    $registeredBatch->refresh();

    expect($appliedLogs)
        ->toBe(2)
        ->and($registeredBatch->status->value)
        ->toBe('failed')
        ->and($registeredBatch->execution_started_at)
        ->not->toBeNull()
        ->and($registeredBatch->execution_completed_at)
        ->toBeNull()
        ->and($registeredBatch->applied_count)
        ->toBe(0)
        ->and($registeredBatch->failed_at)
        ->not->toBeNull()
        ->and($registeredBatch->failure_reason)
        ->toBe(
            'De uitvoering is mislukt en de correctietransactie is volledig teruggedraaid.'
        );

    $logsAfter = $registeredBatch->logs()
        ->orderBy('id')
        ->get();

    expect($logsAfter)->toHaveCount(2);

    foreach ($logsAfter as $log) {
        expect($log->status->value)
            ->toBe('failed')
            ->and($log->failed_at)
            ->not->toBeNull()
            ->and($log->failure_reason)
            ->toBe($registeredBatch->failure_reason)
            ->and($log->approved_at)
            ->not->toBeNull()
            ->and($log->applied_at)
            ->toBeNull()
            ->and($log->applied_utc)
            ->toBeNull()
            ->and($log->applied_unix_timestamp)
            ->toBeNull();
    }
    $records = $this->connection
        ->table('timestamp_registration_fixture')
        ->get();

    foreach ($records as $record) {
        expect($record->created_at)
            ->toBe('2026-01-15 11:00:00')
            ->and($record->updated_at)
            ->toBeNull();
    }
});

test('een succesvol uitgevoerde correctiebatch kan niet opnieuw worden uitgevoerd', function () {
    $batch = ($this->createApprovedBatch)();
    $backup = ($this->createBackup)($batch);

    executeTimestampCorrectionTestBatch($batch, $backup);

    $registeredBatch = getTimestampCorrectionTestBatch($batch);

    $batchBefore = $registeredBatch->getRawOriginal();

    $logsBefore = $registeredBatch->logs()
        ->orderBy('id')
        ->get()
        ->map(fn ($log) => $log->getRawOriginal())
        ->all();

    expect(fn () => executeTimestampCorrectionTestBatch(
        $batch,
        $backup,
    ))->toThrow(
        RuntimeException::class,
        'Alleen goedgekeurde correctiebatches mogen worden uitgevoerd.',
    );

    $registeredBatch->refresh();

    expect($registeredBatch->getRawOriginal())
        ->toBe($batchBefore)
        ->and(
            $registeredBatch->logs()
                ->orderBy('id')
                ->get()
                ->map(fn ($log) => $log->getRawOriginal())
                ->all()
        )
        ->toBe($logsBefore);
});

test('een achtergebleven executing batch wordt niet automatisch hervat', function () {
    $batch = ($this->createApprovedBatch)();
    $backup = ($this->createBackup)($batch);

    $registeredBatch = getTimestampCorrectionTestBatch($batch);

    $this->connection
        ->table('timestamp_correction_batches')
        ->where('id', $registeredBatch->id)
        ->update([
            'status' => 'executing',
            'executed_by' => 'Eerdere uitvoerder',
            'execution_started_at' => now('UTC'),
            'backup_identifier' => $backup['uuid'],
            'backup_sha256' => $backup['hash'],
        ]);

    $registeredBatch->refresh();

    $batchBefore = $registeredBatch->getRawOriginal();

    expect(fn () => executeTimestampCorrectionTestBatch(
        $batch,
        $backup,
    ))->toThrow(
        RuntimeException::class,
        'Alleen goedgekeurde correctiebatches mogen worden uitgevoerd.',
    );

    $registeredBatch->refresh();

    expect($registeredBatch->getRawOriginal())
        ->toBe($batchBefore)
        ->and($registeredBatch->applied_count)
        ->toBe(0);

    $records = $this->connection
        ->table('timestamp_registration_fixture')
        ->get();

    foreach ($records as $record) {
        expect($record->created_at)
            ->toBe('2026-01-15 11:00:00');
    }
});

test('een ongeldige uitvoeringsback-up verhindert de startregistratie', function () {
    $batch = ($this->createApprovedBatch)();
    $backup = ($this->createBackup)($batch);

    $registeredBatch = getTimestampCorrectionTestBatch($batch);

    $batchBefore = $registeredBatch->getRawOriginal();

    $backup['hash'] = str_repeat('0', 64);

    expect(fn () => executeTimestampCorrectionTestBatch(
        $batch,
        $backup,
    ))->toThrow(RuntimeException::class);

    $registeredBatch->refresh();

    expect($registeredBatch->getRawOriginal())
        ->toBe($batchBefore)
        ->and($registeredBatch->status->value)
        ->toBe('approved')
        ->and($registeredBatch->execution_started_at)
        ->toBeNull()
        ->and($registeredBatch->backup_identifier)
        ->toBeNull();
});

test('een conflicterende registratie na goedkeuring wordt bij uitvoering gecontroleerd', function (
    string $batchStatus,
    string $logStatus,
    bool $blocked,
) {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $registeredBatch = getTimestampCorrectionTestBatch($batch);

    $originalLog = $registeredBatch->logs()
        ->orderBy('id')
        ->firstOrFail();

    $conflictingBatch = $registeredBatch->replicate();
    $conflictingBatch->setConnection('timestamp_test');

    $conflictingBatch->uuid = (string) Str::uuid();
    $conflictingBatch->status = $batchStatus;
    $conflictingBatch->save();

    $conflictingLog = $originalLog->replicate();
    $conflictingLog->setConnection('timestamp_test');

    $conflictingLog->timestamp_correction_batch_id =
        $conflictingBatch->id;

    $conflictingLog->status = $logStatus;
    $conflictingLog->save();

    if ($blocked) {
        expect(fn () => ($this->validateExecution)(
            $batch,
            $backup,
        ))->toThrow(
            RuntimeException::class,
            'Voor deze timestamp bestaat al',
        );
    } else {
        $result = ($this->validateExecution)(
            $batch,
            $backup,
        );

        expect($result['approved_proposals'])
            ->toHaveCount(2);
    }

    expect($registeredBatch->fresh()->status->value)
        ->toBe('approved')
        ->and($conflictingBatch->fresh()->status->value)
        ->toBe($batchStatus)
        ->and(
            $this->connection
                ->table('timestamp_registration_fixture')
                ->where('id', 1)
                ->value('created_at')
        )->toBe('2026-01-15 11:00:00');
})->with([
    'pending conflict' => ['pending', 'pending', true],
    'approved conflict' => ['approved', 'approved', true],
    'executing conflict' => ['executing', 'approved', true],
    'applied conflict' => ['applied', 'applied', true],
    'failed conflict' => ['failed', 'failed', true],
    'reverting conflict' => ['reverting', 'applied', true],
    'reverted registratie' => ['reverted', 'reverted', false],
    'skipped registratie' => ['applied', 'skipped', false],
    'cancelled pending registratie' => ['cancelled', 'pending', false],
    'cancelled approved registratie' => ['cancelled', 'approved', false],
]);

test('een mislukte uitvoering behoudt overgeslagen correctielogs', function () {
    $batch = ($this->createApprovedBatch)(true);
    $backup = ($this->createBackup)($batch);

    $registeredBatch = getTimestampCorrectionTestBatch($batch);

    $skippedLog = $registeredBatch->logs()
        ->where('status', 'skipped')
        ->firstOrFail();

    $skippedBefore = $skippedLog->getRawOriginal();

    $dispatcher = TimestampCorrectionLog::getEventDispatcher();

    $eventName = 'eloquent.updated: '.TimestampCorrectionLog::class;

    $originalListeners = $dispatcher->getRawListeners()[$eventName] ?? [];

    TimestampCorrectionLog::updated(
        function (TimestampCorrectionLog $log): void {
            if ($log->status->value === 'applied') {
                throw new RuntimeException(
                    'Gesimuleerde uitvoeringsfout.'
                );
            }
        },
    );

    try {
        expect(fn () => executeTimestampCorrectionTestBatch(
            $batch,
            $backup,
        ))->toThrow(
            RuntimeException::class,
            'Gesimuleerde uitvoeringsfout.',
        );
    } finally {
        $dispatcher->forget($eventName);

        foreach ($originalListeners as $listener) {
            $dispatcher->listen($eventName, $listener);
        }
    }

    $registeredBatch->refresh();

    expect($registeredBatch->status->value)
        ->toBe('failed')
        ->and($registeredBatch->approved_count)
        ->toBe(1)
        ->and($registeredBatch->skipped_count)
        ->toBe(1)
        ->and($registeredBatch->applied_count)
        ->toBe(0)
        ->and($registeredBatch->logs()->where('status', 'failed')->count())
        ->toBe(1)
        ->and($skippedLog->fresh()->getRawOriginal())
        ->toBe($skippedBefore);

    foreach (
        $this->connection
            ->table('timestamp_registration_fixture')
            ->get() as $record
    ) {
        expect($record->created_at)
            ->toBe('2026-01-15 11:00:00')
            ->and($record->updated_at)
            ->toBeNull();
    }
});

test('een mislukte foutregistratie vereist herstelcontrole', function () {
    $batch = ($this->createApprovedBatch)();
    $backup = ($this->createBackup)($batch);

    $registeredBatch = getTimestampCorrectionTestBatch($batch);

    $logsBefore = $registeredBatch->logs()
        ->orderBy('id')
        ->get()
        ->map(fn ($log) => $log->getRawOriginal())
        ->all();

    $failedLogs = 0;

    $dispatcher = TimestampCorrectionLog::getEventDispatcher();

    $eventName = 'eloquent.updated: '.TimestampCorrectionLog::class;

    $originalListeners = $dispatcher->getRawListeners()[$eventName] ?? [];

    TimestampCorrectionLog::updated(
        function (TimestampCorrectionLog $log) use (
            &$failedLogs,
        ): void {
            if ($log->status->value === 'applied') {
                throw new RuntimeException(
                    'Oorspronkelijke uitvoeringsfout.'
                );
            }

            if ($log->status->value === 'failed') {
                $failedLogs++;

                if ($failedLogs === 2) {
                    throw new RuntimeException(
                        'Gesimuleerde fout tijdens foutregistratie.'
                    );
                }
            }
        },
    );

    try {
        $caughtException = null;

        try {
            executeTimestampCorrectionTestBatch($batch, $backup);
        } catch (RuntimeException $exception) {
            $caughtException = $exception;
        }

        expect($caughtException)
            ->toBeInstanceOf(RuntimeException::class)
            ->and($caughtException->getMessage())
            ->toContain('Herstelcontrole is noodzakelijk.')
            ->and($caughtException->getPrevious())
            ->toBeInstanceOf(RuntimeException::class)
            ->and($caughtException->getPrevious()->getMessage())
            ->toBe('Oorspronkelijke uitvoeringsfout.');
    } finally {
        $dispatcher->forget($eventName);

        foreach ($originalListeners as $listener) {
            $dispatcher->listen($eventName, $listener);
        }
    }

    $registeredBatch->refresh();

    expect($failedLogs)
        ->toBe(2)
        ->and($registeredBatch->status->value)
        ->toBe('executing')
        ->and($registeredBatch->applied_count)
        ->toBe(0)
        ->and($registeredBatch->failed_at)
        ->toBeNull()
        ->and($registeredBatch->failure_reason)
        ->toBeNull()
        ->and(
            $registeredBatch->logs()
                ->orderBy('id')
                ->get()
                ->map(fn ($log) => $log->getRawOriginal())
                ->all()
        )->toBe($logsBefore);

    foreach (
        $this->connection
            ->table('timestamp_registration_fixture')
            ->get() as $record
    ) {
        expect($record->created_at)
            ->toBe('2026-01-15 11:00:00')
            ->and($record->updated_at)
            ->toBeNull();
    }
});

test('een onbevestigde rollback veroorzaakt geen automatische foutregistratie', function () {
    $batch = ($this->createApprovedBatch)();
    $backup = ($this->createBackup)($batch);

    $registeredBatch = getTimestampCorrectionTestBatch($batch);

    $logsBefore = $registeredBatch->logs()
        ->orderBy('id')
        ->get()
        ->map(fn ($log) => $log->getRawOriginal())
        ->all();

    $rollbackObserved = false;

    Event::listen(
        TransactionRolledBack::class,
        function (TransactionRolledBack $event) use (
            &$rollbackObserved,
        ): void {
            if (str_starts_with(
                $event->connectionName,
                'timestamp_correction_',
            )) {
                $rollbackObserved = true;

                throw new RuntimeException(
                    'Gesimuleerde rollbackfout.'
                );
            }
        },
    );

    $dispatcher = TimestampCorrectionLog::getEventDispatcher();

    $eventName = 'eloquent.updated: '.TimestampCorrectionLog::class;

    $originalListeners = $dispatcher->getRawListeners()[$eventName] ?? [];

    TimestampCorrectionLog::updated(
        function (TimestampCorrectionLog $log): void {
            if ($log->status->value === 'applied') {
                throw new RuntimeException(
                    'Gesimuleerde correctiefout.'
                );
            }
        },
    );

    try {
        expect(fn () => executeTimestampCorrectionTestBatch(
            $batch,
            $backup,
        ))->toThrow(
            RuntimeException::class,
            'Herstelcontrole is noodzakelijk.',
        );
    } finally {
        Event::forget(TransactionRolledBack::class);

        $dispatcher->forget($eventName);

        foreach ($originalListeners as $listener) {
            $dispatcher->listen($eventName, $listener);
        }
    }

    $registeredBatch->refresh();

    expect($rollbackObserved)
        ->toBeTrue()
        ->and($registeredBatch->status->value)
        ->toBe('executing')
        ->and($registeredBatch->applied_count)
        ->toBe(0)
        ->and($registeredBatch->failed_at)
        ->toBeNull()
        ->and($registeredBatch->failure_reason)
        ->toBeNull()
        ->and(
            $registeredBatch->logs()
                ->orderBy('id')
                ->get()
                ->map(fn ($log) => $log->getRawOriginal())
                ->all()
        )->toBe($logsBefore);

    foreach (
        $this->connection
            ->table('timestamp_registration_fixture')
            ->get() as $record
    ) {
        expect($record->created_at)
            ->toBe('2026-01-15 11:00:00')
            ->and($record->updated_at)
            ->toBeNull();
    }
});

test('een onzeker commitresultaat veroorzaakt geen onterechte foutregistratie', function () {
    $batch = ($this->createApprovedBatch)();
    $backup = ($this->createBackup)($batch);

    $commitCount = 0;

    Event::listen(
        TransactionCommitted::class,
        function (TransactionCommitted $event) use (
            &$commitCount,
        ): void {
            if (! str_starts_with(
                $event->connectionName,
                'timestamp_correction_',
            )) {
                return;
            }

            $commitCount++;

            if ($commitCount === 2) {
                throw new RuntimeException(
                    'Gesimuleerde fout na correctiecommit.'
                );
            }
        },
    );

    try {
        expect(fn () => executeTimestampCorrectionTestBatch(
            $batch,
            $backup,
        ))->toThrow(
            RuntimeException::class,
            'De uitkomst van de correctietransactie is onzeker.',
        );
    } finally {
        Event::forget(TransactionCommitted::class);
    }

    $registeredBatch = getTimestampCorrectionTestBatch($batch);

    expect($commitCount)
        ->toBe(2)
        ->and($registeredBatch->status->value)
        ->toBe('applied')
        ->and($registeredBatch->applied_count)
        ->toBe(2)
        ->and($registeredBatch->execution_completed_at)
        ->not->toBeNull()
        ->and($registeredBatch->failed_at)
        ->toBeNull()
        ->and($registeredBatch->failure_reason)
        ->toBeNull()
        ->and($registeredBatch->logs()->where('status', 'applied')->count())
        ->toBe(2);

    foreach (
        $this->connection
            ->table('timestamp_registration_fixture')
            ->get() as $record
    ) {
        expect($record->created_at)
            ->toBe('2026-01-15 12:00:00')
            ->and($record->updated_at)
            ->toBeNull();
    }

    expect(fn () => executeTimestampCorrectionTestBatch(
        $batch,
        $backup,
    ))->toThrow(
        RuntimeException::class,
        'Alleen goedgekeurde correctiebatches mogen worden uitgevoerd.',
    );
});
