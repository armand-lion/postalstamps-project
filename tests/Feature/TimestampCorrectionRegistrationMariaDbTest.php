<?php

use App\Data\TimestampCorrection\TimestampHistoricalEvidence;
use App\Data\TimestampCorrection\TimestampInventoryItem;
use App\Enums\TimestampCorrectionClassification;
use App\Services\TimestampClassificationService;
use App\Services\TimestampConversionService;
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

test('een bewezen correctievoorstel wordt als pending geregistreerd', function () {
    $proposal = ($this->createProposal)();

    expect($proposal->classification)
        ->toBe(TimestampCorrectionClassification::CorrectionRequired);

    $report = ($this->createReport)([$proposal]);

    $result = ($this->registerReport)($report);

    $batch = $this->connection
        ->table('timestamp_correction_batches')
        ->first();

    $log = $this->connection
        ->table('timestamp_correction_logs')
        ->first();

    expect($result['registered_count'])
        ->toBe(1)
        ->and($result['status'])
        ->toBe('pending')
        ->and($batch->uuid)
        ->toBe($result['batch_uuid'])
        ->and($batch->status)
        ->toBe('pending')
        ->and($batch->created_by)
        ->toBe('Testoperator')
        ->and($batch->report_sha256)
        ->toBe($report['hash'])
        ->and((int) $batch->selected_count)
        ->toBe(1)
        ->and((int) $batch->approved_count)
        ->toBe(0)
        ->and($log->status)
        ->toBe('pending')
        ->and($log->classification)
        ->toBe('correction_required')
        ->and($log->original_utc)
        ->toBe('2026-01-15 11:00:00')
        ->and($log->proposed_utc)
        ->toBe('2026-01-15 12:00:00')
        ->and((int) $log->difference_seconds)
        ->toBe(3600)
        ->and($log->source_timezone)
        ->toBeNull()
        ->and($log->historical_local_time)
        ->toBeNull()
        ->and($log->historical_offset_seconds)
        ->toBeNull();
});

test('registratie wijzigt de oorspronkelijke timestamp niet', function () {
    $report = ($this->createReport)([
        ($this->createProposal)(),
    ]);

    ($this->registerReport)($report);

    $record = $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 1)
        ->first();

    expect($record->created_at)
        ->toBe('2026-01-15 11:00:00')
        ->and($record->updated_at)
        ->toBeNull();
});

test('meerdere correctievoorstellen worden in dezelfde batch geregistreerd', function () {
    $report = ($this->createReport)([
        ($this->createProposal)('1'),
        ($this->createProposal)('2'),
    ]);

    $result = ($this->registerReport)($report);

    expect($result['registered_count'])
        ->toBe(2)
        ->and($this->connection->table('timestamp_correction_batches')->count())
        ->toBe(1)
        ->and($this->connection->table('timestamp_correction_logs')->count())
        ->toBe(2);
});

test('uitsluitend geselecteerde correctievoorstellen worden geregistreerd', function () {
    $report = ($this->createReport)([
        ($this->createProposal)('1'),
        ($this->createProposal)('2'),
    ]);

    ($this->registerReport)(
        $report,
        [$report['identities'][1]],
    );

    $log = $this->connection
        ->table('timestamp_correction_logs')
        ->first();

    expect($this->connection->table('timestamp_correction_logs')->count())
        ->toBe(1)
        ->and(json_decode($log->record_key, true))
        ->toBe(['id' => '2']);
});

test('een onzeker correctievoorstel wordt geweigerd', function () {
    $report = ($this->createReport)([
        ($this->createProposal)(verified: false),
    ]);

    expect(fn () => ($this->registerReport)($report))
        ->toThrow(
            RuntimeException::class,
            'Alleen bewezen noodzakelijke correcties',
        );

    ($this->assertNoRegistrations)();
});

test('een voorstel zonder echte onafhankelijke verificatie wordt geweigerd', function () {
    $report = ($this->createReport)([
        ($this->createProposal)(),
    ]);

    $this->app->instance(
        TimestampClassificationService::class,
        new TimestampClassificationService(
            new TimestampConversionService,
            new TimestampEvidenceVerificationService,
        ),
    );

    $this->registrationService = app(
        TimestampCorrectionRegistrationService::class,
    );

    expect(fn () => ($this->registerReport)($report))
        ->toThrow(
            RuntimeException::class,
            'De historische bewijsvoering kon niet opnieuw worden geverifieerd',
        );

    ($this->assertNoRegistrations)();
});

test('een dubbele actieve registratie wordt geweigerd', function () {
    $report = ($this->createReport)([
        ($this->createProposal)(),
    ]);

    ($this->registerReport)($report);

    expect(fn () => ($this->registerReport)($report))
        ->toThrow(
            RuntimeException::class,
            'Voor deze timestamp bestaat al',
        );

    expect($this->connection->table('timestamp_correction_batches')->count())
        ->toBe(1)
        ->and($this->connection->table('timestamp_correction_logs')->count())
        ->toBe(1);
});

test('een verbindingsalias kan de dubbele registratiecontrole niet omzeilen', function () {
    $firstReport = ($this->createReport)([
        ($this->createProposal)(),
    ]);

    ($this->registerReport)($firstReport);

    $secondReport = ($this->createReport)(
        [
            ($this->createProposal)(
                connectionName: 'timestamp_test_alias',
            ),
        ],
        'timestamp_test_alias',
    );

    expect($secondReport['identities'][0])
        ->not->toBe($firstReport['identities'][0]);

    expect(fn () => ($this->registerReport)(
        $secondReport,
        connectionName: 'timestamp_test_alias',
    ))->toThrow(
        RuntimeException::class,
        'Voor deze timestamp bestaat al',
    );

    expect($this->connection->table('timestamp_correction_batches')->count())
        ->toBe(1)
        ->and($this->connection->table('timestamp_correction_logs')->count())
        ->toBe(1);
});

test('een gewijzigde oorspronkelijke timestamp verhindert registratie', function () {
    $report = ($this->createReport)([
        ($this->createProposal)(),
    ]);

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 1)
        ->update([
            'created_at' => '2026-01-15 13:00:00',
        ]);

    expect(fn () => ($this->registerReport)($report))
        ->toThrow(
            RuntimeException::class,
            'De oorspronkelijke timestamp is gewijzigd',
        );

    ($this->assertNoRegistrations)();
});

test('een verwijderd oorspronkelijk record verhindert registratie', function () {
    $report = ($this->createReport)([
        ($this->createProposal)(),
    ]);

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 1)
        ->delete();

    expect(fn () => ($this->registerReport)($report))
        ->toThrow(
            RuntimeException::class,
            'Het oorspronkelijke databaserecord bestaat niet meer',
        );

    ($this->assertNoRegistrations)();
});

test('een ontbrekend geselecteerd voorstel veroorzaakt een volledige rollback', function () {
    $report = ($this->createReport)([
        ($this->createProposal)(),
    ]);

    expect(fn () => ($this->registerReport)(
        $report,
        [
            $report['identities'][0],
            str_repeat('f', 64),
        ],
    ))->toThrow(
        RuntimeException::class,
        'Niet alle geselecteerde correctievoorstellen zijn gevonden',
    );

    ($this->assertNoRegistrations)();
});

test('een fout bij het tweede voorstel draait ook het eerste voorstel terug', function () {
    $report = ($this->createReport)([
        ($this->createProposal)('1'),
        ($this->createProposal)('2'),
    ]);

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 2)
        ->update([
            'created_at' => '2026-01-15 13:00:00',
        ]);

    expect(fn () => ($this->registerReport)($report))
        ->toThrow(
            RuntimeException::class,
            'De oorspronkelijke timestamp is gewijzigd',
        );

    ($this->assertNoRegistrations)();
});

test('een dubbele geselecteerde identiteit in het rapport veroorzaakt rollback', function () {
    $proposal = ($this->createProposal)();

    $report = ($this->createReport)([
        $proposal,
        $proposal,
    ]);

    expect(fn () => ($this->registerReport)(
        $report,
        [$report['identities'][0]],
    ))->toThrow(
        RuntimeException::class,
        'Het rapport bevat een dubbele geselecteerde identiteit',
    );

    ($this->assertNoRegistrations)();
});

test('een ongeldige selectie wordt geweigerd', function (array $selection) {
    $report = ($this->createReport)([
        ($this->createProposal)(),
    ]);

    expect(fn () => ($this->registerReport)(
        $report,
        $selection,
    ))->toThrow(RuntimeException::class);

    ($this->assertNoRegistrations)();
})->with([
    'lege selectie' => [[]],
    'ongeldige hash' => [['ongeldig']],
    'dubbele hash' => [[
        str_repeat('a', 64),
        str_repeat('a', 64),
    ]],
]);

test('een ontbrekende verantwoordelijke wordt geweigerd', function () {
    $report = ($this->createReport)([
        ($this->createProposal)(),
    ]);

    expect(fn () => ($this->registerReport)(
        $report,
        operator: '   ',
    ))->toThrow(RuntimeException::class);

    ($this->assertNoRegistrations)();
});

test('een gewijzigd rapport verhindert registratie', function () {
    $report = ($this->createReport)([
        ($this->createProposal)(),
    ]);

    file_put_contents(
        $report['path'].'/inventory.jsonl',
        "Gewijzigde inhoud\n",
        FILE_APPEND,
    );

    expect(fn () => ($this->registerReport)($report))
        ->toThrow(RuntimeException::class);

    ($this->assertNoRegistrations)();
});

test('een afwijkende verbindingsnaam in het rapport wordt geweigerd', function () {
    $report = ($this->createReport)([
        ($this->createProposal)(),
    ]);

    expect(fn () => ($this->registerReport)(
        $report,
        connectionName: 'timestamp_test_alias',
    ))->toThrow(
        RuntimeException::class,
        'De databaseomgeving komt niet overeen',
    );

    ($this->assertNoRegistrations)();
});

test('een gewijzigde reden wordt ondanks een geldige voorstelhash geweigerd', function () {
    $report = ($this->createReport)(
        [($this->createProposal)()],
        modifyRecord: function (array $record) {
            $record['reason'] = 'Gewijzigde historische beoordeling';

            $proposalData = [
                'schema_version' => $record['schema_version'],
                'identity_hash' => $record['identity_hash'],
                'original_utc' => $record['original_utc'],
                'original_unix_timestamp' => $record['original_unix_timestamp'],
                'classification' => $record['classification'],
                'source_timezone' => $record['source_timezone'],
                'historical_local_time' => $record['historical_local_time'],
                'historical_offset_seconds' => $record['historical_offset_seconds'],
                'proposed_utc' => $record['proposed_utc'],
                'proposed_unix_timestamp' => $record['proposed_unix_timestamp'],
                'difference_seconds' => $record['difference_seconds'],
                'is_ambiguous' => $record['is_ambiguous'],
                'reason' => $record['reason'],
                'evidence' => $record['evidence'],
            ];

            $record['proposal_sha256'] = ($this->invokeReportMethod)(
                'calculateDataHash',
                $proposalData,
            );

            return $record;
        },
    );

    expect(fn () => ($this->registerReport)($report))
        ->toThrow(
            RuntimeException::class,
            'De historische bewijsvoering kon niet opnieuw worden geverifieerd',
        );

    ($this->assertNoRegistrations)();
});

test('een niet-transactionele registratietabel verhindert registratie', function () {
    $report = ($this->createReport)([
        ($this->createProposal)(),
    ]);

    $this->connection->statement(
        'ALTER TABLE timestamp_correction_reversion_attempts
         DROP FOREIGN KEY timestamp_reversion_attempts_batch_foreign'
    );

    try {
        $this->connection->statement(
            'ALTER TABLE timestamp_correction_reversion_attempts ENGINE=MyISAM'
        );

        expect(fn () => ($this->registerReport)($report))
            ->toThrow(
                RuntimeException::class,
                'Registratietabel timestamp_correction_reversion_attempts',
            );

        ($this->assertNoRegistrations)();
    } finally {
        $this->connection->statement(
            'ALTER TABLE timestamp_correction_reversion_attempts ENGINE=InnoDB'
        );

        $this->connection->statement(
            'ALTER TABLE timestamp_correction_reversion_attempts
             ADD CONSTRAINT timestamp_reversion_attempts_batch_foreign
             FOREIGN KEY (timestamp_correction_batch_id)
             REFERENCES timestamp_correction_batches (id)
             ON DELETE RESTRICT'
        );
    }
});

test('registratie behoudt de oorspronkelijke sessietijdzone', function () {
    $report = ($this->createReport)([
        ($this->createProposal)(),
    ]);

    $this->connection->statement(
        "SET SESSION time_zone = '+02:00'"
    );

    ($this->registerReport)($report);

    expect($this->inventoryService->getSessionTimezone('timestamp_test'))
        ->toBe('+02:00');
});

test('eerdere correctieregistraties blokkeren afhankelijk van hun status', function (
    string $batchStatus,
    string $logStatus,
    bool $blocked,
) {
    $report = ($this->createReport)([
        ($this->createProposal)(),
    ]);

    ($this->registerReport)($report);

    $this->connection
        ->table('timestamp_correction_batches')
        ->update(['status' => $batchStatus]);

    $this->connection
        ->table('timestamp_correction_logs')
        ->update(['status' => $logStatus]);

    if ($blocked) {
        expect(fn () => ($this->registerReport)($report))
            ->toThrow(
                RuntimeException::class,
                'Voor deze timestamp bestaat al',
            );
    } else {
        ($this->registerReport)($report);
    }

    $expectedCount = $blocked ? 1 : 2;

    expect(
        $this->connection
            ->table('timestamp_correction_batches')
            ->count()
    )->toBe($expectedCount)
        ->and(
            $this->connection
                ->table('timestamp_correction_logs')
                ->count()
        )->toBe($expectedCount);
})->with([
    'goedgekeurd' => ['approved', 'approved', true],
    'in uitvoering' => ['executing', 'approved', true],
    'uitgevoerd' => ['applied', 'applied', true],
    'mislukt' => ['failed', 'failed', true],
    'wordt teruggedraaid' => ['reverting', 'applied', true],
    'teruggedraaid' => ['reverted', 'reverted', false],
    'overgeslagen' => ['applied', 'skipped', false],
    'geannuleerd voor goedkeuring' => ['cancelled', 'pending', false],
    'geannuleerd na goedkeuring' => ['cancelled', 'approved', false],
]);
