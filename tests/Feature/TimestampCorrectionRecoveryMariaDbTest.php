<?php

use App\Data\TimestampCorrection\TimestampCorrectionExecutionContext;
use App\Models\TimestampCorrectionBatch;
use App\Services\TimestampCorrectionCancellationService;
use App\Services\TimestampCorrectionExecutionRegistrationService;
use App\Services\TimestampCorrectionRecoveryService;
use App\Services\TimestampCorrectionReversionRegistrationService;
use App\Services\TimestampCorrectionReversionService;
use App\Services\TimestampCorrectionTransactionService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/TimestampCorrectionTestSupport.php';

registerTimestampCorrectionTestSupport();

beforeEach(function () {
    $this->recoveryService = app(
        TimestampCorrectionRecoveryService::class,
    );

    $this->recoverBatch = function (array $batch): array {
        return $this->recoveryService->recover(
            'timestamp_test',
            $batch['batch_uuid'],
            'Testherstelcontroleur',
            'Functionele herstelcontrole',
        );
    };

    $this->getRecoveryBatch = function (
        array $batch,
    ): TimestampCorrectionBatch {
        return TimestampCorrectionBatch::on('timestamp_test')
            ->where('uuid', $batch['batch_uuid'])
            ->firstOrFail();
    };

    $this->getRecoveryValues = function (): array {
        return $this->connection
            ->table('timestamp_registration_fixture')
            ->orderBy('id')
            ->get()
            ->toArray();
    };

    $this->createExecutingBatch = function (
        bool $partial = false,
    ): array {
        $batch = ($this->createApprovedBatch)($partial);

        $backup = ($this->createBackup)($batch);

        app(TimestampCorrectionTransactionService::class)
            ->withExclusiveLock(
                'timestamp_test',
                function (
                    TimestampCorrectionExecutionContext $context,
                ) use ($batch, $backup): void {
                    app(TimestampCorrectionTransactionService::class)
                        ->executeTransaction(
                            $context,
                            fn () => app(
                                TimestampCorrectionExecutionRegistrationService::class,
                            )->registerExecutionStart(
                                $context,
                                'timestamp_test',
                                $batch['batch_uuid'],
                                'Testuitvoerder',
                                $backup['uuid'],
                                $backup['hash'],
                            ),
                        );
                },
            );

        return $batch;
    };

    $this->createRevertingBatch = function (
        bool $partial = false,
    ): array {
        $batch = ($this->createAppliedBatch)($partial);

        $backup = ($this->createBackup)($batch, 'reversion');

        app(TimestampCorrectionTransactionService::class)
            ->withExclusiveLock(
                'timestamp_test',
                function (
                    TimestampCorrectionExecutionContext $context,
                ) use ($batch, $backup): void {
                    app(TimestampCorrectionTransactionService::class)
                        ->executeTransaction(
                            $context,
                            fn () => app(
                                TimestampCorrectionReversionRegistrationService::class,
                            )->registerReversionStart(
                                $context,
                                'timestamp_test',
                                $batch['batch_uuid'],
                                'Testuitvoerder',
                                $backup['uuid'],
                                $backup['hash'],
                            ),
                        );
                },
            );

        return $batch;
    };

    $this->createRecoveryDocumentBatch = function (
        string $type,
    ): array {
        if ($type === 'approval') {
            $batch = ($this->createApprovedBatch)();

            $batch['document_path'] = $this->reportStoragePath
                .'/approvals/'.$batch['batch_uuid'];

            return $batch;
        }

        if ($type === 'cancellation') {
            $batch = ($this->createApprovedBatch)();

            app(TimestampCorrectionCancellationService::class)
                ->cancel(
                    'timestamp_test',
                    $batch['batch_uuid'],
                    'Testoperator',
                    'Functionele annuleringstest',
                );

            $batch['document_path'] = $this->reportStoragePath
                .'/cancellations/'.$batch['batch_uuid'];

            return $batch;
        }

        if ($type === 'reversion') {
            $batch = ($this->createAppliedBatch)();

            $backup = ($this->createBackup)(
                $batch,
                'reversion',
            );

            $result = app(
                TimestampCorrectionReversionService::class,
            )->revert(
                'timestamp_test',
                $batch['batch_uuid'],
                'Testoperator',
                $backup['uuid'],
                $backup['hash'],
                'Functionele hersteltest',
            );

            $batch['document_path'] = $this->reportStoragePath
                .'/reversions/'.$result['attempt_uuid'];

            return $batch;
        }

        throw new RuntimeException(
            'Onbekend testdocumenttype.'
        );
    };
});

test('een achtergebleven uitvoeringsregistratie wordt veilig afgesloten', function (
    bool $partial,
    int $expectedCount,
) {
    $batch = ($this->createExecutingBatch)($partial);

    $before = ($this->getRecoveryValues)();

    $result = ($this->recoverBatch)($batch);

    $registered = ($this->getRecoveryBatch)($batch);

    expect($result['recovery_action'])
        ->toBe('execution_failure_registered')
        ->and($result['verified_timestamp_count'])
        ->toBe($expectedCount)
        ->and($registered->status->value)
        ->toBe('failed')
        ->and($registered->applied_count)
        ->toBe(0)
        ->and($registered->failed_at)
        ->not->toBeNull()
        ->and($registered->failure_reason)
        ->toContain('Testherstelcontroleur')
        ->and($registered->failure_reason)
        ->toContain('Functionele herstelcontrole')
        ->and($registered->logs()
            ->where('status', 'failed')
            ->count())
        ->toBe($expectedCount)
        ->and(($this->getRecoveryValues)())
        ->toEqual($before);
})->with([
    'volledige batch' => [false, 2],
    'gedeeltelijke batch' => [true, 1],
]);

test('een gewijzigde oorspronkelijke timestamp verhindert herstelcontrole', function () {
    $batch = ($this->createExecutingBatch)();

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 1)
        ->update([
            'created_at' => '2026-01-15 13:00:00',
        ]);

    $before = ($this->getRecoveryValues)();

    expect(fn () => ($this->recoverBatch)($batch))
        ->toThrow(RuntimeException::class);

    expect(($this->getRecoveryBatch)($batch)->status->value)
        ->toBe('executing')
        ->and(($this->getRecoveryValues)())
        ->toEqual($before);
});

test('een achtergebleven herstelpoging wordt veilig afgesloten', function (
    bool $partial,
    int $expectedCount,
) {
    $batch = ($this->createRevertingBatch)($partial);

    $before = ($this->getRecoveryValues)();

    $result = ($this->recoverBatch)($batch);

    $registered = ($this->getRecoveryBatch)($batch);

    $attempt = $registered->reversionAttempts()->sole();

    expect($result['recovery_action'])
        ->toBe('reversion_failure_registered')
        ->and($result['verified_timestamp_count'])
        ->toBe($expectedCount)
        ->and($registered->status->value)
        ->toBe('applied')
        ->and($registered->applied_count)
        ->toBe($expectedCount)
        ->and($registered->reverted_count)
        ->toBe(0)
        ->and($attempt->status->value)
        ->toBe('failed')
        ->and($attempt->failure_reason)
        ->toContain('Testherstelcontroleur')
        ->and($registered->logs()
            ->where('status', 'applied')
            ->count())
        ->toBe($expectedCount)
        ->and(($this->getRecoveryValues)())
        ->toEqual($before);
})->with([
    'volledige batch' => [false, 2],
    'gedeeltelijke batch' => [true, 1],
]);

test('een gewijzigde gecorrigeerde timestamp verhindert herstelcontrole', function () {
    $batch = ($this->createRevertingBatch)();

    $this->connection
        ->table('timestamp_registration_fixture')
        ->where('id', 1)
        ->update([
            'created_at' => '2026-01-15 13:00:00',
        ]);

    $before = ($this->getRecoveryValues)();

    expect(fn () => ($this->recoverBatch)($batch))
        ->toThrow(RuntimeException::class);

    $registered = ($this->getRecoveryBatch)($batch);

    expect($registered->status->value)
        ->toBe('reverting')
        ->and($registered->reversionAttempts()->sole()->status->value)
        ->toBe('executing')
        ->and(($this->getRecoveryValues)())
        ->toEqual($before);
});

test('geldige gepubliceerde documenten worden niet opnieuw aangemaakt', function (
    string $type,
) {
    $batch = ($this->createRecoveryDocumentBatch)($type);

    $registered = ($this->getRecoveryBatch)($batch);

    $before = $registered->getAttributes();

    $values = ($this->getRecoveryValues)();

    $result = ($this->recoverBatch)($batch);

    expect($result['recovery_action'])
        ->toBe($type.'_documents_already_valid')
        ->and(is_dir($batch['document_path']))
        ->toBeTrue()
        ->and(is_dir($batch['document_path'].'.partial'))
        ->toBeFalse()
        ->and(($this->getRecoveryBatch)($batch)->getAttributes())
        ->toBe($before)
        ->and(($this->getRecoveryValues)())
        ->toEqual($values);
})->with([
    'approval',
    'cancellation',
    'reversion',
]);

test('geldige tijdelijke documenten worden veilig gepubliceerd', function (
    string $type,
) {
    $batch = ($this->createRecoveryDocumentBatch)($type);

    $path = $batch['document_path'];

    expect(rename($path, $path.'.partial'))
        ->toBeTrue();

    $before = ($this->getRecoveryBatch)($batch)
        ->getAttributes();

    $values = ($this->getRecoveryValues)();

    $result = ($this->recoverBatch)($batch);

    expect($result['recovery_action'])
        ->toBe($type.'_documents_published')
        ->and($result['document_path'])
        ->toBe($path)
        ->and(is_dir($path))
        ->toBeTrue()
        ->and(is_dir($path.'.partial'))
        ->toBeFalse()
        ->and(($this->getRecoveryBatch)($batch)->getAttributes())
        ->toBe($before)
        ->and(($this->getRecoveryValues)())
        ->toEqual($values);

    $secondResult = ($this->recoverBatch)($batch);

    expect($secondResult['recovery_action'])
        ->toBe($type.'_documents_already_valid');
})->with([
    'approval',
    'cancellation',
    'reversion',
]);

test('beschadigde tijdelijke documenten worden niet gepubliceerd', function (
    string $type,
) {
    $batch = ($this->createRecoveryDocumentBatch)($type);

    $path = $batch['document_path'];

    expect(rename($path, $path.'.partial'))
        ->toBeTrue();

    file_put_contents(
        $path.'.partial/'.$type.'.json',
        'Beschadigd document',
        FILE_APPEND,
    );

    $before = ($this->getRecoveryBatch)($batch)
        ->getAttributes();

    expect(fn () => ($this->recoverBatch)($batch))
        ->toThrow(RuntimeException::class);

    expect(is_dir($path))
        ->toBeFalse()
        ->and(is_dir($path.'.partial'))
        ->toBeTrue()
        ->and(($this->getRecoveryBatch)($batch)->getAttributes())
        ->toBe($before);
})->with([
    'approval',
    'cancellation',
    'reversion',
]);

test('ontbrekende documenten worden niet automatisch gereconstrueerd', function (
    string $type,
) {
    $batch = ($this->createRecoveryDocumentBatch)($type);

    File::deleteDirectory($batch['document_path']);

    expect(fn () => ($this->recoverBatch)($batch))
        ->toThrow(
            RuntimeException::class,
            'De tijdelijke en definitieve documenten ontbreken.',
        );

    expect(is_dir($batch['document_path']))
        ->toBeFalse()
        ->and(is_dir($batch['document_path'].'.partial'))
        ->toBeFalse();
})->with([
    'approval',
    'cancellation',
    'reversion',
]);

test('dubbele documentmappen verhinderen automatische publicatie', function (
    string $type,
) {
    $batch = ($this->createRecoveryDocumentBatch)($type);

    $path = $batch['document_path'];

    mkdir($path.'.partial', 0700);

    expect(fn () => ($this->recoverBatch)($batch))
        ->toThrow(
            RuntimeException::class,
            'Zowel de tijdelijke als de definitieve documentmap bestaat.',
        );

    expect(is_dir($path))
        ->toBeTrue()
        ->and(is_dir($path.'.partial'))
        ->toBeTrue();
})->with([
    'approval',
    'cancellation',
    'reversion',
]);

test('een symbolische documentmap verhindert herstelcontrole', function () {
    $batch = ($this->createRecoveryDocumentBatch)('approval');

    $path = $batch['document_path'];

    expect(rename($path, $path.'.partial'))
        ->toBeTrue();

    expect(symlink($path.'.partial', $path))
        ->toBeTrue();

    try {
        expect(fn () => ($this->recoverBatch)($batch))
            ->toThrow(RuntimeException::class);

        expect(is_link($path))
            ->toBeTrue();
    } finally {
        unlink($path);
    }
});

test('niet herstelbare batchstatussen worden geweigerd', function (
    string $status,
) {
    $batch = ($this->createRegisteredBatch)();

    $this->connection
        ->table('timestamp_correction_batches')
        ->where('uuid', $batch['batch_uuid'])
        ->update(['status' => $status]);

    expect(fn () => ($this->recoverBatch)($batch))
        ->toThrow(
            RuntimeException::class,
            'Voor deze batchstatus is geen herstelprocedure beschikbaar.',
        );

    expect(($this->getRecoveryBatch)($batch)->status->value)
        ->toBe($status);
})->with([
    'pending',
    'applied',
    'failed',
]);

test('herstelcontrole weigert ongeldige invoergegevens', function (
    string $uuid,
    string $operator,
    string $notes,
) {
    expect(fn () => $this->recoveryService->recover(
        'timestamp_test',
        $uuid,
        $operator,
        $notes,
    ))->toThrow(
        RuntimeException::class,
        'De gegevens voor de herstelcontrole zijn ongeldig.',
    );

    ($this->assertNoRegistrations)();
})->with([
    'ongeldige UUID' => [
        'ongeldig',
        'Testoperator',
        'Toelichting',
    ],
    'lege operator' => [
        (string) Str::uuid(),
        '',
        'Toelichting',
    ],
    'te lange operator' => [
        (string) Str::uuid(),
        str_repeat('a', 256),
        'Toelichting',
    ],
    'lege toelichting' => [
        (string) Str::uuid(),
        'Testoperator',
        '',
    ],
    'te lange toelichting' => [
        (string) Str::uuid(),
        'Testoperator',
        str_repeat('a', 9501),
    ],
]);
