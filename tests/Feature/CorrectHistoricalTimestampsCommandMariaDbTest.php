<?php

use App\Models\TimestampCorrectionBatch;
use App\Services\TimestampCorrectionExecutionService;
use App\Services\TimestampCorrectionRecoveryService;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/TimestampCorrectionTestSupport.php';

registerTimestampCorrectionTestSupport();

test('een dry run inventariseert timestamps zonder databasewijzigingen', function () {
    $before = $this->connection
        ->table('timestamp_registration_fixture')
        ->orderBy('id')
        ->get()
        ->toArray();

    $this->artisan('timestamps:correct', [
        '--connection' => 'timestamp_test',
        '--source-timezone' => 'Europe/Amsterdam',
        '--no-interaction' => true,
    ])
        ->expectsOutput('Inventarisatie succesvol afgerond.')
        ->assertExitCode(0);

    expect($this->connection
        ->table('timestamp_registration_fixture')
        ->orderBy('id')
        ->get()
        ->toArray())
        ->toEqual($before);

    ($this->assertNoRegistrations)();
});

test('het statuscommando toont een geregistreerde batch zonder wijzigingen', function () {
    $batch = ($this->createRegisteredBatch)();

    $before = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail()
        ->getAttributes();

    $this->artisan('timestamps:correct', [
        'action' => 'status',
        '--connection' => 'timestamp_test',
        '--batch' => $batch['batch_uuid'],
        '--no-interaction' => true,
    ])
        ->expectsOutput('Status historische timestampcorrecties')
        ->expectsOutput('De batch wacht op goedkeuring of annulering.')
        ->assertExitCode(0);

    $after = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail()
        ->getAttributes();

    expect($after)->toBe($before);

    ($this->assertPendingBatch)($batch);
});

test('het statuscommando weigert een onbekende batch', function () {
    $this->artisan('timestamps:correct', [
        'action' => 'status',
        '--connection' => 'timestamp_test',
        '--batch' => (string) Str::uuid(),
        '--no-interaction' => true,
    ])
        ->assertExitCode(1);

    ($this->assertNoRegistrations)();
});

test('een correctie vereist een tweede bevestiging met de juiste batch UUID', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $this->mock(
        TimestampCorrectionExecutionService::class,
        function ($mock) {
            $mock->shouldNotReceive('execute');
        },
    );

    $this->artisan('timestamps:correct', [
        'action' => 'execute',
        '--connection' => 'timestamp_test',
        '--batch' => $batch['batch_uuid'],
        '--operator' => 'Testoperator',
        '--backup' => $backup['uuid'],
        '--backup-sha256' => $backup['hash'],
    ])
        ->expectsQuestion(
            'Zijn alle andere schrijfprocessen gestopt en wil je deze correcties uitvoeren?',
            true,
        )
        ->expectsQuestion(
            'Voer ter bevestiging de volledige batch-UUID in',
            (string) Str::uuid(),
        )
        ->expectsOutput(
            'De ingevoerde batch-UUID komt niet overeen.'
        )
        ->assertExitCode(0);

    expect(TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail()
        ->status->value)
        ->toBe('approved');
});

test('een herstelcontrole vereist een tweede bevestiging met de juiste batch UUID', function () {
    $batch = ($this->createApprovedBatch)();

    $this->mock(
        TimestampCorrectionRecoveryService::class,
        function ($mock) {
            $mock->shouldNotReceive('recover');
        },
    );

    $this->artisan('timestamps:correct', [
        'action' => 'recover',
        '--connection' => 'timestamp_test',
        '--batch' => $batch['batch_uuid'],
        '--operator' => 'Testoperator',
        '--notes' => 'Test herstelcontrole',
    ])
        ->expectsQuestion(
            'Wil je deze herstelcontrole uitvoeren?',
            true,
        )
        ->expectsQuestion(
            'Voer ter bevestiging de volledige batch-UUID in',
            (string) Str::uuid(),
        )
        ->expectsOutput(
            'De ingevoerde batch-UUID komt niet overeen.'
        )
        ->assertExitCode(0);

    expect(TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail()
        ->status->value)
        ->toBe('approved');
});

test('een geweigerde herstelcontrole roept de herstelservice niet aan', function () {
    $batch = ($this->createApprovedBatch)();

    $this->mock(
        TimestampCorrectionRecoveryService::class,
        function ($mock) {
            $mock->shouldNotReceive('recover');
        },
    );

    $this->artisan('timestamps:correct', [
        'action' => 'recover',
        '--connection' => 'timestamp_test',
        '--batch' => $batch['batch_uuid'],
        '--operator' => 'Testoperator',
        '--notes' => 'Test herstelcontrole',
    ])
        ->expectsQuestion(
            'Wil je deze herstelcontrole uitvoeren?',
            false,
        )
        ->expectsOutput('De herstelcontrole is geannuleerd.')
        ->assertExitCode(0);
});

test('registratie zonder bewezen correctievoorstellen maakt geen batch aan', function () {
    $report = ($this->createReport)([
        ($this->createProposal)('1', 'timestamp_test', false),
    ]);

    $this->artisan('timestamps:correct', [
        'action' => 'register',
        '--connection' => 'timestamp_test',
        '--report' => $report['identifier'],
        '--report-sha256' => $report['hash'],
        '--operator' => 'Testoperator',
    ])
        ->expectsOutput('Er zijn geen bewezen noodzakelijke correctievoorstellen.')
        ->expectsOutput('Er is geen correctiebatch aangemaakt.')
        ->assertExitCode(0);

    ($this->assertNoRegistrations)();
});

test('registratie respecteert een geannuleerde selectie', function () {
    $report = ($this->createReport)([
        ($this->createProposal)('1'),
    ]);

    $this->artisan('timestamps:correct', [
        'action' => 'register',
        '--connection' => 'timestamp_test',
        '--report' => $report['identifier'],
        '--report-sha256' => $report['hash'],
        '--operator' => 'Testoperator',
    ])
        ->expectsQuestion(
            'Hoe wil je correctievoorstellen selecteren?',
            'Annuleren',
        )
        ->expectsOutput('Registratie geannuleerd.')
        ->assertExitCode(0);

    ($this->assertNoRegistrations)();
});

test('registratie respecteert een geweigerde bevestiging', function () {
    $report = ($this->createReport)([
        ($this->createProposal)('1'),
    ]);

    $this->artisan('timestamps:correct', [
        'action' => 'register',
        '--connection' => 'timestamp_test',
        '--report' => $report['identifier'],
        '--report-sha256' => $report['hash'],
        '--operator' => 'Testoperator',
    ])
        ->expectsQuestion(
            'Hoe wil je correctievoorstellen selecteren?',
            'Alles',
        )
        ->expectsQuestion(
            'Wil je deze correctievoorstellen registreren?',
            false,
        )
        ->expectsOutput('Registratie geannuleerd.')
        ->assertExitCode(0);

    ($this->assertNoRegistrations)();
});

test('het registratiecommando registreert alle geselecteerde voorstellen', function () {
    $report = ($this->createReport)([
        ($this->createProposal)('1'),
        ($this->createProposal)('2'),
    ]);

    $this->artisan('timestamps:correct', [
        'action' => 'register',
        '--connection' => 'timestamp_test',
        '--report' => $report['identifier'],
        '--report-sha256' => $report['hash'],
        '--operator' => 'Testoperator',
    ])
        ->expectsQuestion(
            'Hoe wil je correctievoorstellen selecteren?',
            'Alles',
        )
        ->expectsQuestion(
            'Wil je deze correctievoorstellen registreren?',
            true,
        )
        ->expectsOutput('Correctievoorstellen succesvol geregistreerd.')
        ->assertExitCode(0);

    $batch = TimestampCorrectionBatch::on('timestamp_test')
        ->sole();

    expect($batch->status->value)
        ->toBe('pending')
        ->and($batch->selected_count)
        ->toBe(2)
        ->and($batch->created_by)
        ->toBe('Testoperator')
        ->and($batch->logs()->count())
        ->toBe(2);
});

test('het registratiecommando ondersteunt gegroepeerde selecties', function (
    string $method,
    string $choice,
    int $expectedCount,
) {
    $report = ($this->createReport)([
        ($this->createProposal)('1'),
        ($this->createProposal)('2'),
    ]);

    $this->artisan('timestamps:correct', [
        'action' => 'register',
        '--connection' => 'timestamp_test',
        '--report' => $report['identifier'],
        '--report-sha256' => $report['hash'],
        '--operator' => 'Testoperator',
    ])
        ->expectsQuestion(
            'Hoe wil je correctievoorstellen selecteren?',
            $method,
        )
        ->expectsQuestion(
            'Selecteer een of meerdere opties (komma-gescheiden)',
            $choice,
        )
        ->expectsQuestion(
            'Wil je deze correctievoorstellen registreren?',
            true,
        )
        ->assertExitCode(0);

    $batch = TimestampCorrectionBatch::on('timestamp_test')
        ->sole();

    expect($batch->selected_count)
        ->toBe($expectedCount)
        ->and($batch->logs()->count())
        ->toBe($expectedCount)
        ->and($batch->status->value)
        ->toBe('pending');
})->with([
    'individueel' => [
        'Individueel',
        'timestamp_registration_fixture | ID 1 | created_at | 2026-01-15 11:00:00 -> 2026-01-15 12:00:00 (1 voorstellen)',
        1,
    ],
    'per record' => [
        'Per record',
        'timestamp_registration_fixture | ID 1 (1 voorstellen)',
        1,
    ],
    'per tabel' => [
        'Per tabel',
        'timestamp_registration_fixture (2 voorstellen)',
        2,
    ],
    'per categorie' => [
        'Per categorie',
        'test (2 voorstellen)',
        2,
    ],
]);

test('het goedkeuringscommando respecteert een geweigerde bevestiging', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->artisan('timestamps:correct', [
        'action' => 'approve',
        '--connection' => 'timestamp_test',
        '--batch' => $batch['batch_uuid'],
        '--operator' => 'Testgoedkeurder',
    ])
        ->expectsQuestion(
            'Hoe wil je correctievoorstellen selecteren?',
            'Alles',
        )
        ->expectsQuestion(
            'Wil je deze correctievoorstellen goedkeuren?',
            false,
        )
        ->expectsOutput('Goedkeuring geannuleerd.')
        ->assertExitCode(0);

    ($this->assertPendingBatch)($batch);
});

test('het goedkeuringscommando keurt alle geselecteerde voorstellen goed', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->artisan('timestamps:correct', [
        'action' => 'approve',
        '--connection' => 'timestamp_test',
        '--batch' => $batch['batch_uuid'],
        '--operator' => 'Testgoedkeurder',
        '--notes' => 'Functionele goedkeuringstest',
    ])
        ->expectsQuestion(
            'Hoe wil je correctievoorstellen selecteren?',
            'Alles',
        )
        ->expectsQuestion(
            'Wil je deze correctievoorstellen goedkeuren?',
            true,
        )
        ->expectsOutput('Correctiebatch succesvol goedgekeurd.')
        ->assertExitCode(0);

    $registered = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    expect($registered->status->value)
        ->toBe('approved')
        ->and($registered->approved_count)
        ->toBe(2)
        ->and($registered->skipped_count)
        ->toBe(0)
        ->and($registered->approved_by)
        ->toBe('Testgoedkeurder')
        ->and($registered->approval_sha256)
        ->not->toBeNull();
});

test('het annuleringscommando respecteert een geweigerde bevestiging', function () {
    $batch = ($this->createRegisteredBatch)();

    $this->artisan('timestamps:correct', [
        'action' => 'cancel',
        '--connection' => 'timestamp_test',
        '--batch' => $batch['batch_uuid'],
        '--operator' => 'Testoperator',
        '--notes' => 'Functionele annuleringstest',
    ])
        ->expectsQuestion(
            'Wil je deze correctiebatch definitief annuleren?',
            false,
        )
        ->expectsOutput('Annulering afgebroken.')
        ->assertExitCode(0);

    ($this->assertPendingBatch)($batch);
});

test('het annuleringscommando annuleert een geregistreerde of goedgekeurde batch', function (
    bool $approved,
) {
    $batch = $approved
        ? ($this->createApprovedBatch)()
        : ($this->createRegisteredBatch)();

    $this->artisan('timestamps:correct', [
        'action' => 'cancel',
        '--connection' => 'timestamp_test',
        '--batch' => $batch['batch_uuid'],
        '--operator' => 'Testoperator',
        '--notes' => 'Functionele annuleringstest',
    ])
        ->expectsQuestion(
            'Wil je deze correctiebatch definitief annuleren?',
            true,
        )
        ->expectsOutput('Correctiebatch succesvol geannuleerd.')
        ->assertExitCode(0);

    $registered = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    expect($registered->status->value)
        ->toBe('cancelled')
        ->and($registered->cancelled_by)
        ->toBe('Testoperator')
        ->and($registered->cancellation_reason)
        ->toBe('Functionele annuleringstest')
        ->and($registered->cancellation_sha256)
        ->not->toBeNull();
})->with([
    'geregistreerde batch' => [false],
    'goedgekeurde batch' => [true],
]);

test('het uitvoeringscommando voert een dubbel bevestigde correctie uit', function () {
    $batch = ($this->createApprovedBatch)();

    $backup = ($this->createBackup)($batch);

    $this->artisan('timestamps:correct', [
        'action' => 'execute',
        '--connection' => 'timestamp_test',
        '--batch' => $batch['batch_uuid'],
        '--operator' => 'Testuitvoerder',
        '--backup' => $backup['uuid'],
        '--backup-sha256' => $backup['hash'],
    ])
        ->expectsQuestion(
            'Zijn alle andere schrijfprocessen gestopt en wil je deze correcties uitvoeren?',
            true,
        )
        ->expectsQuestion(
            'Voer ter bevestiging de volledige batch-UUID in',
            $batch['batch_uuid'],
        )
        ->assertExitCode(0);

    $registered = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    expect($registered->status->value)
        ->toBe('applied')
        ->and($registered->applied_count)
        ->toBe(2)
        ->and($this->connection
            ->table('timestamp_registration_fixture')
            ->where('created_at', '2026-01-15 12:00:00')
            ->count())
        ->toBe(2);
});

test('het herstelcommando weigert een onjuiste tweede bevestiging', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $this->mock(
        TimestampCorrectionReversionService::class,
        function ($mock) {
            $mock->shouldNotReceive('revert');
        },
    );

    $this->artisan('timestamps:correct', [
        'action' => 'revert',
        '--connection' => 'timestamp_test',
        '--batch' => $batch['batch_uuid'],
        '--operator' => 'Testoperator',
        '--backup' => $backup['uuid'],
        '--backup-sha256' => $backup['hash'],
        '--notes' => 'Functionele hersteltest',
    ])
        ->expectsQuestion(
            'Zijn alle andere schrijfprocessen gestopt en wil je deze correcties herstellen?',
            true,
        )
        ->expectsQuestion(
            'Voer ter bevestiging de volledige batch-UUID in',
            (string) Str::uuid(),
        )
        ->expectsOutput('De ingevoerde batch-UUID komt niet overeen.')
        ->assertExitCode(0);

    expect(TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail()
        ->status->value)
        ->toBe('applied');
});

test('het herstelcommando herstelt een dubbel bevestigde correctiebatch', function () {
    $batch = ($this->createAppliedBatch)();

    $backup = ($this->createBackup)($batch, 'reversion');

    $this->artisan('timestamps:correct', [
        'action' => 'revert',
        '--connection' => 'timestamp_test',
        '--batch' => $batch['batch_uuid'],
        '--operator' => 'Testoperator',
        '--backup' => $backup['uuid'],
        '--backup-sha256' => $backup['hash'],
        '--notes' => 'Functionele hersteltest',
    ])
        ->expectsQuestion(
            'Zijn alle andere schrijfprocessen gestopt en wil je deze correcties herstellen?',
            true,
        )
        ->expectsQuestion(
            'Voer ter bevestiging de volledige batch-UUID in',
            $batch['batch_uuid'],
        )
        ->assertExitCode(0);

    $registered = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    expect($registered->status->value)
        ->toBe('reverted')
        ->and($registered->reverted_count)
        ->toBe(2)
        ->and($this->connection
            ->table('timestamp_registration_fixture')
            ->where('created_at', '2026-01-15 11:00:00')
            ->count())
        ->toBe(2);
});

test('het herstelcontrolecommando publiceert geldige tijdelijke goedkeuringsdocumenten', function () {
    $batch = ($this->createApprovedBatch)();

    $path = $this->reportStoragePath
        .'/approvals/'.$batch['batch_uuid'];

    expect(rename($path, $path.'.partial'))
        ->toBeTrue();

    $this->artisan('timestamps:correct', [
        'action' => 'recover',
        '--connection' => 'timestamp_test',
        '--batch' => $batch['batch_uuid'],
        '--operator' => 'Testherstelcontroleur',
        '--notes' => 'Functionele herstelcontrole',
    ])
        ->expectsQuestion(
            'Wil je deze herstelcontrole uitvoeren?',
            true,
        )
        ->expectsQuestion(
            'Voer ter bevestiging de volledige batch-UUID in',
            $batch['batch_uuid'],
        )
        ->assertExitCode(0);

    $registered = TimestampCorrectionBatch::on('timestamp_test')
        ->where('uuid', $batch['batch_uuid'])
        ->firstOrFail();

    expect($registered->status->value)
        ->toBe('approved')
        ->and(is_dir($path))
        ->toBeTrue()
        ->and(is_dir($path.'.partial'))
        ->toBeFalse()
        ->and($registered->applied_count)
        ->toBe(0);
});
