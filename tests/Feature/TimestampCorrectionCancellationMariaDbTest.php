<?php

use App\Data\TimestampCorrection\TimestampHistoricalEvidence;
use App\Data\TimestampCorrection\TimestampInventoryItem;
use App\Services\TimestampClassificationService;
use App\Services\TimestampConversionService;
use App\Services\TimestampCorrectionApprovalService;
use App\Services\TimestampCorrectionCancellationDocumentService;
use App\Services\TimestampCorrectionCancellationService;
use App\Services\TimestampCorrectionFileService;
use App\Services\TimestampCorrectionRegistrationService;
use App\Services\TimestampCorrectionReportService;
use App\Services\TimestampEvidenceVerificationService;
use App\Services\TimestampInventoryService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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

test('een geregistreerde correctiebatch kan worden geannuleerd', function () {
    $batch = ($this->createRegisteredBatch)();

    $result = app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testannuleerder',
        'Correctie niet langer noodzakelijk.',
    );

    $storedBatch = $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->first();

    expect($result['status'])
        ->toBe('cancelled')
        ->and($result['previous_status'])
        ->toBe('pending')
        ->and($storedBatch->status)
        ->toBe('cancelled')
        ->and($storedBatch->cancelled_by)
        ->toBe('Testannuleerder')
        ->and($storedBatch->cancellation_reason)
        ->toBe('Correctie niet langer noodzakelijk.')
        ->and($storedBatch->cancelled_at)
        ->not->toBeNull()
        ->and($storedBatch->cancellation_sha256)
        ->toBe($result['cancellation_sha256'])
        ->and((int) $storedBatch->applied_count)
        ->toBe(0);
});

test('een goedgekeurde correctiebatch kan worden geannuleerd', function () {
    $batch = ($this->createRegisteredBatch)();

    $approval = ($this->approveBatch)($batch);

    $result = app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testannuleerder',
        'Goedkeuring ingetrokken.',
    );

    $storedBatch = $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->first();

    expect($result['previous_status'])
        ->toBe('approved')
        ->and($storedBatch->status)
        ->toBe('cancelled')
        ->and($storedBatch->approval_sha256)
        ->toBe($approval['approval_sha256'])
        ->and($storedBatch->approved_by)
        ->toBe('Testgoedkeurder')
        ->and((int) $storedBatch->approved_count)
        ->toBe(2)
        ->and(is_dir($approval['approval_path']))
        ->toBeTrue();
});

test('annulering behoudt alle oorspronkelijke correctielogs', function (bool $approved) {
    $batch = ($this->createRegisteredBatch)();

    if ($approved) {
        ($this->approveBatch)(
            $batch,
            [$batch['identities'][0]],
        );
    }

    $batchId = $batch['registration']['batch_id'];

    $before = $this->connection
        ->table('timestamp_correction_logs')
        ->where('timestamp_correction_batch_id', $batchId)
        ->orderBy('id')
        ->get()
        ->toJson();

    app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testannuleerder',
        'Controle van logbehoud.',
    );

    $after = $this->connection
        ->table('timestamp_correction_logs')
        ->where('timestamp_correction_batch_id', $batchId)
        ->orderBy('id')
        ->get()
        ->toJson();

    expect($after)->toBe($before);
})->with([
    'geregistreerde batch' => [false],
    'gedeeltelijk goedgekeurde batch' => [true],
]);

test('annulering wijzigt geen oorspronkelijke timestamps', function () {
    $batch = ($this->createRegisteredBatch)();

    $before = $this->connection
        ->table('timestamp_registration_fixture')
        ->orderBy('id')
        ->get()
        ->toJson();

    app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testannuleerder',
        'Controle van oorspronkelijke timestamps.',
    );

    $after = $this->connection
        ->table('timestamp_registration_fixture')
        ->orderBy('id')
        ->get()
        ->toJson();

    expect($after)->toBe($before);
});

test('een geannuleerde correctie kan opnieuw worden geregistreerd', function () {
    $batch = ($this->createRegisteredBatch)();

    app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testannuleerder',
        'Nieuwe registratie noodzakelijk.',
    );

    $registration = ($this->registerReport)($batch['report']);

    expect($registration['status'])
        ->toBe('pending')
        ->and($registration['batch_uuid'])
        ->not->toBe($batch['batch_uuid'])
        ->and($registration['registered_count'])
        ->toBe(2)
        ->and($this->connection->table('timestamp_correction_batches')->count())
        ->toBe(2)
        ->and($this->connection->table('timestamp_correction_logs')->count())
        ->toBe(4);
});

test('een ongeldige batchstatus verhindert annulering', function (string $status) {
    $batch = ($this->createRegisteredBatch)();

    $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->update(['status' => $status]);

    expect(fn () => app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testannuleerder',
        'Ongeldige statusovergang.',
    ))->toThrow(RuntimeException::class);

    expect(
        $this->connection
            ->table('timestamp_correction_batches')
            ->where('uuid', $batch['batch_uuid'])
            ->value('status')
    )->toBe($status);
})->with([
    'cancelled',
    'executing',
    'applied',
    'failed',
    'reverting',
    'reverted',
]);

test('een ongeldige verantwoordelijke of reden verhindert annulering', function (
    string $operator,
    string $reason,
) {
    $batch = ($this->createRegisteredBatch)();

    expect(fn () => app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        $batch['batch_uuid'],
        $operator,
        $reason,
    ))->toThrow(RuntimeException::class);

    ($this->assertPendingBatch)($batch);
})->with([
    'lege verantwoordelijke' => ['', 'Geldige reden'],
    'verantwoordelijke met spaties' => ['   ', 'Geldige reden'],
    'te lange verantwoordelijke' => [str_repeat('a', 256), 'Geldige reden'],
    'lege reden' => ['Testannuleerder', ''],
    'reden met spaties' => ['Testannuleerder', '   '],
    'te lange reden' => ['Testannuleerder', str_repeat('a', 10001)],
]);

test('annuleringsgegevens worden genormaliseerd', function () {
    $batch = ($this->createRegisteredBatch)();

    app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        $batch['batch_uuid'],
        '  Testannuleerder  ',
        '  Geldige annuleringsreden.  ',
    );

    $storedBatch = $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->first();

    expect($storedBatch->cancelled_by)
        ->toBe('Testannuleerder')
        ->and($storedBatch->cancellation_reason)
        ->toBe('Geldige annuleringsreden.');
});

test('een ongeldige batch UUID verhindert annulering', function () {
    expect(fn () => app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        'ongeldige-uuid',
        'Testannuleerder',
        'Geldige reden.',
    ))->toThrow(RuntimeException::class);

    ($this->assertNoRegistrations)();
});

test('een ontbrekende correctiebatch kan niet worden geannuleerd', function () {
    expect(fn () => app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        (string) Str::uuid(),
        'Testannuleerder',
        'Geldige reden.',
    ))->toThrow(RuntimeException::class);

    ($this->assertNoRegistrations)();
});

test('een afwijkende verbindingsnaam verhindert annulering', function () {
    $batch = ($this->createRegisteredBatch)();

    expect(fn () => app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test_alias',
        $batch['batch_uuid'],
        'Testannuleerder',
        'Geldige reden.',
    ))->toThrow(RuntimeException::class);

    ($this->assertPendingBatch)($batch);
});

test('een afwijkend aantal correctielogs verhindert annulering', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->update(['selected_count' => 1]);

    expect(fn () => app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testannuleerder',
        'Geldige reden.',
    ))->toThrow(RuntimeException::class);

    ($this->assertPendingBatch)($batch);
});

test('een onverwachte logstatus verhindert annulering', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->connection
        ->table('timestamp_correction_logs')
        ->where(
            'timestamp_correction_batch_id',
            $batch['registration']['batch_id'],
        )
        ->update(['status' => 'applied']);

    expect(fn () => app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testannuleerder',
        'Geldige reden.',
    ))->toThrow(RuntimeException::class);

    expect(
        $this->connection
            ->table('timestamp_correction_batches')
            ->where('uuid', $batch['batch_uuid'])
            ->value('status')
    )->toBe('pending');
});

test('annuleringsdocumenten worden gepubliceerd met de opgeslagen integriteitshash', function () {
    $batch = ($this->createRegisteredBatch)();

    $result = app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testannuleerder',
        'Controle van annuleringsdocumenten.',
    );

    $document = app(TimestampCorrectionCancellationDocumentService::class)
        ->validatePublishedDocuments(
            $batch['batch_uuid'],
            $result['cancellation_sha256'],
        );

    expect(is_file($result['cancellation_path'].'/cancellation.json'))
        ->toBeTrue()
        ->and(is_file($result['cancellation_path'].'/cancellation.txt'))
        ->toBeTrue()
        ->and(is_dir($result['cancellation_path'].'.partial'))
        ->toBeFalse()
        ->and($document['batch_uuid'])
        ->toBe($batch['batch_uuid'])
        ->and($document['previous_status'])
        ->toBe('pending')
        ->and($document['status'])
        ->toBe('cancelled')
        ->and($document['cancelled_by'])
        ->toBe('Testannuleerder')
        ->and($document['cancellation_reason'])
        ->toBe('Controle van annuleringsdocumenten.');
});

test('een fout tijdens documentvoorbereiding draait de annulering terug', function () {
    $batch = ($this->createRegisteredBatch)();

    $documentService = Mockery::mock(
        TimestampCorrectionCancellationDocumentService::class,
    );

    $documentService
        ->shouldReceive('prepareDocuments')
        ->once()
        ->andThrow(new RuntimeException('Gesimuleerde documentfout.'));

    app()->instance(
        TimestampCorrectionCancellationDocumentService::class,
        $documentService,
    );

    expect(fn () => app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testannuleerder',
        'Rollbackcontrole.',
    ))->toThrow(RuntimeException::class);

    ($this->assertPendingBatch)($batch);

    $storedBatch = $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->first();

    expect($storedBatch->cancelled_at)
        ->toBeNull()
        ->and($storedBatch->cancelled_by)
        ->toBeNull()
        ->and($storedBatch->cancellation_reason)
        ->toBeNull()
        ->and($storedBatch->cancellation_sha256)
        ->toBeNull();
});

test('een publicatiefout na de commit behoudt de opgeslagen annulering', function () {
    $batch = ($this->createRegisteredBatch)();

    $documentService = Mockery::mock(
        TimestampCorrectionCancellationDocumentService::class,
        [app(TimestampCorrectionFileService::class)],
    )->makePartial();

    $documentService
        ->shouldReceive('publishDocuments')
        ->once()
        ->andThrow(new RuntimeException('Gesimuleerde publicatiefout.'));

    app()->instance(
        TimestampCorrectionCancellationDocumentService::class,
        $documentService,
    );

    expect(fn () => app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testannuleerder',
        'Publicatiefoutcontrole.',
    ))->toThrow(RuntimeException::class, 'Herstel is noodzakelijk');

    $storedBatch = $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->first();

    expect($storedBatch->status)
        ->toBe('cancelled')
        ->and($storedBatch->cancelled_at)
        ->not->toBeNull()
        ->and($storedBatch->cancellation_sha256)
        ->not->toBeNull();

    $temporaryPath = config('timestamp-correction.storage_path')
        .'/cancellations/'
        .$batch['batch_uuid']
        .'.partial';

    expect(is_dir($temporaryPath))
        ->toBeTrue()
        ->and(is_file($temporaryPath.'/cancellation.json'))
        ->toBeTrue()
        ->and(is_file($temporaryPath.'/cancellation.txt'))
        ->toBeTrue();
});

test('annulering behoudt de oorspronkelijke sessietijdzone', function () {
    $batch = ($this->createRegisteredBatch)();

    $before = $this->connection
        ->selectOne('SELECT @@session.time_zone AS timezone')
        ->timezone;

    app(TimestampCorrectionCancellationService::class)->cancel(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testannuleerder',
        'Controle van sessietijdzone.',
    );

    $after = $this->connection
        ->selectOne('SELECT @@session.time_zone AS timezone')
        ->timezone;

    expect($after)->toBe($before);
});
