<?php

use App\Services\TimestampCorrectionReportService;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->batchUuid = (string) Str::uuid();
    $this->reportUuid = (string) Str::uuid();
    $this->backupUuid = (string) Str::uuid();
    $this->validHash = str_repeat('a', 64);
});

test('een onbekende timestampcorrectieactie wordt geweigerd', function () {
    $this->artisan('timestamps:correct', [
        'action' => 'unknown',
    ])
        ->expectsOutputToContain('Onbekende actie: unknown')
        ->assertExitCode(2);
});

test('een verplichte optie mag niet ontbreken', function (
    string $action,
    string $missingOption,
) {
    $options = match ($action) {
        'register' => [
            '--report' => $this->reportUuid,
            '--report-sha256' => $this->validHash,
            '--operator' => 'Testoperator',
        ],
        'approve' => [
            '--batch' => $this->batchUuid,
            '--operator' => 'Testoperator',
        ],
        'cancel', 'recover' => [
            '--batch' => $this->batchUuid,
            '--operator' => 'Testoperator',
            '--notes' => 'Testtoelichting',
        ],
        'execute', 'revert' => [
            '--batch' => $this->batchUuid,
            '--operator' => 'Testoperator',
            '--backup' => $this->backupUuid,
            '--backup-sha256' => $this->validHash,
            ...($action === 'revert'
                ? ['--notes' => 'Testtoelichting']
                : []),
        ],
        'status' => [
            '--batch' => $this->batchUuid,
        ],
    };

    unset($options['--'.$missingOption]);

    $this->artisan('timestamps:correct', [
        'action' => $action,
        ...$options,
    ])
        ->expectsOutput(
            "Optie --{$missingOption} is verplicht bij actie {$action}."
        )
        ->assertExitCode(2);
})->with([
    ['register', 'report'],
    ['register', 'report-sha256'],
    ['register', 'operator'],
    ['approve', 'batch'],
    ['approve', 'operator'],
    ['cancel', 'batch'],
    ['cancel', 'operator'],
    ['cancel', 'notes'],
    ['execute', 'batch'],
    ['execute', 'operator'],
    ['execute', 'backup'],
    ['execute', 'backup-sha256'],
    ['revert', 'batch'],
    ['revert', 'operator'],
    ['revert', 'backup'],
    ['revert', 'backup-sha256'],
    ['revert', 'notes'],
    ['recover', 'batch'],
    ['recover', 'operator'],
    ['recover', 'notes'],
    ['status', 'batch'],
]);

test('een niet toegestane optie wordt geweigerd', function (
    string $action,
    string $option,
) {
    $this->artisan('timestamps:correct', [
        'action' => $action,
        '--'.$option => 'testwaarde',
    ])
        ->expectsOutput(
            "Optie --{$option} is niet toegestaan bij actie {$action}."
        )
        ->assertExitCode(2);
})->with([
    ['dry-run', 'batch'],
    ['dry-run', 'operator'],
    ['dry-run', 'backup'],
    ['register', 'batch'],
    ['approve', 'report'],
    ['cancel', 'backup'],
    ['execute', 'source-timezone'],
    ['revert', 'report'],
    ['recover', 'backup'],
    ['status', 'operator'],
    ['status', 'notes'],
]);

test('een lege optiewaarde wordt geweigerd', function (
    string $value,
) {
    $this->artisan('timestamps:correct', [
        'action' => 'dry-run',
        '--source-timezone' => $value,
    ])
        ->expectsOutput(
            'Optie --source-timezone mag niet leeg zijn.'
        )
        ->assertExitCode(2);
})->with([
    '',
    ' ',
    '   ',
    "\t",
]);

test('een ongeldige rapport UUID wordt geweigerd', function () {
    $this->artisan('timestamps:correct', [
        'action' => 'register',
        '--report' => 'ongeldig',
        '--report-sha256' => $this->validHash,
        '--operator' => 'Testoperator',
    ])
        ->expectsOutput(
            'Optie --report bevat geen geldige UUID.'
        )
        ->assertExitCode(2);
});

test('een ongeldige batch UUID wordt geweigerd', function () {
    $this->artisan('timestamps:correct', [
        'action' => 'status',
        '--batch' => 'ongeldig',
    ])
        ->expectsOutput(
            'Optie --batch bevat geen geldige UUID.'
        )
        ->assertExitCode(2);
});

test('een ongeldige backup UUID wordt geweigerd', function () {
    $this->artisan('timestamps:correct', [
        'action' => 'execute',
        '--batch' => $this->batchUuid,
        '--operator' => 'Testoperator',
        '--backup' => 'ongeldig',
        '--backup-sha256' => $this->validHash,
    ])
        ->expectsOutput(
            'Optie --backup bevat geen geldige UUID.'
        )
        ->assertExitCode(2);
});

test('een ongeldige rapporthash wordt geweigerd', function (
    string $hash,
) {
    $this->artisan('timestamps:correct', [
        'action' => 'register',
        '--report' => $this->reportUuid,
        '--report-sha256' => $hash,
        '--operator' => 'Testoperator',
    ])
        ->expectsOutput(
            'Optie --report-sha256 bevat geen geldige SHA256-hash.'
        )
        ->assertExitCode(2);
})->with([
    str_repeat('a', 63),
    str_repeat('a', 65),
    str_repeat('A', 64),
    str_repeat('g', 64),
    'ongeldig',
]);

test('een ongeldige backuphash wordt geweigerd', function (
    string $hash,
) {
    $this->artisan('timestamps:correct', [
        'action' => 'execute',
        '--batch' => $this->batchUuid,
        '--operator' => 'Testoperator',
        '--backup' => $this->backupUuid,
        '--backup-sha256' => $hash,
    ])
        ->expectsOutput(
            'Optie --backup-sha256 bevat geen geldige SHA256-hash.'
        )
        ->assertExitCode(2);
})->with([
    str_repeat('a', 63),
    str_repeat('a', 65),
    str_repeat('A', 64),
    str_repeat('g', 64),
    'ongeldig',
]);

test('een te lange operatornaam wordt geweigerd', function () {
    $this->artisan('timestamps:correct', [
        'action' => 'approve',
        '--batch' => $this->batchUuid,
        '--operator' => str_repeat('a', 256),
    ])
        ->expectsOutput(
            'De operator mag maximaal 255 tekens bevatten.'
        )
        ->assertExitCode(2);
});

test('een te lange toelichting wordt geweigerd', function () {
    $this->artisan('timestamps:correct', [
        'action' => 'cancel',
        '--batch' => $this->batchUuid,
        '--operator' => 'Testoperator',
        '--notes' => str_repeat('a', 10001),
    ])
        ->expectsOutput(
            'De opmerkingen mogen maximaal 10000 tekens bevatten.'
        )
        ->assertExitCode(2);
});

test('een onbekende databaseverbinding wordt geweigerd', function () {
    $this->artisan('timestamps:correct', [
        'action' => 'dry-run',
        '--connection' => 'onbekende_testverbinding',
    ])
        ->expectsOutput(
            'De opgegeven databaseverbinding bestaat niet.'
        )
        ->assertExitCode(2);
});

test('een ongeldige historische tijdzone wordt geweigerd', function (
    string $timezone,
) {
    $this->artisan('timestamps:correct', [
        'action' => 'dry-run',
        '--source-timezone' => $timezone,
    ])
        ->expectsOutput(
            'De opgegeven historische brontijdzone is ongeldig.'
        )
        ->assertExitCode(2);
})->with([
    'Europe/Onbekend',
    'europe/amsterdam',
    '+01:00',
    'CET',
]);

test('een schrijvende actie vereist interactieve bevestiging', function (
    string $action,
) {
    $options = match ($action) {
        'register' => [
            '--report' => $this->reportUuid,
            '--report-sha256' => $this->validHash,
            '--operator' => 'Testoperator',
        ],
        'approve' => [
            '--batch' => $this->batchUuid,
            '--operator' => 'Testoperator',
        ],
        'cancel', 'recover' => [
            '--batch' => $this->batchUuid,
            '--operator' => 'Testoperator',
            '--notes' => 'Testtoelichting',
        ],
        'execute', 'revert' => [
            '--batch' => $this->batchUuid,
            '--operator' => 'Testoperator',
            '--backup' => $this->backupUuid,
            '--backup-sha256' => $this->validHash,
            ...($action === 'revert'
                ? ['--notes' => 'Testtoelichting']
                : []),
        ],
    };

    $this->artisan('timestamps:correct', [
        'action' => $action,
        '--no-interaction' => true,
        ...$options,
    ])
        ->expectsOutput(
            'Deze actie vereist een interactieve bevestiging.'
        )
        ->assertExitCode(2);
})->with([
    'register',
    'approve',
    'cancel',
    'execute',
    'revert',
    'recover',
]);

test('een ongeldige dry run roept de rapportservice niet aan', function () {
    $this->mock(
        TimestampCorrectionReportService::class,
        function ($mock) {
            $mock->shouldNotReceive('generateReport');
        },
    );

    $this->artisan('timestamps:correct', [
        'action' => 'dry-run',
        '--source-timezone' => 'ongeldig',
    ])
        ->expectsOutput(
            'De opgegeven historische brontijdzone is ongeldig.'
        )
        ->assertExitCode(2);
});

test('een expliciet opgegeven optie zonder waarde wordt geweigerd', function (
    string $option,
) {
    $this->artisan('timestamps:correct', [
        'action' => 'dry-run',
        $option => null,
    ])
        ->expectsOutput(
            "Optie {$option} vereist een waarde."
        )
        ->assertExitCode(2);
})->with([
    '--connection',
    '--source-timezone',
    '--batch',
]);

test('herstelcontrole weigert opmerkingen langer dan 9500 tekens', function () {
    $this->artisan('timestamps:correct', [
        'action' => 'recover',
        '--batch' => (string) Str::uuid(),
        '--operator' => 'Testoperator',
        '--notes' => str_repeat('a', 9501),
    ])
        ->expectsOutput(
            'De opmerkingen mogen maximaal 9500 tekens bevatten.'
        )
        ->assertExitCode(2);
});
