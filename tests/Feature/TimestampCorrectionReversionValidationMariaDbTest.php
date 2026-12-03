<?php

use App\Data\TimestampCorrection\TimestampCorrectionExecutionContext;
use App\Models\TimestampCorrectionBatch;
use App\Models\TimestampCorrectionLog;
use App\Models\TimestampCorrectionReversionAttempt;
use App\Services\TimestampCorrectionFileService;
use App\Services\TimestampCorrectionReversionDocumentService;
use App\Services\TimestampCorrectionReversionRegistrationService;
use App\Services\TimestampCorrectionReversionService;
use App\Services\TimestampCorrectionReversionValidationService;
use App\Services\TimestampCorrectionTransactionService;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/TimestampCorrectionTestSupport.php';

registerTimestampCorrectionTestSupport();

test('een volledig uitgevoerde batch doorstaat de herstelvalidatie', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $result = ($this->validateReversion)($batch, $backup);

    expect($result['batch']->status->value)
        ->toBe('applied')
        ->and($result['batch']->applied_count)
        ->toBe(2)
        ->and($result['applied_proposals'])
        ->toHaveCount(2)
        ->and($result['active_attempt'])
        ->toBeNull()
        ->and($result['selected_backup_verification']['verified_count'])
        ->toBe(2);
});

test('een gedeeltelijk uitgevoerde batch bevat uitsluitend uitgevoerde herstelvoorstellen', function () {
    $batch = ($this->createAppliedBatch)(true);

    $backup = ($this->createBackup)($batch, 'reversion');

    $result = ($this->validateReversion)($batch, $backup);

    expect($result['batch']->applied_count)
        ->toBe(1)
        ->and($result['batch']->skipped_count)
        ->toBe(1)
        ->and($result['applied_proposals'])
        ->toHaveCount(1)
        ->and(array_keys($result['applied_proposals']))
        ->toBe([$batch['identities'][0]])
        ->and($result['selected_backup_verification']['verified_count'])
        ->toBe(1);
});

test('een gewijzigde gecorrigeerde timestamp verhindert herstelvalidatie', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 1)
        ->update([
            'created_at' => '2026-01-15 13:00:00',
        ]);

    expect(fn () => ($this->validateReversion)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'De gecorrigeerde timestamp is gewijzigd sinds de uitvoering.',
        );
});

test('een verwijderd gecorrigeerd record verhindert herstelvalidatie', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 1)
        ->delete();

    expect(fn () => ($this->validateReversion)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'Het gecorrigeerde databaserecord bestaat niet meer.',
        );
});

test('de oorspronkelijke uitvoeringsback-up wordt geweigerd voor herstel', function () {
    $batch = ($this->createAppliedBatch)();

    expect(fn () => ($this->validateReversion)(
        $batch,
        $batch['execution_backup'],
    ))->toThrow(
        RuntimeException::class,
        'De oorspronkelijke uitvoeringsback-up mag niet als herstelback-up worden gebruikt.',
    );
});

test('herstelvalidatie verandert geen databasegegevens', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $tables = [
        'timestamp_registration_fixture',
        'timestamp_correction_batches',
        'timestamp_correction_logs',
        'timestamp_correction_reversion_attempts',
    ];

    $before = [];

    foreach ($tables as $table) {
        $before[$table] = $this->connection
            ->table($table)
            ->orderBy('id')
            ->get()
            ->toJson();
    }

    ($this->validateReversion)($batch, $backup);

    foreach ($tables as $table) {
        expect(
            $this->connection
                ->table($table)
                ->orderBy('id')
                ->get()
                ->toJson(),
        )->toBe($before[$table]);
    }
});

test('een batch met een ongeldige status wordt geweigerd voor herstel', function ($status) {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->update(['status' => $status]);

    expect(fn () => ($this->validateReversion)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'De correctiebatch heeft geen geldige herstelstatus.',
        );
})->with([
    'pending',
    'approved',
    'executing',
    'failed',
    'cancelled',
    'reverting',
    'reverted',
]);

test('inconsistente batchaantallen verhinderen herstelvalidatie', function ($field, $value) {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->update([$field => $value]);

    expect(fn () => ($this->validateReversion)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'De correctiebatch bevat inconsistente herstelaantallen.',
        );
})->with([
    'geen goedgekeurde correcties' => ['approved_count', 0],
    'afwijkend selectieaantal' => ['selected_count', 3],
    'afwijkend inventarisatieaantal' => ['inventory_count', 1],
    'afwijkend uitvoeringsaantal' => ['applied_count', 1],
    'eerder herstelde correcties' => ['reverted_count', 1],
]);

test('een afwijkende databaseomgeving verhindert herstelvalidatie', function ($field, $value) {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->update([$field => $value]);

    expect(fn () => ($this->validateReversion)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'De databaseomgeving komt niet overeen met de correctiebatch.',
        );
})->with([
    'verbinding' => ['connection_name', 'andere_verbinding'],
    'database' => ['database_name', 'andere_database'],
    'databaseversie' => ['database_version', 'onbekend'],
    'applicatietijdzone' => ['application_timezone', 'Europe/Amsterdam'],
    'sessietijdzone' => ['database_session_timezone', '+01:00'],
]);

test('een ontbrekend correctielog verhindert herstelvalidatie', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $this->connection
        ->table('timestamp_correction_logs')
        ->where('identity_hash', $batch['identities'][0])
        ->delete();

    expect(fn () => ($this->validateReversion)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'Het aantal correctielogs komt niet overeen met de batch.',
        );
});

test('een ongeldige logstatus verhindert herstelvalidatie', function ($status) {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $this->connection
        ->table('timestamp_correction_logs')
        ->where('identity_hash', $batch['identities'][0])
        ->update(['status' => $status]);

    expect(fn () => ($this->validateReversion)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'Een correctielog heeft een ongeldige herstelstatus.',
        );
})->with([
    'pending',
    'approved',
    'failed',
    'reverted',
]);

test('afwijkende geregistreerde uitvoeringswaarden verhinderen herstelvalidatie', function ($field, $value) {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $this->connection
        ->table('timestamp_correction_logs')
        ->where('identity_hash', $batch['identities'][0])
        ->update([$field => $value]);

    expect(fn () => ($this->validateReversion)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'Een uitgevoerd correctielog is inconsistent.',
        );
})->with([
    'afwijkende UTC-waarde' => [
        'applied_utc',
        '2026-01-15 13:00:00',
    ],
    'afwijkende Unix-timestamp' => [
        'applied_unix_timestamp',
        1768482000,
    ],
    'ontbrekende UTC-waarde' => ['applied_utc', null],
    'ontbrekende Unix-timestamp' => ['applied_unix_timestamp', null],
    'ontbrekend uitvoeringstijdstip' => ['applied_at', null],
]);

test('gewijzigde historische goedkeuringsgegevens verhinderen herstelvalidatie', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->update([
            'approved_by' => 'Andere goedkeurder',
        ]);

    expect(fn () => ($this->validateReversion)($batch, $backup))
        ->toThrow(
            RuntimeException::class,
            'Het goedkeuringsdocument komt inhoudelijk niet overeen',
        );
});

test('een gewijzigde timestamp van een overgeslagen voorstel verhindert herstelvalidatie niet', function () {
    $batch = ($this->createAppliedBatch)(true);

    $backup = ($this->createBackup)($batch, 'reversion');

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 2)
        ->update([
            'created_at' => '2026-01-15 15:00:00',
        ]);

    $result = ($this->validateReversion)($batch, $backup);

    expect($result['applied_proposals'])
        ->toHaveCount(1)
        ->and(array_keys($result['applied_proposals']))
        ->toBe([$batch['identities'][0]])
        ->and(
            $this->connection
                ->table('timestamp_registration_fixture')
                ->where('id', 2)
                ->value('created_at'),
        )->toBe('2026-01-15 15:00:00');
});

test('een gewijzigde back-uphash verhindert herstelvalidatie', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $backup['hash'] = str_repeat('0', 64);

    expect(fn () => ($this->validateReversion)($batch, $backup))
        ->toThrow(RuntimeException::class);
});

test('een gewijzigd back-upbestand verhindert herstelvalidatie', function ($filename) {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    file_put_contents(
        $backup['path'].'/'.$filename,
        "\nGewijzigde inhoud",
        FILE_APPEND,
    );

    expect(fn () => ($this->validateReversion)($batch, $backup))
        ->toThrow(RuntimeException::class);
})->with([
    'database.sql',
    'selected-timestamps.jsonl',
    'restore-verification.json',
]);

test('een gewijzigd inventarisatierapport verhindert herstelvalidatie', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    file_put_contents(
        $batch['report']['path'].'/inventory.jsonl',
        "\n",
        FILE_APPEND,
    );

    expect(fn () => ($this->validateReversion)($batch, $backup))
        ->toThrow(RuntimeException::class);
});

function registerTimestampReversionTestStart(
    array $batch,
    array $backup,
): array {
    $transactionService = app(
        TimestampCorrectionTransactionService::class,
    );

    return $transactionService->withExclusiveLock(
        'timestamp_test',
        function (
            TimestampCorrectionExecutionContext $context,
        ) use (
            $transactionService,
            $batch,
            $backup,
        ): array {
            return $transactionService->executeTransaction(
                $context,
                fn () => app(
                    TimestampCorrectionReversionRegistrationService::class,
                )->registerReversionStart(
                    $context,
                    'timestamp_test',
                    $batch['batch_uuid'],
                    'Testhersteloperator',
                    $backup['uuid'],
                    $backup['hash'],
                ),
            );
        },
    );
}

function registerTimestampReversionTestFailure(
    array $batch,
    array $start,
): array {
    $transactionService = app(
        TimestampCorrectionTransactionService::class,
    );

    return $transactionService->withExclusiveLock(
        'timestamp_test',
        function (
            TimestampCorrectionExecutionContext $context,
        ) use (
            $transactionService,
            $batch,
            $start,
        ): array {
            return $transactionService->executeTransaction(
                $context,
                fn () => app(
                    TimestampCorrectionReversionRegistrationService::class,
                )->registerReversionFailure(
                    $context,
                    'timestamp_test',
                    $batch['batch_uuid'],
                    $start,
                    'Gesimuleerde mislukte herstelpoging.',
                ),
            );
        },
    );
}

test('een herstelpoging wordt duurzaam geregistreerd', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $start = registerTimestampReversionTestStart(
        $batch,
        $backup,
    );

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $attempt = TimestampCorrectionReversionAttempt::on('timestamp_test')
        ->where('uuid', $start['attempt_uuid'])
        ->firstOrFail();

    expect($registeredBatch->status->value)
        ->toBe('reverting')
        ->and($registeredBatch->applied_count)
        ->toBe(2)
        ->and($registeredBatch->reverted_count)
        ->toBe(0)
        ->and($registeredBatch->backup_identifier)
        ->toBe($batch['execution_backup']['uuid'])
        ->and($attempt->status->value)
        ->toBe('executing')
        ->and($attempt->backup_identifier)
        ->toBe($backup['uuid'])
        ->and($attempt->backup_sha256)
        ->toBe($backup['hash'])
        ->and($attempt->executed_by)
        ->toBe('Testhersteloperator')
        ->and($attempt->started_at)
        ->not->toBeNull()
        ->and($attempt->completed_at)
        ->toBeNull()
        ->and($attempt->failed_at)
        ->toBeNull();
});

test('een actieve herstelpoging verhindert een tweede startregistratie', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    registerTimestampReversionTestStart($batch, $backup);

    $secondBackup = ($this->createBackup)($batch, 'reversion');

    expect(fn () => registerTimestampReversionTestStart(
        $batch,
        $secondBackup,
    ))->toThrow(
        RuntimeException::class,
        'De correctiebatch heeft geen geldige herstelstatus.',
    );

    expect(
        TimestampCorrectionReversionAttempt::on('timestamp_test')
            ->count(),
    )->toBe(1);
});

test('een actieve herstelpoging doorstaat validatie met de juiste startregistratie', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $start = registerTimestampReversionTestStart($batch, $backup);

    $result = ($this->validateReversion)(
        $batch,
        $backup,
        'timestamp_test',
        $start,
    );

    expect($result['batch']->status->value)
        ->toBe('reverting')
        ->and($result['active_attempt']->uuid)
        ->toBe($start['attempt_uuid'])
        ->and($result['applied_proposals'])
        ->toHaveCount(2);
});

test('een afwijkende startregistratie verhindert herstelvalidatie', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $start = registerTimestampReversionTestStart($batch, $backup);

    $start['attempt_uuid'] = (string) Str::uuid();

    expect(fn () => ($this->validateReversion)(
        $batch,
        $backup,
        'timestamp_test',
        $start,
    ))->toThrow(
        RuntimeException::class,
        'Een eerdere of actieve herstelpoging verhindert het herstel.',
    );
});

test('een mislukte herstelpoging behoudt de oorspronkelijke uitvoeringsregistratie', function () {
    $batch = ($this->createAppliedBatch)(true);

    $backup = ($this->createBackup)($batch, 'reversion');

    $start = registerTimestampReversionTestStart($batch, $backup);

    $beforeLogs = $this->connection
        ->table('timestamp_correction_logs')
        ->orderBy('id')
        ->get()
        ->toJson();

    $beforeRecords = $this->connection
        ->table('timestamp_registration_fixture')
        ->orderBy('id')
        ->get()
        ->toJson();

    $result = registerTimestampReversionTestFailure(
        $batch,
        $start,
    );

    $attempt = TimestampCorrectionReversionAttempt::on('timestamp_test')
        ->where('uuid', $start['attempt_uuid'])
        ->firstOrFail();

    expect($result['status'])
        ->toBe('applied')
        ->and($result['attempt_status'])
        ->toBe('failed')
        ->and($result['applied_count'])
        ->toBe(1)
        ->and($result['reverted_count'])
        ->toBe(0)
        ->and($result['skipped_count'])
        ->toBe(1)
        ->and($attempt->failed_at)
        ->not->toBeNull()
        ->and($attempt->completed_at)
        ->toBeNull()
        ->and($attempt->failure_reason)
        ->toBe('Gesimuleerde mislukte herstelpoging.')
        ->and(
            $this->connection
                ->table('timestamp_correction_logs')
                ->orderBy('id')
                ->get()
                ->toJson(),
        )->toBe($beforeLogs)
        ->and(
            $this->connection
                ->table('timestamp_registration_fixture')
                ->orderBy('id')
                ->get()
                ->toJson(),
        )->toBe($beforeRecords);
});

test('een nieuwe herstelpoging vereist een nieuwe back-up', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $start = registerTimestampReversionTestStart($batch, $backup);

    registerTimestampReversionTestFailure($batch, $start);

    expect(fn () => registerTimestampReversionTestStart(
        $batch,
        $backup,
    ))->toThrow(
        RuntimeException::class,
        'Een nieuwe herstelpoging vereist een afzonderlijke back-up.',
    );

    $newBackup = ($this->createBackup)($batch, 'reversion');

    $newStart = registerTimestampReversionTestStart(
        $batch,
        $newBackup,
    );

    expect($newStart['attempt_uuid'])
        ->not->toBe($start['attempt_uuid'])
        ->and($newStart['attempt_status'])
        ->toBe('executing')
        ->and(
            TimestampCorrectionReversionAttempt::on('timestamp_test')
                ->count(),
        )->toBe(2);
});

test('een succesvolle herstelregistratie bewaart alle oorspronkelijke uitvoeringsgegevens', function (
    bool $partial,
) {
    $batch = ($this->createAppliedBatch)($partial);

    $backup = ($this->createBackup)($batch, 'reversion');

    $start = registerTimestampReversionTestStart($batch, $backup);

    $beforeBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $beforeLogs = $beforeBatch->logs()
        ->orderBy('id')
        ->get();

    $transactionService = app(
        TimestampCorrectionTransactionService::class,
    );

    $reportHash = str_repeat('a', 64);

    $result = $transactionService->withExclusiveLock(
        'timestamp_test',
        function (
            TimestampCorrectionExecutionContext $context,
        ) use (
            $transactionService,
            $batch,
            $start,
            $beforeLogs,
            $reportHash,
        ): array {
            return $transactionService->executeTransaction(
                $context,
                function () use (
                    $context,
                    $batch,
                    $start,
                    $beforeLogs,
                    $reportHash,
                ): array {
                    $verifiedTimestamps = [];

                    foreach ($beforeLogs as $log) {
                        if ($log->status->value !== 'applied') {
                            continue;
                        }

                        $originalUtc = $log->original_utc
                            ->utc()
                            ->format('Y-m-d H:i:s');

                        DB::connection($context->connectionName)
                            ->table($log->table_name)
                            ->where('id', $log->record_key['id'])
                            ->update([
                                $log->column_name => $originalUtc,
                            ]);

                        $verifiedTimestamps[] = [
                            'table_name' => $log->table_name,
                            'record_key' => $log->record_key,
                            'column_name' => $log->column_name,
                            'reverted_utc' => $originalUtc,
                            'reverted_unix_timestamp' => $log->original_unix_timestamp,
                        ];
                    }

                    return app(
                        TimestampCorrectionReversionRegistrationService::class,
                    )->registerReversionSuccess(
                        $context,
                        'timestamp_test',
                        $batch['batch_uuid'],
                        $start,
                        $verifiedTimestamps,
                        $reportHash,
                        'Testherstel voltooid.',
                    );
                },
            );
        },
    );

    $afterBatch = $beforeBatch->fresh();

    $attempt = TimestampCorrectionReversionAttempt::on('timestamp_test')
        ->where('uuid', $start['attempt_uuid'])
        ->firstOrFail();

    expect($result['status'])
        ->toBe('reverted')
        ->and($result['attempt_status'])
        ->toBe('completed')
        ->and($afterBatch->reverted_count)
        ->toBe($beforeBatch->applied_count)
        ->and($afterBatch->applied_count)
        ->toBe($beforeBatch->applied_count)
        ->and($afterBatch->skipped_count)
        ->toBe($beforeBatch->skipped_count)
        ->and($afterBatch->backup_identifier)
        ->toBe($beforeBatch->backup_identifier)
        ->and($afterBatch->backup_sha256)
        ->toBe($beforeBatch->backup_sha256)
        ->and($afterBatch->executed_by)
        ->toBe($beforeBatch->executed_by)
        ->and($afterBatch->reverted_by)
        ->toBe('Testhersteloperator')
        ->and($afterBatch->reversion_sha256)
        ->toBe($reportHash)
        ->and($attempt->report_sha256)
        ->toBe($reportHash)
        ->and($attempt->completed_at)
        ->not->toBeNull();

    foreach ($beforeLogs as $beforeLog) {
        $afterLog = $beforeLog->fresh();

        if ($beforeLog->status->value === 'skipped') {
            expect($afterLog->getAttributes())
                ->toBe($beforeLog->getAttributes());

            continue;
        }

        expect($afterLog->status->value)
            ->toBe('reverted')
            ->and($afterLog->applied_unix_timestamp)
            ->toBe($beforeLog->applied_unix_timestamp)
            ->and($afterLog->reverted_unix_timestamp)
            ->toBe($beforeLog->original_unix_timestamp)
            ->and($afterLog->reverted_at)
            ->not->toBeNull()
            ->and($afterLog->reversion_notes)
            ->toBe('Testherstel voltooid.');
    }
})->with([
    'volledige batch' => [false],
    'gedeeltelijke batch' => [true],
]);

function registerTimestampReversionTestSuccess(
    array $batch,
    array $start,
    array $verifiedTimestamps,
    string $reportHash = '',
): array {
    $transactionService = app(
        TimestampCorrectionTransactionService::class,
    );

    return $transactionService->withExclusiveLock(
        'timestamp_test',
        function (
            TimestampCorrectionExecutionContext $context,
        ) use (
            $transactionService,
            $batch,
            $start,
            $verifiedTimestamps,
            $reportHash,
        ): array {
            return $transactionService->executeTransaction(
                $context,
                fn () => app(
                    TimestampCorrectionReversionRegistrationService::class,
                )->registerReversionSuccess(
                    $context,
                    'timestamp_test',
                    $batch['batch_uuid'],
                    $start,
                    $verifiedTimestamps,
                    $reportHash === ''
                        ? str_repeat('a', 64)
                        : $reportHash,
                ),
            );
        },
    );
}

function getTimestampReversionTestValues(
    array $batch,
): array {
    return TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail()
        ->logs()
        ->where('status', 'applied')
        ->orderBy('id')
        ->get()
        ->map(fn ($log) => [
            'table_name' => $log->table_name,
            'record_key' => $log->record_key,
            'column_name' => $log->column_name,
            'reverted_utc' => $log->original_utc
                ->utc()
                ->format('Y-m-d H:i:s'),
            'reverted_unix_timestamp' => $log->original_unix_timestamp,
        ])
        ->all();
}

test('een afwijkende startregistratie verhindert resultaatregistratie', function (
    string $field,
    mixed $value,
) {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $start = registerTimestampReversionTestStart(
        $batch,
        $backup,
    );

    $start[$field] = $value;

    expect(fn () => registerTimestampReversionTestFailure(
        $batch,
        $start,
    ))->toThrow(
        RuntimeException::class,
        'De herstelpoging komt niet overeen met de oorspronkelijke startregistratie.',
    );
})->with([
    'batchidentificatie' => ['batch_id', 999999],
    'batchstatus' => ['status', 'applied'],
    'pogingidentificatie' => ['attempt_id', 999999],
    'pogingstatus' => ['attempt_status', 'failed'],
    'operator' => ['executed_by', 'Andere operator'],
    'back-uphash' => ['backup_sha256', str_repeat('0', 64)],
    'uitvoeringsaantal' => ['applied_count', 999],
]);

test('ongeldige geverifieerde timestamps verhinderen succesvolle herstelregistratie', function (
    string $scenario,
) {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $start = registerTimestampReversionTestStart(
        $batch,
        $backup,
    );

    $timestamps = getTimestampReversionTestValues($batch);

    $expectedMessage = match ($scenario) {
        'missing' => 'Het aantal geverifieerde herstelde timestamps is ongeldig.',
        'duplicate', 'unknown' => 'Een geverifieerde herstelde timestamp is onbekend of dubbel aangeleverd.',
        'utc', 'unix' => 'Een herstelde timestamp wijkt af van de oorspronkelijke waarde.',
        'structure' => 'Een geverifieerde herstelde timestamp heeft een ongeldige structuur.',
    };

    switch ($scenario) {
        case 'missing':
            array_pop($timestamps);
            break;

        case 'duplicate':
            $timestamps[1] = $timestamps[0];
            break;

        case 'unknown':
            $timestamps[0]['record_key'] = ['id' => '999999'];
            break;

        case 'utc':
            $timestamps[0]['reverted_utc'] =
                '2026-01-15 15:00:00';
            break;

        case 'unix':
            $timestamps[0]['reverted_unix_timestamp']++;
            break;

        case 'structure':
            unset($timestamps[0]['column_name']);
            break;
    }

    expect(fn () => registerTimestampReversionTestSuccess(
        $batch,
        $start,
        $timestamps,
    ))->toThrow(
        RuntimeException::class,
        $expectedMessage,
    );

    expect(
        TimestampCorrectionBatch::on('timestamp_test')
            ->where('uuid', $batch['batch_uuid'])
            ->firstOrFail()
            ->status
            ->value,
    )->toBe('reverting');
})->with([
    'ontbrekende timestamp' => ['missing'],
    'dubbele timestamp' => ['duplicate'],
    'onbekende timestamp' => ['unknown'],
    'afwijkende UTC-waarde' => ['utc'],
    'afwijkende Unix-timestamp' => ['unix'],
    'ongeldige structuur' => ['structure'],
]);

test('succesregistratie zonder daadwerkelijk herstelde timestamps wordt geweigerd', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $start = registerTimestampReversionTestStart(
        $batch,
        $backup,
    );

    $timestamps = getTimestampReversionTestValues($batch);

    expect(fn () => registerTimestampReversionTestSuccess(
        $batch,
        $start,
        $timestamps,
    ))->toThrow(
        RuntimeException::class,
        'De actuele databasewaarde komt niet overeen met de verwachte herstelwaarde.',
    );

    expect(
        TimestampCorrectionReversionAttempt::on('timestamp_test')
            ->where('uuid', $start['attempt_uuid'])
            ->firstOrFail()
            ->status
            ->value,
    )->toBe('executing');
});

test('foutregistratie wordt geweigerd wanneer de gecorrigeerde databasewaarde ontbreekt', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $start = registerTimestampReversionTestStart(
        $batch,
        $backup,
    );

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 1)
        ->update([
            'created_at' => '2026-01-15 15:00:00',
        ]);

    expect(fn () => registerTimestampReversionTestFailure(
        $batch,
        $start,
    ))->toThrow(
        RuntimeException::class,
        'De actuele databasewaarde komt niet overeen met de verwachte herstelwaarde.',
    );

    expect(
        TimestampCorrectionBatch::on('timestamp_test')
            ->where('uuid', $batch['batch_uuid'])
            ->firstOrFail()
            ->status
            ->value,
    )->toBe('reverting');

    expect(
        TimestampCorrectionReversionAttempt::on('timestamp_test')
            ->where('uuid', $start['attempt_uuid'])
            ->firstOrFail()
            ->status
            ->value,
    )->toBe('executing');
});

test('herstelregistratie buiten een actieve transactie wordt geweigerd', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $transactionService = app(
        TimestampCorrectionTransactionService::class,
    );

    $transactionService->withExclusiveLock(
        'timestamp_test',
        function (
            TimestampCorrectionExecutionContext $context,
        ) use ($batch, $backup): void {
            expect(fn () => app(
                TimestampCorrectionReversionRegistrationService::class,
            )->registerReversionStart(
                $context,
                'timestamp_test',
                $batch['batch_uuid'],
                'Testhersteloperator',
                $backup['uuid'],
                $backup['hash'],
            ))->toThrow(
                RuntimeException::class,
                'Herstelregistratie vereist een actieve UTC-transactie.',
            );
        },
    );

    expect(
        TimestampCorrectionReversionAttempt::on('timestamp_test')
            ->count(),
    )->toBe(0);
});

test('een ongeldige herstelrapporthash verhindert succesregistratie', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $start = registerTimestampReversionTestStart(
        $batch,
        $backup,
    );

    expect(fn () => registerTimestampReversionTestSuccess(
        $batch,
        $start,
        getTimestampReversionTestValues($batch),
        'ongeldige-hash',
    ))->toThrow(
        RuntimeException::class,
        'De herstelopmerkingen of rapporthash zijn ongeldig.',
    );
});

test('een uitgevoerde correctiebatch wordt volledig hersteld en geregistreerd', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $result = app(
        TimestampCorrectionReversionService::class,
    )->revert(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testhersteller',
        $backup['uuid'],
        $backup['hash'],
        'Volledig testherstel',
    );

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $attempt = TimestampCorrectionReversionAttempt::on('timestamp_test')
        ->where('uuid', $result['attempt_uuid'])
        ->firstOrFail();

    expect($result['status'])
        ->toBe('reverted')
        ->and($result['reverted_count'])
        ->toBe(2)
        ->and($result['reverted_table_count'])
        ->toBe(1)
        ->and($result['reverted_record_count'])
        ->toBe(2)
        ->and($result['verified_timestamp_count'])
        ->toBe(2)
        ->and($registeredBatch->status->value)
        ->toBe('reverted')
        ->and($registeredBatch->applied_count)
        ->toBe(2)
        ->and($registeredBatch->reverted_count)
        ->toBe(2)
        ->and($registeredBatch->reverted_by)
        ->toBe('Testhersteller')
        ->and($registeredBatch->reversion_notes)
        ->toBe('Volledig testherstel')
        ->and($attempt->status->value)
        ->toBe('completed')
        ->and($attempt->report_sha256)
        ->toBe($result['report_sha256'])
        ->and($registeredBatch->reversion_sha256)
        ->toBe($result['report_sha256']);

    foreach ($registeredBatch->logs()->get() as $log) {
        expect($log->status->value)
            ->toBe('reverted')
            ->and($log->applied_unix_timestamp)
            ->toBe(1768478400)
            ->and($log->reverted_unix_timestamp)
            ->toBe(1768474800);
    }

    $records = $this->connection
        ->table('timestamp_registration_fixture')
        ->orderBy('id')
        ->get();

    foreach ($records as $record) {
        expect($record->created_at)
            ->toBe('2026-01-15 11:00:00')
            ->and($record->updated_at)
            ->toBeNull();
    }
});

test('gedeeltelijk herstel behoudt alle overgeslagen timestamps en correctielogs', function () {
    $batch = ($this->createAppliedBatch)(true);

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $skippedLog = $registeredBatch->logs()
        ->where('status', 'skipped')
        ->firstOrFail();

    $skippedBefore = $skippedLog->getRawOriginal();

    $skippedRecordId = $skippedLog->record_key['id'];

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', $skippedRecordId)
        ->update([
            'created_at' => '2026-01-15 14:00:00',
        ]);

    $backup = ($this->createBackup)($batch, 'reversion');

    $result = app(
        TimestampCorrectionReversionService::class,
    )->revert(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testhersteller',
        $backup['uuid'],
        $backup['hash'],
    );

    expect($result['reverted_count'])
        ->toBe(1)
        ->and($result['skipped_count'])
        ->toBe(1)
        ->and($skippedLog->fresh()->getRawOriginal())
        ->toBe($skippedBefore)
        ->and(
            $this->connection
                ->table('timestamp_registration_fixture')
                ->where('id', $skippedRecordId)
                ->value('created_at')
        )
        ->toBe('2026-01-15 14:00:00');
});

test('een succesvol herstel publiceert een volledig verifieerbaar herstelrapport', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $result = app(
        TimestampCorrectionReversionService::class,
    )->revert(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testhersteller',
        $backup['uuid'],
        $backup['hash'],
    );

    $path = $result['report_path'];

    expect(is_dir($path))
        ->toBeTrue()
        ->and(is_dir($path.'.partial'))
        ->toBeFalse()
        ->and(is_file($path.'/reversion.json'))
        ->toBeTrue()
        ->and(is_file($path.'/reversion.txt'))
        ->toBeTrue()
        ->and(hash_file('sha256', $path.'/reversion.json'))
        ->toBe($result['report_sha256'])
        ->and(fileperms($path) & 0777)
        ->toBe(0700)
        ->and(fileperms($path.'/reversion.json') & 0777)
        ->toBe(0600)
        ->and(fileperms($path.'/reversion.txt') & 0777)
        ->toBe(0600);

    $document = app(
        TimestampCorrectionReversionDocumentService::class,
    )->validatePublishedDocuments(
        $batch['batch_uuid'],
        $result['attempt_uuid'],
        $result['report_sha256'],
    );

    expect($document['document_type'])
        ->toBe('timestamp_correction_reversion')
        ->and($document['batch_uuid'])
        ->toBe($batch['batch_uuid'])
        ->and($document['attempt_uuid'])
        ->toBe($result['attempt_uuid'])
        ->and($document['reversion_backup_identifier'])
        ->toBe($backup['uuid'])
        ->and($document['reversion_backup_sha256'])
        ->toBe($backup['hash'])
        ->and($document['verified_timestamps'])
        ->toHaveCount(2)
        ->and($document['chronology']['checked_record_count'])
        ->toBe(2)
        ->and($document['chronology']['check_count'])
        ->toBe(2);
});

test('een gewijzigd herstelrapport wordt geweigerd', function (
    string $filename,
) {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $result = app(
        TimestampCorrectionReversionService::class,
    )->revert(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testhersteller',
        $backup['uuid'],
        $backup['hash'],
    );

    file_put_contents(
        $result['report_path'].'/'.$filename,
        "\nOngeoorloofde wijziging",
        FILE_APPEND,
    );

    expect(fn () => app(
        TimestampCorrectionReversionDocumentService::class,
    )->validatePublishedDocuments(
        $batch['batch_uuid'],
        $result['attempt_uuid'],
        $result['report_sha256'],
    ))->toThrow(RuntimeException::class);
})->with([
    'JSON-rapport' => ['reversion.json'],
    'Tekstrapport' => ['reversion.txt'],
]);

test('een ontbrekend herstelrapportbestand wordt geweigerd', function (
    string $filename,
) {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $result = app(
        TimestampCorrectionReversionService::class,
    )->revert(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testhersteller',
        $backup['uuid'],
        $backup['hash'],
    );

    unlink($result['report_path'].'/'.$filename);

    expect(fn () => app(
        TimestampCorrectionReversionDocumentService::class,
    )->validatePublishedDocuments(
        $batch['batch_uuid'],
        $result['attempt_uuid'],
        $result['report_sha256'],
    ))->toThrow(RuntimeException::class);
})->with([
    'JSON-rapport' => ['reversion.json'],
    'Tekstrapport' => ['reversion.txt'],
]);

test('een mislukte herstelrapportvoorbereiding veroorzaakt een volledige rollback', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $this->mock(
        TimestampCorrectionReversionDocumentService::class,
        function ($mock) {
            $mock->shouldReceive('prepareDocuments')
                ->once()
                ->andThrow(
                    new RuntimeException('Gesimuleerde rapportagefout.')
                );

            $mock->shouldNotReceive('publishDocuments');
        },
    );

    expect(fn () => app(
        TimestampCorrectionReversionService::class,
    )->revert(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testhersteller',
        $backup['uuid'],
        $backup['hash'],
    ))->toThrow(
        RuntimeException::class,
        'Gesimuleerde rapportagefout.',
    );

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $attempt = $registeredBatch->reversionAttempts()->sole();

    expect($registeredBatch->status->value)
        ->toBe('applied')
        ->and($registeredBatch->reverted_count)
        ->toBe(0)
        ->and($attempt->status->value)
        ->toBe('failed')
        ->and($attempt->failed_at)
        ->not->toBeNull()
        ->and($attempt->report_sha256)
        ->toBeNull();

    foreach ($registeredBatch->logs()->get() as $log) {
        expect($log->status->value)
            ->toBe('applied')
            ->and($log->reverted_at)
            ->toBeNull();
    }

    expect(
        $this->connection
            ->table('timestamp_registration_fixture')
            ->where('created_at', '2026-01-15 12:00:00')
            ->count()
    )->toBe(2);
});

test('een mislukte herstelresultaatregistratie draait alle herstelwijzigingen terug', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $mock = Mockery::mock(
        TimestampCorrectionReversionRegistrationService::class,
        [
            app(TimestampCorrectionReversionValidationService::class),
        ],
    )->makePartial();

    $mock->shouldReceive('registerReversionSuccess')
        ->once()
        ->andThrow(
            new RuntimeException('Gesimuleerde resultaatregistratiefout.')
        );

    $this->app->instance(
        TimestampCorrectionReversionRegistrationService::class,
        $mock,
    );

    expect(fn () => app(

        TimestampCorrectionReversionService::class,
    )->revert(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testhersteller',
        $backup['uuid'],
        $backup['hash'],
    ))->toThrow(
        RuntimeException::class,
        'Gesimuleerde resultaatregistratiefout.',
    );

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $attempt = $registeredBatch->reversionAttempts()->sole();

    $path = $this->reportStoragePath.'/reversions/'.$attempt->uuid;

    expect($registeredBatch->status->value)
        ->toBe('applied')
        ->and($registeredBatch->reverted_count)
        ->toBe(0)
        ->and($attempt->status->value)
        ->toBe('failed')
        ->and($attempt->report_sha256)
        ->toBeNull()
        ->and(is_dir($path))
        ->toBeFalse()
        ->and(is_dir($path.'.partial'))
        ->toBeTrue();

    expect(
        $this->connection
            ->table('timestamp_registration_fixture')
            ->where('created_at', '2026-01-15 12:00:00')
            ->count()
    )->toBe(2);
});

test('een mislukte rapportpublicatie verandert een succesvol herstel niet in een mislukking', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $mock = Mockery::mock(
        TimestampCorrectionReversionDocumentService::class,
        [
            app(TimestampCorrectionFileService::class),
        ],
    )->makePartial();

    $mock->shouldReceive('publishDocuments')
        ->once()
        ->andThrow(
            new RuntimeException('Gesimuleerde publicatiefout.')
        );

    $this->app->instance(
        TimestampCorrectionReversionDocumentService::class,
        $mock,
    );

    expect(fn () => app(
        TimestampCorrectionReversionService::class,
    )->revert(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testhersteller',
        $backup['uuid'],
        $backup['hash'],
    ))->toThrow(
        RuntimeException::class,
        'Voer het herstel niet opnieuw uit.',
    );

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $attempt = $registeredBatch->reversionAttempts()->sole();

    $path = $this->reportStoragePath.'/reversions/'.$attempt->uuid;

    expect($registeredBatch->status->value)
        ->toBe('reverted')
        ->and($registeredBatch->reverted_count)
        ->toBe(2)
        ->and($attempt->status->value)
        ->toBe('completed')
        ->and($attempt->failed_at)
        ->toBeNull()
        ->and($attempt->report_sha256)
        ->toBe($registeredBatch->reversion_sha256)
        ->and(is_dir($path))
        ->toBeFalse()
        ->and(is_dir($path.'.partial'))
        ->toBeTrue()
        ->and(hash_file('sha256', $path.'.partial/reversion.json'))
        ->toBe($attempt->report_sha256);

    expect(
        $this->connection
            ->table('timestamp_registration_fixture')
            ->where('created_at', '2026-01-15 11:00:00')
            ->count()
    )->toBe(2);
});

test('een succesvol herstelde correctiebatch kan niet opnieuw worden hersteld', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $service = app(
        TimestampCorrectionReversionService::class,
    );

    $service->revert(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testhersteller',
        $backup['uuid'],
        $backup['hash'],
    );

    expect(fn () => $service->revert(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testhersteller',
        $backup['uuid'],
        $backup['hash'],
    ))->toThrow(RuntimeException::class);

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    expect($registeredBatch->status->value)
        ->toBe('reverted')
        ->and($registeredBatch->reversionAttempts()->count())
        ->toBe(1)
        ->and($registeredBatch->reverted_count)
        ->toBe(2);
});

test('een ongeldige herstelbackup verhindert de start van de herstelprocedure', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    expect(fn () => app(
        TimestampCorrectionReversionService::class,
    )->revert(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testhersteller',
        $backup['uuid'],
        str_repeat('0', 64),
    ))->toThrow(RuntimeException::class);

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    expect($registeredBatch->status->value)
        ->toBe('applied')
        ->and($registeredBatch->reversionAttempts()->count())
        ->toBe(0)
        ->and($registeredBatch->reverted_count)
        ->toBe(0);
});

test('een achtergebleven actieve herstelpoging wordt niet automatisch hervat', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $this->transactionService->withExclusiveLock(
        'timestamp_test',
        function (
            TimestampCorrectionExecutionContext $context,
        ) use ($batch, $backup) {
            return $this->transactionService->executeTransaction(
                $context,
                function () use ($context, $batch, $backup) {
                    return app(
                        TimestampCorrectionReversionRegistrationService::class,
                    )->registerReversionStart(
                        $context,
                        'timestamp_test',
                        $batch['batch_uuid'],
                        'Testhersteller',
                        $backup['uuid'],
                        $backup['hash'],
                    );
                },
            );
        },
    );

    expect(fn () => app(
        TimestampCorrectionReversionService::class,
    )->revert(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testhersteller',
        $backup['uuid'],
        $backup['hash'],
    ))->toThrow(RuntimeException::class);

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $attempt = $registeredBatch->reversionAttempts()->sole();

    expect($registeredBatch->status->value)
        ->toBe('reverting')
        ->and($attempt->status->value)
        ->toBe('executing')
        ->and($registeredBatch->reverted_count)
        ->toBe(0);

    expect(
        $this->connection
            ->table('timestamp_registration_fixture')
            ->where('created_at', '2026-01-15 12:00:00')
            ->count()
    )->toBe(2);
});

test('een mislukte herstelfoutregistratie vereist herstelcontrole', function () {
    $batch = ($this->createAppliedBatch)();
    $backup = ($this->createBackup)($batch, 'reversion');

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $logsBefore = $registeredBatch->logs()
        ->orderBy('id')
        ->get()
        ->map(fn ($log) => $log->getRawOriginal())
        ->all();

    $failureObserved = false;

    $dispatcher = TimestampCorrectionLog::getEventDispatcher();

    $logEvent = 'eloquent.updated: '.TimestampCorrectionLog::class;

    $attemptEvent = 'eloquent.updated: '.TimestampCorrectionReversionAttempt::class;

    $originalLogListeners = $dispatcher->getRawListeners()[$logEvent] ?? [];

    $originalAttemptListeners = $dispatcher->getRawListeners()[$attemptEvent] ?? [];

    TimestampCorrectionLog::updated(
        function (TimestampCorrectionLog $log): void {
            if ($log->status->value === 'reverted') {
                throw new RuntimeException(
                    'Oorspronkelijke herstelfout.'
                );
            }
        },
    );

    TimestampCorrectionReversionAttempt::updated(
        function (TimestampCorrectionReversionAttempt $attempt) use (
            &$failureObserved,
        ): void {
            if ($attempt->status->value === 'failed') {
                $failureObserved = true;

                throw new RuntimeException(
                    'Gesimuleerde fout tijdens herstelfoutregistratie.'
                );
            }
        },
    );

    try {
        $caughtException = null;

        try {
            app(TimestampCorrectionReversionService::class)->revert(
                'timestamp_test',
                $batch['batch_uuid'],
                'Testhersteller',
                $backup['uuid'],
                $backup['hash'],
            );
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
            ->toBe('Oorspronkelijke herstelfout.');
    } finally {
        $dispatcher->forget($logEvent);
        $dispatcher->forget($attemptEvent);

        foreach ($originalLogListeners as $listener) {
            $dispatcher->listen($logEvent, $listener);
        }

        foreach ($originalAttemptListeners as $listener) {
            $dispatcher->listen($attemptEvent, $listener);
        }
    }

    $registeredBatch->refresh();

    $attempt = $registeredBatch->reversionAttempts()->sole();

    expect($failureObserved)
        ->toBeTrue()
        ->and($registeredBatch->status->value)
        ->toBe('reverting')
        ->and($registeredBatch->applied_count)
        ->toBe(2)
        ->and($registeredBatch->reverted_count)
        ->toBe(0)
        ->and($attempt->status->value)
        ->toBe('executing')
        ->and($attempt->failed_at)
        ->toBeNull()
        ->and($attempt->failure_reason)
        ->toBeNull()
        ->and($attempt->report_sha256)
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
            ->toBe('2026-01-15 12:00:00')
            ->and($record->updated_at)
            ->toBeNull();
    }
});

test('een onbevestigde herstelrollback veroorzaakt geen automatische foutregistratie', function () {
    $batch = ($this->createAppliedBatch)();
    $backup = ($this->createBackup)($batch, 'reversion');

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $logsBefore = $registeredBatch->logs()
        ->orderBy('id')
        ->get()
        ->map(fn ($log) => $log->getRawOriginal())
        ->all();

    $rollbackObserved = false;

    $originalRollbackListeners = Event::getRawListeners()[
        TransactionRolledBack::class
    ] ?? [];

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
                    'Gesimuleerde herstelrollbackfout.'
                );
            }
        },
    );

    $dispatcher = TimestampCorrectionLog::getEventDispatcher();

    $eventName = 'eloquent.updated: '.TimestampCorrectionLog::class;

    $originalListeners = $dispatcher->getRawListeners()[$eventName] ?? [];

    TimestampCorrectionLog::updated(
        function (TimestampCorrectionLog $log): void {
            if ($log->status->value === 'reverted') {
                throw new RuntimeException(
                    'Gesimuleerde herstelfout.'
                );
            }
        },
    );

    try {
        expect(fn () => app(
            TimestampCorrectionReversionService::class,
        )->revert(
            'timestamp_test',
            $batch['batch_uuid'],
            'Testhersteller',
            $backup['uuid'],
            $backup['hash'],
        ))->toThrow(
            RuntimeException::class,
            'Herstelcontrole is noodzakelijk.',
        );
    } finally {
        Event::forget(TransactionRolledBack::class);

        foreach ($originalRollbackListeners as $listener) {
            Event::listen(TransactionRolledBack::class, $listener);
        }

        $dispatcher->forget($eventName);

        foreach ($originalListeners as $listener) {
            $dispatcher->listen($eventName, $listener);
        }
    }

    $registeredBatch->refresh();

    $attempt = $registeredBatch->reversionAttempts()->sole();

    expect($rollbackObserved)
        ->toBeTrue()
        ->and($registeredBatch->status->value)
        ->toBe('reverting')
        ->and($registeredBatch->applied_count)
        ->toBe(2)
        ->and($registeredBatch->reverted_count)
        ->toBe(0)
        ->and($attempt->status->value)
        ->toBe('executing')
        ->and($attempt->failed_at)
        ->toBeNull()
        ->and($attempt->failure_reason)
        ->toBeNull()
        ->and($attempt->report_sha256)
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
            ->toBe('2026-01-15 12:00:00')
            ->and($record->updated_at)
            ->toBeNull();
    }
});

test('een onzeker herstelcommitresultaat veroorzaakt geen onterechte foutregistratie', function () {
    $batch = ($this->createAppliedBatch)();
    $backup = ($this->createBackup)($batch, 'reversion');

    $commitCount = 0;

    $originalCommitListeners = Event::getRawListeners()[
        TransactionCommitted::class
    ] ?? [];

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
                    'Gesimuleerde fout na herstelcommit.'
                );
            }
        },
    );

    try {
        expect(fn () => app(
            TimestampCorrectionReversionService::class,
        )->revert(
            'timestamp_test',
            $batch['batch_uuid'],
            'Testhersteller',
            $backup['uuid'],
            $backup['hash'],
        ))->toThrow(
            RuntimeException::class,
            'De uitkomst van de correctietransactie is onzeker.',
        );
    } finally {
        Event::forget(TransactionCommitted::class);

        foreach ($originalCommitListeners as $listener) {
            Event::listen(TransactionCommitted::class, $listener);
        }
    }

    $registeredBatch = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    $attempt = $registeredBatch->reversionAttempts()->sole();

    $path = $this->reportStoragePath.'/reversions/'.$attempt->uuid;

    expect($commitCount)
        ->toBe(2)
        ->and($registeredBatch->status->value)
        ->toBe('reverted')
        ->and($registeredBatch->applied_count)
        ->toBe(2)
        ->and($registeredBatch->reverted_count)
        ->toBe(2)
        ->and($registeredBatch->reverted_at)
        ->not->toBeNull()
        ->and($attempt->status->value)
        ->toBe('completed')
        ->and($attempt->completed_at)
        ->not->toBeNull()
        ->and($attempt->failed_at)
        ->toBeNull()
        ->and($attempt->failure_reason)
        ->toBeNull()
        ->and($attempt->report_sha256)
        ->toBe($registeredBatch->reversion_sha256)
        ->and($registeredBatch->logs()->where('status', 'reverted')->count())
        ->toBe(2)
        ->and(is_dir($path))
        ->toBeFalse()
        ->and(is_dir($path.'.partial'))
        ->toBeTrue()
        ->and(hash_file('sha256', $path.'.partial/reversion.json'))
        ->toBe($attempt->report_sha256);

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

    expect(fn () => app(
        TimestampCorrectionReversionService::class,
    )->revert(
        'timestamp_test',
        $batch['batch_uuid'],
        'Testhersteller',
        $backup['uuid'],
        $backup['hash'],
    ))->toThrow(RuntimeException::class);

    expect($registeredBatch->reversionAttempts()->count())
        ->toBe(1);
});
