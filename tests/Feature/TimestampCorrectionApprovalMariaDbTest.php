<?php

use App\Data\TimestampCorrection\TimestampHistoricalEvidence;
use App\Data\TimestampCorrection\TimestampInventoryItem;
use App\Models\TimestampCorrectionBatch;
use App\Models\TimestampCorrectionLog;
use App\Services\TimestampClassificationService;
use App\Services\TimestampConversionService;
use App\Services\TimestampCorrectionApprovalDocumentService;
use App\Services\TimestampCorrectionApprovalService;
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
use Tests\Support\TestMariaDbConfiguration;

beforeEach(function () {
    if (getenv('RUN_MARIADB_TESTS') !== '1') {
        $this->markTestSkipped(
            'MariaDB-integratietests zijn niet geactiveerd.'
        );
    }

    $config = TestMariaDbConfiguration::make();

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

test('alle geregistreerde correcties kunnen gezamenlijk worden goedgekeurd', function () {
    $batch = ($this->createRegisteredBatch)();

    $result = ($this->approveBatch)($batch);

    $registeredBatch = $this->connection
        ->table('timestamp_correction_batches')
        ->first();

    expect($result['status'])
        ->toBe('approved')
        ->and($result['approved_count'])
        ->toBe(2)
        ->and($result['skipped_count'])
        ->toBe(0)
        ->and($registeredBatch->status)
        ->toBe('approved')
        ->and((int) $registeredBatch->approved_count)
        ->toBe(2)
        ->and((int) $registeredBatch->skipped_count)
        ->toBe(0)
        ->and($this->connection
            ->table('timestamp_correction_logs')
            ->where('status', 'approved')
            ->count())
        ->toBe(2);
});

test('een gedeeltelijke goedkeuring registreert goedgekeurde en overgeslagen logs', function () {
    $batch = ($this->createRegisteredBatch)();

    $result = ($this->approveBatch)(
        $batch,
        [$batch['identities'][0]],
    );

    $logs = $this->connection
        ->table('timestamp_correction_logs')
        ->orderBy('id')
        ->get();

    expect($result['approved_count'])
        ->toBe(1)
        ->and($result['skipped_count'])
        ->toBe(1)
        ->and($logs[0]->status)
        ->toBe('approved')
        ->and($logs[0]->approved_at)
        ->not->toBeNull()
        ->and($logs[0]->skipped_at)
        ->toBeNull()
        ->and($logs[1]->status)
        ->toBe('skipped')
        ->and($logs[1]->approved_at)
        ->toBeNull()
        ->and($logs[1]->skipped_at)
        ->not->toBeNull()
        ->and($logs[1]->skip_reason)
        ->toBe('Niet geselecteerd voor goedkeuring.');
});

test('de verantwoordelijke het tijdstip en de opmerkingen worden geregistreerd', function () {
    $batch = ($this->createRegisteredBatch)();

    ($this->approveBatch)(
        $batch,
        operator: '  Testgoedkeurder  ',
        notes: '  Historische bewijsvoering gecontroleerd.  ',
    );

    $registeredBatch = $this->connection
        ->table('timestamp_correction_batches')
        ->first();

    $logs = $this->connection
        ->table('timestamp_correction_logs')
        ->get();

    expect($registeredBatch->approved_by)
        ->toBe('Testgoedkeurder')
        ->and($registeredBatch->approval_notes)
        ->toBe('Historische bewijsvoering gecontroleerd.')
        ->and($registeredBatch->approved_at)
        ->not->toBeNull();

    foreach ($logs as $log) {
        expect($log->approved_at)
            ->toBe($registeredBatch->approved_at)
            ->and($log->approval_notes)
            ->toBe($registeredBatch->approval_notes);
    }
});

test('goedkeuring verandert geen oorspronkelijke timestamps', function () {
    $batch = ($this->createRegisteredBatch)();

    ($this->approveBatch)($batch);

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

test('een reeds goedgekeurde batch kan niet opnieuw worden goedgekeurd', function () {
    $batch = ($this->createRegisteredBatch)();

    ($this->approveBatch)($batch);

    expect(fn () => ($this->approveBatch)($batch))
        ->toThrow(
            RuntimeException::class,
            __('Uitsluitend een wachtende correctiebatch kan worden goedgekeurd'),
        );
});

test('een batch met een andere status dan pending wordt geweigerd', function (
    string $status,
) {
    $batch = ($this->createRegisteredBatch)();

    $this->connection
        ->table('timestamp_correction_batches')
        ->update(['status' => $status]);

    expect(fn () => ($this->approveBatch)($batch))
        ->toThrow(
            RuntimeException::class,
            __('Uitsluitend een wachtende correctiebatch kan worden goedgekeurd'),
        );
})->with([
    'cancelled',
    'executing',
    'applied',
    'failed',
    'reverting',
    'reverted',
]);

test('een ongeldige goedkeuringsselectie wordt geweigerd', function (
    array $selection,
) {
    $batch = ($this->createRegisteredBatch)();

    expect(fn () => ($this->approveBatch)(
        $batch,
        $selection,
    ))->toThrow(RuntimeException::class);

    ($this->assertPendingBatch)($batch);
})->with([
    'lege selectie' => [[]],
    'ongeldige hash' => [['ongeldig']],
    'dubbele hash' => [[
        str_repeat('a', 64),
        str_repeat('a', 64),
    ]],
    'onbekende hash' => [[str_repeat('f', 64)]],
]);

test('een ontbrekende goedkeurder wordt geweigerd', function () {
    $batch = ($this->createRegisteredBatch)();

    expect(fn () => ($this->approveBatch)(
        $batch,
        operator: '   ',
    ))->toThrow(RuntimeException::class);

    ($this->assertPendingBatch)($batch);
});

test('een ongeldige batch UUID wordt geweigerd', function () {
    $batch = ($this->createRegisteredBatch)();

    $invalidBatch = $batch;
    $invalidBatch['batch_uuid'] = 'ongeldig';

    expect(fn () => ($this->approveBatch)($invalidBatch))
        ->toThrow(RuntimeException::class);

    ($this->assertPendingBatch)($batch);
});

test('een onbekende batch UUID wordt geweigerd', function () {
    $batch = ($this->createRegisteredBatch)();

    $unknownBatch = $batch;
    $unknownBatch['batch_uuid'] = (string) Str::uuid();

    expect(fn () => ($this->approveBatch)($unknownBatch))
        ->toThrow(
            RuntimeException::class,
            'De opgegeven correctiebatch bestaat niet',
        );

    ($this->assertPendingBatch)($batch);
});

test('een gewijzigd rapport verhindert goedkeuring', function () {
    $batch = ($this->createRegisteredBatch)();

    file_put_contents(
        $batch['report']['path'].'/inventory.jsonl',
        "Gewijzigde inhoud\n",
        FILE_APPEND,
    );

    expect(fn () => ($this->approveBatch)($batch))
        ->toThrow(RuntimeException::class);

    ($this->assertPendingBatch)($batch);
});

test('gewijzigde geregistreerde voorstelgegevens verhinderen goedkeuring', function (
    string $field,
    mixed $value,
) {
    $batch = ($this->createRegisteredBatch)();

    $this->connection
        ->table('timestamp_correction_logs')
        ->where('identity_hash', $batch['identities'][0])
        ->update([$field => $value]);

    expect(fn () => ($this->approveBatch)($batch))
        ->toThrow(
            RuntimeException::class,
            'Het geregistreerde correctielog wijkt af van het rapport',
        );

    ($this->assertPendingBatch)($batch);
})->with([
    'oorspronkelijke UTC' => [
        'original_utc',
        '2026-01-15 10:00:00',
    ],
    'oorspronkelijke Unix-timestamp' => [
        'original_unix_timestamp',
        1768471200,
    ],
    'voorgestelde UTC' => [
        'proposed_utc',
        '2026-01-15 13:00:00',
    ],
    'voorgestelde Unix-timestamp' => [
        'proposed_unix_timestamp',
        1768482000,
    ],
    'verschil in seconden' => [
        'difference_seconds',
        7200,
    ],
    'reden' => [
        'reason',
        'Gewijzigde reden',
    ],
    'bewijsvoering' => [
        'evidence',
        '{"gewijzigd":true}',
    ],
    'voorstelhash' => [
        'proposal_sha256',
        str_repeat('f', 64),
    ],
]);

test('ook gewijzigde gegevens van een overgeslagen log verhinderen goedkeuring', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->connection
        ->table('timestamp_correction_logs')
        ->where('identity_hash', $batch['identities'][1])
        ->update(['reason' => 'Gewijzigde reden']);

    expect(fn () => ($this->approveBatch)(
        $batch,
        [$batch['identities'][0]],
    ))->toThrow(
        RuntimeException::class,
        'Het geregistreerde correctielog wijkt af van het rapport',
    );

    ($this->assertPendingBatch)($batch);
});

test('een ontbrekende onafhankelijke bewijsverificatie verhindert goedkeuring', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->app->instance(
        TimestampClassificationService::class,
        new TimestampClassificationService(
            new TimestampConversionService,
            new TimestampEvidenceVerificationService,
        ),
    );

    $this->approvalService = app(
        TimestampCorrectionApprovalService::class,
    );

    expect(fn () => ($this->approveBatch)($batch))
        ->toThrow(
            RuntimeException::class,
            'De historische bewijsvoering kon niet opnieuw worden geverifieerd',
        );

    ($this->assertPendingBatch)($batch);
});

test('een gewijzigde oorspronkelijke timestamp verhindert goedkeuring', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 1)
        ->update([
            'created_at' => '2026-01-15 13:00:00',
        ]);

    expect(fn () => ($this->approveBatch)($batch))
        ->toThrow(
            RuntimeException::class,
            'De oorspronkelijke timestamp is gewijzigd',
        );

    ($this->assertPendingBatch)($batch);
});

test('een verwijderd oorspronkelijk record verhindert goedkeuring', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 1)
        ->delete();

    expect(fn () => ($this->approveBatch)($batch))
        ->toThrow(
            RuntimeException::class,
            'Het oorspronkelijke databaserecord bestaat niet meer',
        );

    ($this->assertPendingBatch)($batch);
});

test('een fout bij het tweede voorstel verhindert goedkeuring van de volledige batch', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 2)
        ->update([
            'created_at' => '2026-01-15 13:00:00',
        ]);

    expect(fn () => ($this->approveBatch)($batch))
        ->toThrow(
            RuntimeException::class,
            'De oorspronkelijke timestamp is gewijzigd',
        );

    ($this->assertPendingBatch)($batch);
});

test('een gewijzigde timestamp van een overgeslagen voorstel verhindert goedkeuring niet', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 2)
        ->update([
            'created_at' => '2026-01-15 13:00:00',
        ]);

    $result = ($this->approveBatch)(
        $batch,
        [$batch['identities'][0]],
    );

    expect($result['approved_count'])
        ->toBe(1)
        ->and($result['skipped_count'])
        ->toBe(1);
});

test('een afwijkend aantal geregistreerde logs verhindert goedkeuring', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->connection
        ->table('timestamp_correction_logs')
        ->where('identity_hash', $batch['identities'][1])
        ->delete();

    expect(fn () => ($this->approveBatch)($batch))
        ->toThrow(
            RuntimeException::class,
            'Het aantal correctielogs komt niet overeen',
        );

    expect($this->connection
        ->table('timestamp_correction_batches')
        ->value('status'))
        ->toBe('pending');
});

test('inconsistente batchtellers verhinderen goedkeuring', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->connection
        ->table('timestamp_correction_batches')
        ->update(['approved_count' => 1]);

    expect(fn () => ($this->approveBatch)($batch))
        ->toThrow(
            RuntimeException::class,
            'De correctiebatch bevat inconsistente registratiegegevens',
        );
});

test('een afwijkende logstatus verhindert goedkeuring', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->connection
        ->table('timestamp_correction_logs')
        ->where('identity_hash', $batch['identities'][0])
        ->update(['status' => 'approved']);

    expect(fn () => ($this->approveBatch)($batch))
        ->toThrow(
            RuntimeException::class,
            'Een correctielog bevat een ongeldige status',
        );
});

test('een verbindingsalias kan de databasecontrole niet omzeilen', function () {
    $batch = ($this->createRegisteredBatch)();

    expect(fn () => ($this->approveBatch)(
        $batch,
        connectionName: 'timestamp_test_alias',
    ))->toThrow(
        RuntimeException::class,
        'De correctiebatch behoort tot een andere databaseomgeving',
    );

    ($this->assertPendingBatch)($batch);
});

test('een fout tijdens het opslaan van het tweede log veroorzaakt volledige rollback', function () {
    $batch = ($this->createRegisteredBatch)();

    $dispatcher = TimestampCorrectionLog::getEventDispatcher();

    TimestampCorrectionLog::setEventDispatcher(
        clone $dispatcher,
    );

    try {
        $secondIdentity = $batch['identities'][1];

        TimestampCorrectionLog::updating(
            function ($log) use ($secondIdentity) {
                if ($log->identity_hash === $secondIdentity) {
                    throw new RuntimeException(
                        'Gesimuleerde opslagfout.',
                    );
                }
            },
        );

        expect(fn () => ($this->approveBatch)($batch))
            ->toThrow(
                RuntimeException::class,
                'Gesimuleerde opslagfout',
            );

        ($this->assertPendingBatch)($batch);
    } finally {
        TimestampCorrectionLog::setEventDispatcher(
            $dispatcher,
        );
    }
});

test('goedkeuring behoudt de oorspronkelijke sessietijdzone', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->connection->statement(
        "SET SESSION time_zone = '+02:00'"
    );

    ($this->approveBatch)($batch);

    expect($this->inventoryService->getSessionTimezone('timestamp_test'))
        ->toBe('+02:00');
});

test('de goedkeuringshash wordt correct in de database opgeslagen', function () {
    $batch = ($this->createRegisteredBatch)();

    $result = ($this->approveBatch)($batch);

    $registeredBatch = $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->first();

    expect($registeredBatch->approval_sha256)
        ->toBe($result['approval_sha256'])
        ->toBe(hash_file(
            'sha256',
            $result['approval_path'].'/approval.json',
        ))
        ->toMatch('/^[a-f0-9]{64}$/');
});

test('de gepubliceerde goedkeuringsdocumenten komen overeen met de databasebatch', function () {
    $batch = ($this->createRegisteredBatch)();

    $result = ($this->approveBatch)(
        $batch,
        [$batch['identities'][0]],
        'Testgoedkeurder',
        'Gedeeltelijke goedkeuring',
    );

    $registeredBatch = $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->first();

    $document = app(
        TimestampCorrectionApprovalDocumentService::class
    )->validatePublishedDocuments(
        $batch['batch_uuid'],
        $registeredBatch->approval_sha256,
    );

    expect($document['batch_uuid'])
        ->toBe($registeredBatch->uuid)
        ->and($document['report_identifier'])
        ->toBe($registeredBatch->report_identifier)
        ->and($document['report_sha256'])
        ->toBe($registeredBatch->report_sha256)
        ->and($document['approved_by'])
        ->toBe($registeredBatch->approved_by)
        ->and($document['approved_at'])
        ->toBe($registeredBatch->approved_at)
        ->and($document['approval_notes'])
        ->toBe($registeredBatch->approval_notes)
        ->and($document['selected_count'])
        ->toBe((int) $registeredBatch->selected_count)
        ->and($document['approved_count'])
        ->toBe((int) $registeredBatch->approved_count)
        ->and($document['skipped_count'])
        ->toBe((int) $registeredBatch->skipped_count)
        ->and($result['approval_sha256'])
        ->toBe($registeredBatch->approval_sha256);
});

test('alle documentbeslissingen komen overeen met de opgeslagen correctielogs', function () {
    $batch = ($this->createRegisteredBatch)();

    $result = ($this->approveBatch)(
        $batch,
        [$batch['identities'][0]],
    );

    $document = json_decode(
        file_get_contents($result['approval_path'].'/approval.json'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );

    $decisions = collect($document['decisions'])
        ->keyBy('identity_hash');

    $logs = $this->connection
        ->table('timestamp_correction_logs')
        ->get();

    expect($decisions->count())->toBe($logs->count());

    foreach ($logs as $log) {
        $decision = $decisions[$log->identity_hash];

        expect($decision['status'])
            ->toBe($log->status)
            ->and($decision['proposal_sha256'])
            ->toBe($log->proposal_sha256)
            ->and($decision['table_name'])
            ->toBe($log->table_name)
            ->and($decision['record_key'])
            ->toBe(json_decode($log->record_key, true))
            ->and($decision['column_name'])
            ->toBe($log->column_name)
            ->and($decision['original_utc'])
            ->toBe($log->original_utc)
            ->and($decision['proposed_utc'])
            ->toBe($log->proposed_utc)
            ->and($decision['difference_seconds'])
            ->toBe((int) $log->difference_seconds)
            ->and($decision['approval_notes'])
            ->toBe($log->approval_notes)
            ->and($decision['skip_reason'])
            ->toBe($log->skip_reason)
            ->and($decision['approved_at'])
            ->toBe($log->approved_at)
            ->and($decision['skipped_at'])
            ->toBe($log->skipped_at);
    }
});

test('een succesvolle goedkeuring publiceert uitsluitend definitieve documenten', function () {
    $batch = ($this->createRegisteredBatch)();

    $result = ($this->approveBatch)($batch);

    $expectedPath = $this->reportStoragePath
        .'/approvals/'.$batch['batch_uuid'];

    expect($result['approval_path'])
        ->toBe($expectedPath)
        ->and(is_dir($expectedPath))
        ->toBeTrue()
        ->and(is_dir($expectedPath.'.partial'))
        ->toBeFalse()
        ->and(is_file($expectedPath.'/approval.json'))
        ->toBeTrue()
        ->and(is_file($expectedPath.'/approval.txt'))
        ->toBeTrue();
});

test('een mislukte documentgeneratie draait de volledige goedkeuring terug', function () {
    $batch = ($this->createRegisteredBatch)();

    $path = $this->reportStoragePath
        .'/approvals/'.$batch['batch_uuid'].'.partial';

    File::makeDirectory($path, 0700, true);

    chmod(dirname($path), 0700);
    chmod($path, 0700);

    expect(fn () => ($this->approveBatch)($batch))
        ->toThrow(RuntimeException::class);

    ($this->assertPendingBatch)($batch);

    $registeredBatch = $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->first();

    expect($registeredBatch->approval_sha256)
        ->toBeNull()
        ->and(is_dir($path))
        ->toBeTrue()
        ->and(is_dir(substr($path, 0, -8)))
        ->toBeFalse();
});

test('een mislukte publicatie behoudt de databasegoedkeuring en tijdelijke documenten', function () {
    $batch = ($this->createRegisteredBatch)();

    $documentService = app(
        TimestampCorrectionApprovalDocumentService::class
    );

    $mock = Mockery::mock(
        TimestampCorrectionApprovalDocumentService::class,
        [
            app(TimestampCorrectionFileService::class),
        ],
    )->makePartial();

    $mock->shouldReceive('publishDocuments')
        ->once()
        ->andThrow(new RuntimeException(
            'Gesimuleerde publicatiefout.'
        ));

    $this->app->instance(
        TimestampCorrectionApprovalDocumentService::class,
        $mock,
    );

    $this->approvalService = app(
        TimestampCorrectionApprovalService::class
    );

    expect(fn () => ($this->approveBatch)($batch))
        ->toThrow(
            RuntimeException::class,
            'Herstel is noodzakelijk',
        );

    $registeredBatch = $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->first();

    $path = $this->reportStoragePath
        .'/approvals/'.$batch['batch_uuid'];

    expect($registeredBatch->status)
        ->toBe('approved')
        ->and((int) $registeredBatch->approved_count)
        ->toBe(2)
        ->and($registeredBatch->approval_sha256)
        ->not->toBeNull()
        ->and(is_dir($path))
        ->toBeFalse()
        ->and(is_dir($path.'.partial'))
        ->toBeTrue()
        ->and(is_file($path.'.partial/approval.json'))
        ->toBeTrue()
        ->and(is_file($path.'.partial/approval.txt'))
        ->toBeTrue()
        ->and(hash_file(
            'sha256',
            $path.'.partial/approval.json',
        ))
        ->toBe($registeredBatch->approval_sha256)
        ->and($this->connection
            ->table('timestamp_correction_logs')
            ->where('status', 'approved')
            ->count())
        ->toBe(2);

    expect(fn () => $documentService->validatePublishedDocuments(
        $batch['batch_uuid'],
        $registeredBatch->approval_sha256,
    ))->toThrow(RuntimeException::class);
});

test('documentgeneratie en publicatie wijzigen geen oorspronkelijke timestamps', function () {
    $batch = ($this->createRegisteredBatch)();

    $original = $this->connection
        ->table('timestamp_registration_fixture')
        ->orderBy('id')
        ->get()
        ->map(fn ($record) => (array) $record)
        ->all();

    ($this->approveBatch)($batch);

    $current = $this->connection
        ->table('timestamp_registration_fixture')
        ->orderBy('id')
        ->get()
        ->map(fn ($record) => (array) $record)
        ->all();

    expect($current)->toBe($original);
});

test('een volledig goedgekeurde batch doorstaat de inhoudelijke documentvalidatie', function () {
    $batch = ($this->createRegisteredBatch)();

    ($this->approveBatch)($batch);

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $logs = $registeredBatch->logs()->get();

    $document = app(TimestampCorrectionApprovalDocumentService::class)
        ->validateApprovedBatch($registeredBatch, $logs);

    expect($document['batch_uuid'])
        ->toBe($batch['batch_uuid'])
        ->and($document['approved_count'])
        ->toBe(2)
        ->and($document['skipped_count'])
        ->toBe(0)
        ->and($document['decisions'])
        ->toHaveCount(2);
});

test('een gedeeltelijk goedgekeurde batch doorstaat de inhoudelijke documentvalidatie', function () {
    $batch = ($this->createRegisteredBatch)();

    ($this->approveBatch)(
        $batch,
        [$batch['identities'][0]],
    );

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $document = app(TimestampCorrectionApprovalDocumentService::class)
        ->validateApprovedBatch(
            $registeredBatch,
            $registeredBatch->logs()->get(),
        );

    expect($document['approved_count'])
        ->toBe(1)
        ->and($document['skipped_count'])
        ->toBe(1)
        ->and($document['decisions'])
        ->toHaveCount(2);
});

test('een ontbrekende of ongeldige goedkeuringshash verhindert inhoudelijke validatie', function ($hash) {
    $batch = ($this->createRegisteredBatch)();

    ($this->approveBatch)($batch);

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $registeredBatch->approval_sha256 = $hash;

    expect(fn () => app(TimestampCorrectionApprovalDocumentService::class)
        ->validateApprovedBatch(
            $registeredBatch,
            $registeredBatch->logs()->get(),
        ))
        ->toThrow(RuntimeException::class);
})->with([
    'ontbrekende hash' => [null],
    'lege hash' => '',
    'ongeldige hash' => 'invalid',
    'afwijkende hash' => str_repeat('b', 64),
]);

test('gewijzigde batchgegevens verhinderen inhoudelijke goedkeuringsvalidatie', function ($field, $value) {
    $batch = ($this->createRegisteredBatch)();

    ($this->approveBatch)($batch);

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $registeredBatch->{$field} = $value;

    expect(fn () => app(TimestampCorrectionApprovalDocumentService::class)
        ->validateApprovedBatch(
            $registeredBatch,
            $registeredBatch->logs()->get(),
        ))
        ->toThrow(RuntimeException::class);
})->with([
    'verbinding' => ['connection_name', 'other_connection'],
    'database' => ['database_name', 'other_database'],
    'databaseversie' => ['database_version', 'other_version'],
    'applicatietijdzone' => ['application_timezone', 'Europe/Amsterdam'],
    'sessietijdzone' => ['database_session_timezone', 'SYSTEM'],
    'brontijdzone' => ['source_timezone', 'Europe/Amsterdam'],
    'Git-versie' => ['git_commit', str_repeat('a', 40)],
    'rapportidentificatie' => ['report_identifier', 'other_report'],
    'rapporthash' => ['report_sha256', str_repeat('b', 64)],
    'schemaversie' => ['schema_version', 2],
    'goedkeurder' => ['approved_by', 'Andere goedkeurder'],
    'goedkeuringstijdstip' => ['approved_at', '2026-01-15 12:00:00'],
    'goedkeuringsopmerkingen' => ['approval_notes', 'Gewijzigde opmerkingen'],
    'inventarisatieaantal' => ['inventory_count', 999],
    'geselecteerd aantal' => ['selected_count', 999],
    'goedgekeurd aantal' => ['approved_count', 999],
    'overgeslagen aantal' => ['skipped_count', 999],
]);

test('gewijzigde correctielogs verhinderen inhoudelijke goedkeuringsvalidatie', function ($field, $value) {
    $batch = ($this->createRegisteredBatch)();

    ($this->approveBatch)($batch);

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $logs = $registeredBatch->logs()->get();

    $logs->first()->{$field} = $value;

    expect(fn () => app(TimestampCorrectionApprovalDocumentService::class)
        ->validateApprovedBatch($registeredBatch, $logs))
        ->toThrow(RuntimeException::class);
})->with([
    'identiteit' => ['identity_hash', str_repeat('c', 64)],
    'voorstelhash' => ['proposal_sha256', str_repeat('d', 64)],
    'tabelnaam' => ['table_name', 'other_table'],
    'primaire sleutel' => ['record_key', ['id' => '999']],
    'kolomnaam' => ['column_name', 'updated_at'],
    'oorspronkelijke UTC' => ['original_utc', '2026-01-15 10:00:00'],
    'oorspronkelijke Unix-timestamp' => ['original_unix_timestamp', 1768471200],
    'voorgestelde UTC' => ['proposed_utc', '2026-01-15 13:00:00'],
    'voorgestelde Unix-timestamp' => ['proposed_unix_timestamp', 1768482000],
    'verschil in seconden' => ['difference_seconds', 7200],
    'reden' => ['reason', 'Gewijzigde reden'],
    'goedkeuringsopmerkingen' => ['approval_notes', 'Gewijzigde opmerkingen'],
    'goedkeuringstijdstip' => ['approved_at', '2026-01-15 12:00:00'],
]);

test('een gewijzigd overgeslagen correctielog verhindert inhoudelijke goedkeuringsvalidatie', function () {
    $batch = ($this->createRegisteredBatch)();

    ($this->approveBatch)(
        $batch,
        [$batch['identities'][0]],
    );

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $logs = $registeredBatch->logs()->get();

    $skippedLog = $logs->first(
        fn ($log) => $log->status->value === 'skipped',
    );

    $skippedLog->skip_reason = 'Gewijzigde reden';

    expect(fn () => app(TimestampCorrectionApprovalDocumentService::class)
        ->validateApprovedBatch($registeredBatch, $logs))
        ->toThrow(RuntimeException::class);
});

test('een ontbrekend correctielog verhindert inhoudelijke goedkeuringsvalidatie', function () {
    $batch = ($this->createRegisteredBatch)();

    ($this->approveBatch)($batch);

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $logs = $registeredBatch->logs()->get()->take(1);

    expect(fn () => app(TimestampCorrectionApprovalDocumentService::class)
        ->validateApprovedBatch($registeredBatch, $logs))
        ->toThrow(RuntimeException::class);
});

test('een dubbele correctielog verhindert inhoudelijke goedkeuringsvalidatie', function () {
    $batch = ($this->createRegisteredBatch)();

    ($this->approveBatch)($batch);

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $log = $registeredBatch->logs()->firstOrFail();

    expect(fn () => app(TimestampCorrectionApprovalDocumentService::class)
        ->validateApprovedBatch($registeredBatch, [$log, $log]))
        ->toThrow(RuntimeException::class);
});

test('de volgorde van aangeleverde correctielogs beïnvloedt de inhoudelijke validatie niet', function () {
    $batch = ($this->createRegisteredBatch)();

    ($this->approveBatch)($batch);

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $logs = $registeredBatch->logs()->orderBy('id')->get();

    $service = app(TimestampCorrectionApprovalDocumentService::class);

    expect($service->validateApprovedBatch(
        $registeredBatch,
        $logs->reverse(),
    ))->toBe(
        $service->validateApprovedBatch($registeredBatch, $logs)
    );
});

test('inhoudelijke goedkeuringsvalidatie verandert geen databasegegevens', function () {
    $batch = ($this->createRegisteredBatch)();

    ($this->approveBatch)($batch);

    $tables = [
        'timestamp_correction_batches',
        'timestamp_correction_logs',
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

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    app(TimestampCorrectionApprovalDocumentService::class)
        ->validateApprovedBatch(
            $registeredBatch,
            $registeredBatch->logs()->get(),
        );

    foreach ($tables as $table) {
        expect($this->connection
            ->table($table)
            ->orderBy('id')
            ->get()
            ->toJson())
            ->toBe($before[$table]);
    }
});
