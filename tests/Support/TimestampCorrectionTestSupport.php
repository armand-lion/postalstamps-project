<?php

use App\Data\TimestampCorrection\TimestampHistoricalEvidence;
use App\Data\TimestampCorrection\TimestampInventoryItem;
use App\Models\TimestampCorrectionBatch;
use App\Services\TimestampClassificationService;
use App\Services\TimestampConversionService;
use App\Services\TimestampCorrectionApprovalService;
use App\Services\TimestampCorrectionExecutionService;
use App\Services\TimestampCorrectionFileService;
use App\Services\TimestampCorrectionRegistrationService;
use App\Services\TimestampCorrectionReportService;
use App\Services\TimestampCorrectionReversionValidationService;
use App\Services\TimestampCorrectionTransactionService;
use App\Services\TimestampEvidenceVerificationService;
use App\Services\TimestampInventoryService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

function registerTimestampCorrectionTestSupport(): void
{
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
        $this->reversionValidationService = app(
            TimestampCorrectionReversionValidationService::class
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

        $this->createBackup = function (
            array $batch,
            string $purpose = 'execution',
        ): array {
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
                $expectedStatus = $purpose === 'reversion'
                    ? 'applied'
                    : 'approved';

                if ($log->status->value !== $expectedStatus) {
                    continue;
                }

                $content .= json_encode([
                    'identity_hash' => $log->identity_hash,
                    'table_name' => $log->table_name,
                    'record_key' => $log->record_key,
                    'column_name' => $log->column_name,
                    'original_utc' => (
                        $purpose === 'reversion'
                            ? $log->applied_utc
                            : $log->original_utc
                    )->format('Y-m-d H:i:s'),
                    'original_unix_timestamp' => $purpose === 'reversion'
                        ? $log->applied_unix_timestamp
                        : $log->original_unix_timestamp,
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
                'verified_timestamp_count' => $purpose === 'reversion'
        ? $registeredBatch->applied_count
        : $registeredBatch->approved_count,
            ];

            $report = [
                'schema_version' => 1,
                'document_type' => 'timestamp_correction_restore_verification',
                'backup_uuid' => $uuid,
                'batch_uuid' => $registeredBatch->uuid,
                'purpose' => $purpose,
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
                'purpose' => $purpose,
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

        $this->createAppliedBatch = function (
            bool $partial = false,
        ): array {
            $batch = ($this->createApprovedBatch)($partial);

            $executionBackup = ($this->createBackup)($batch);

            $batch['execution'] = app(
                TimestampCorrectionExecutionService::class,
            )->execute(
                'timestamp_test',
                $batch['batch_uuid'],
                'Testuitvoerder',
                $executionBackup['uuid'],
                $executionBackup['hash'],
            );

            $batch['execution_backup'] = $executionBackup;

            return $batch;
        };

        $this->validateReversion = function (
            array $batch,
            array $backup,
            string $connectionName = 'timestamp_test',
            ?array $reversionStart = null,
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
                    $reversionStart,
                ): array {
                    return $this->reversionValidationService
                        ->validateReversion(
                            $connectionName,
                            $temporaryName,
                            $schema,
                            $batch['batch_uuid'],
                            $backup['uuid'],
                            $backup['hash'],
                            $reversionStart,
                        );
                },
            );
        };
    });

}
