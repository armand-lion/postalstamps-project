<?php

use App\Services\TimestampCorrectionFileService;
use App\Services\TimestampCorrectionRestoreVerificationService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->fileService = app(TimestampCorrectionFileService::class);

    $this->restoreService = app(
        TimestampCorrectionRestoreVerificationService::class
    );

    $this->storagePath = storage_path(
        'app/private/timestamp-restore-test-'.Str::uuid()
    );

    config([
        'timestamp-correction.storage_path' => $this->storagePath,
    ]);

    $this->backupUuid = (string) Str::uuid();

    $this->backupPath = $this->storagePath
        .'/backups/'.$this->backupUuid;

    foreach ([
        $this->storagePath,
        $this->storagePath.'/backups',
        $this->backupPath,
    ] as $directory) {
        mkdir($directory, 0700);
    }

    $this->writeBackupFile = function (
        string $filename,
        string $content,
    ): void {
        $path = $this->backupPath.'/'.$filename;

        file_put_contents($path, $content);

        chmod($path, 0600);

        clearstatcache(true, $path);
    };

    ($this->writeBackupFile)(
        'database.sql',
        "-- Testdatabase\nSELECT 1;\n",
    );

    ($this->writeBackupFile)(
        'selected-timestamps.jsonl',
        "{\"id\":\"1\"}\n{\"id\":\"2\"}\n",
    );

    $this->manifest = [
        'schema_version' => 1,
        'backup_uuid' => $this->backupUuid,
        'batch_uuid' => (string) Str::uuid(),
        'created_at' => '2026-01-15 12:00:00',
        'created_by' => 'Testoperator',
        'purpose' => 'execution',
        'connection_name' => 'timestamp_test',
        'database_name' => 'postzegels_timestamp_test',
        'database_version' => '10.11.14-MariaDB',
        'application_timezone' => 'UTC',
        'database_session_timezone' => '+00:00',
        'git_commit' => str_repeat('a', 40),
        'files' => [
            'database.sql' => $this->fileService
                ->calculateFileMetadata(
                    $this->backupPath.'/database.sql',
                ),
            'selected-timestamps.jsonl' => $this->fileService
                ->calculateFileMetadata(
                    $this->backupPath.'/selected-timestamps.jsonl',
                ),
        ],
        'restore_verification' => [
            'status' => 'verified',
            'verified_at' => '2026-01-15 12:15:00',
            'verified_by' => 'Testcontroleur',
            'restore_database_name' => 'postzegels_timestamp_restore_test',
            'schema_matches' => true,
            'record_counts_match' => true,
            'foreign_keys_valid' => true,
            'timestamps_match' => true,
            'verified_timestamp_count' => 2,
            'verification_report_sha256' => null,
        ],
    ];

    $this->report = [
        'schema_version' => 1,
        'document_type' => 'timestamp_correction_restore_verification',
        'backup_uuid' => $this->manifest['backup_uuid'],
        'batch_uuid' => $this->manifest['batch_uuid'],
        'purpose' => $this->manifest['purpose'],
        'connection_name' => $this->manifest['connection_name'],
        'database_name' => $this->manifest['database_name'],
        'database_version' => $this->manifest['database_version'],
        'database_session_timezone' => '+00:00',
        'backup_created_at' => $this->manifest['created_at'],
        'files' => $this->manifest['files'],
        'status' => 'verified',
        'verified_at' => '2026-01-15 12:15:00',
        'verified_by' => 'Testcontroleur',
        'restore_database_name' => 'postzegels_timestamp_restore_test',
        'schema_matches' => true,
        'record_counts_match' => true,
        'foreign_keys_valid' => true,
        'timestamps_match' => true,
        'verified_timestamp_count' => 2,
    ];

    $this->writeReport = function (): void {
        ($this->writeBackupFile)(
            'restore-verification.json',
            json_encode(
                $this->report,
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT,
            ),
        );

        $this->manifest['restore_verification']['verification_report_sha256']
            = hash_file(
                'sha256',
                $this->backupPath.'/restore-verification.json',
            );
    };

    ($this->writeReport)();

    $this->validateRestore = function (
        int $expectedCount = 2,
    ): array {
        return $this->restoreService->validateRestoreVerification(
            [
                'backup_path' => $this->backupPath,
                'manifest' => $this->manifest,
            ],
            $expectedCount,
        );
    };
});

afterEach(function () {
    if (
        isset($this->storagePath)
        && str_starts_with(
            $this->storagePath,
            storage_path('app/private/timestamp-restore-test-'),
        )
    ) {
        File::deleteDirectory($this->storagePath);
    }
});

test('een geldige herstelverificatie wordt geaccepteerd', function () {
    expect(($this->validateRestore)())
        ->toBe($this->report);
});

test('een geldige verificatie voor herstel van correcties wordt geaccepteerd', function () {
    $this->manifest['purpose'] = 'reversion';

    $this->report['purpose'] = 'reversion';

    ($this->writeReport)();

    expect(($this->validateRestore)()['purpose'])
        ->toBe('reversion');
});

test('een verificatie op hetzelfde tijdstip als de back-up is toegestaan', function () {
    $this->manifest['restore_verification']['verified_at']
        = $this->manifest['created_at'];

    $this->report['verified_at'] = $this->manifest['created_at'];

    ($this->writeReport)();

    expect(($this->validateRestore)()['verified_at'])
        ->toBe($this->manifest['created_at']);
});

test('ontbrekende gevalideerde back-upgegevens worden geweigerd', function ($backup) {
    expect(fn () => $this->restoreService
        ->validateRestoreVerification($backup, 2))
        ->toThrow(RuntimeException::class);
})->with([
    'lege gegevens' => [[]],
    'ongeldig manifest' => [[
        'manifest' => 'invalid',
        'backup_path' => '/tmp/test',
    ]],
    'ontbrekend pad' => [[
        'manifest' => [],
    ]],
    'ongeldig pad' => [[
        'manifest' => [],
        'backup_path' => 123,
    ]],
]);

test('ontbrekende herstelgegevens worden geweigerd', function ($field) {
    unset($this->manifest[$field]);

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
})->with([
    'restore_verification',
    'files',
]);

test('een ontbrekend herstelmetadataveld wordt geweigerd', function ($field) {
    unset($this->manifest['restore_verification'][$field]);

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
})->with([
    'status',
    'verified_at',
    'verified_by',
    'restore_database_name',
    'schema_matches',
    'record_counts_match',
    'foreign_keys_valid',
    'timestamps_match',
    'verified_timestamp_count',
    'verification_report_sha256',
]);

test('een onverwacht herstelmetadataveld wordt geweigerd', function () {
    $this->manifest['restore_verification']['unexpected'] = true;

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
});

test('ongeldige herstelmetadata wordt geweigerd', function ($field, $value) {
    $this->manifest['restore_verification'][$field] = $value;

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
})->with([
    'niet geverifieerd' => ['status', 'pending'],
    'mislukte verificatie' => ['status', 'failed'],
    'lege controleur' => ['verified_by', ''],
    'controleur met spaties' => ['verified_by', ' Testcontroleur '],
    'te lange controleur' => ['verified_by', str_repeat('a', 256)],
    'ongeldige controleur' => ['verified_by', 123],
    'lege hersteldatabase' => ['restore_database_name', ''],
    'hersteldatabase met spaties' => ['restore_database_name', ' restore '],
    'te lange databasenaam' => ['restore_database_name', str_repeat('a', 256)],
    'ongeldige databasenaam' => ['restore_database_name', null],
    'ongeldige hash' => ['verification_report_sha256', 'invalid'],
    'hash in hoofdletters' => ['verification_report_sha256', str_repeat('A', 64)],
    'ontbrekende hashwaarde' => ['verification_report_sha256', null],
]);

test('de oorspronkelijke database mag niet als hersteldatabase worden gebruikt', function () {
    $this->manifest['restore_verification']['restore_database_name']
        = $this->manifest['database_name'];

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
});

test('hoofdletters kunnen de hersteldatabasecontrole niet omzeilen', function () {
    $this->manifest['restore_verification']['restore_database_name']
        = strtoupper($this->manifest['database_name']);

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
});

test('een mislukte verplichte herstelcontrole wordt geweigerd', function ($field) {
    $this->manifest['restore_verification'][$field] = false;

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
})->with([
    'schema_matches',
    'record_counts_match',
    'foreign_keys_valid',
    'timestamps_match',
]);

test('herstelcontroles vereisen een echte booleaanse waarde', function ($value) {
    $this->manifest['restore_verification']['timestamps_match'] = $value;

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
})->with([
    'geheel getal' => 1,
    'tekst' => 'true',
    'tekstueel getal' => '1',
    'null' => [null],
]);

test('een ongeldig aantal geverifieerde timestamps wordt geweigerd', function ($count) {
    $this->manifest['restore_verification']['verified_timestamp_count']
        = $count;

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
})->with([
    'nul' => 0,
    'negatief' => -1,
    'te weinig' => 1,
    'te veel' => 3,
    'tekst' => '2',
    'decimaal' => 2.0,
    'null' => [null],
]);

test('een ongeldig verwacht timestampaantal wordt geweigerd', function ($count) {
    expect(fn () => ($this->validateRestore)($count))
        ->toThrow(RuntimeException::class);
})->with([
    0,
    -1,
    1,
    3,
]);

test('een ongeldig verificatietijdstip wordt geweigerd', function ($timestamp) {
    $this->manifest['restore_verification']['verified_at'] = $timestamp;

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
})->with([
    'ongeldige datum' => '2026-02-30 12:00:00',
    'alleen datum' => '2026-01-15',
    'ISO-formaat' => '2026-01-15T12:15:00Z',
    'lege waarde' => '',
    'numerieke waarde' => 1768478400,
    'null' => [null],
    'voor de back-up' => '2026-01-15 11:59:59',
    'in de toekomst' => '9999-12-31 23:59:59',
]);

test('een ongeldig back-uptijdstip wordt geweigerd', function () {
    $this->manifest['created_at'] = 'invalid';

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
});

test('een ontbrekend herstelverificatierapport wordt geweigerd', function () {
    unlink($this->backupPath.'/restore-verification.json');

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
});

test('een gewijzigd herstelverificatierapport wordt geweigerd', function () {
    ($this->writeBackupFile)(
        'restore-verification.json',
        '{"modified":true}',
    );

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
});

test('ongeldige rapport JSON wordt geweigerd', function () {
    ($this->writeBackupFile)(
        'restore-verification.json',
        '{invalid',
    );

    $this->manifest['restore_verification']['verification_report_sha256']
        = hash_file(
            'sha256',
            $this->backupPath.'/restore-verification.json',
        );

    expect(fn () => ($this->validateRestore)())
        ->toThrow(JsonException::class);
});

test('een rapport zonder arraystructuur wordt geweigerd', function () {
    ($this->writeBackupFile)(
        'restore-verification.json',
        '"invalid"',
    );

    $this->manifest['restore_verification']['verification_report_sha256']
        = hash_file(
            'sha256',
            $this->backupPath.'/restore-verification.json',
        );

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
});

test('een ontbrekend rapportveld wordt geweigerd', function ($field) {
    unset($this->report[$field]);

    ($this->writeReport)();

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
})->with([
    'schema_version',
    'document_type',
    'backup_uuid',
    'batch_uuid',
    'purpose',
    'connection_name',
    'database_name',
    'database_version',
    'database_session_timezone',
    'backup_created_at',
    'files',
    'status',
    'verified_at',
    'verified_by',
    'restore_database_name',
    'schema_matches',
    'record_counts_match',
    'foreign_keys_valid',
    'timestamps_match',
    'verified_timestamp_count',
]);

test('een onverwacht rapportveld wordt geweigerd', function () {
    $this->report['unexpected'] = true;

    ($this->writeReport)();

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
});

test('afwijkende rapportgegevens worden geweigerd ondanks een geldige hash', function ($field, $value) {
    $this->report[$field] = $value;

    ($this->writeReport)();

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
})->with([
    'schemaversie' => ['schema_version', 2],
    'schemaversie als tekst' => ['schema_version', '1'],
    'documentsoort' => ['document_type', 'unknown'],
    'back-up UUID' => ['backup_uuid', 'other-backup'],
    'batch UUID' => ['batch_uuid', 'other-batch'],
    'gebruiksdoel' => ['purpose', 'reversion'],
    'verbinding' => ['connection_name', 'mysql'],
    'database' => ['database_name', 'other_database'],
    'databaseversie' => ['database_version', '11.0-MariaDB'],
    'sessietijdzone' => ['database_session_timezone', 'SYSTEM'],
    'back-uptijdstip' => ['backup_created_at', '2026-01-15 11:00:00'],
    'status' => ['status', 'failed'],
    'verificatietijdstip' => ['verified_at', '2026-01-15 12:30:00'],
    'controleur' => ['verified_by', 'Andere controleur'],
    'hersteldatabase' => ['restore_database_name', 'other_restore'],
    'schema' => ['schema_matches', false],
    'recordaantallen' => ['record_counts_match', false],
    'foreign keys' => ['foreign_keys_valid', false],
    'timestamps' => ['timestamps_match', false],
    'timestampaantal' => ['verified_timestamp_count', 3],
    'timestampaantal als tekst' => ['verified_timestamp_count', '2'],
]);

test('ongeldige rapportbestandsmetadata wordt geweigerd', function () {
    $this->report['files'] = 'invalid';

    ($this->writeReport)();

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
});

test('ontbrekende verificatiebestanden worden geweigerd', function ($filename) {
    unset($this->report['files'][$filename]);

    ($this->writeReport)();

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
})->with([
    'database.sql',
    'selected-timestamps.jsonl',
]);

test('onverwachte verificatiebestanden worden geweigerd', function () {
    $this->report['files']['unexpected.txt'] = [
        'size_bytes' => 1,
        'sha256' => str_repeat('a', 64),
    ];

    ($this->writeReport)();

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
});

test('ongeldige verificatiebestandsmetadata wordt geweigerd', function ($metadata) {
    $this->report['files']['database.sql'] = $metadata;

    ($this->writeReport)();

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
})->with([
    'geen array' => ['invalid'],
    'ontbrekende grootte' => [[
        'sha256' => str_repeat('a', 64),
    ]],
    'ontbrekende hash' => [[
        'size_bytes' => 10,
    ]],
    'onverwacht veld' => [[
        'size_bytes' => 10,
        'sha256' => str_repeat('a', 64),
        'unexpected' => true,
    ]],
    'negatieve grootte' => [[
        'size_bytes' => -1,
        'sha256' => str_repeat('a', 64),
    ]],
    'ongeldige hash' => [[
        'size_bytes' => 10,
        'sha256' => 'invalid',
    ]],
]);

test('een afwijkende bestandsgrootte wordt geweigerd', function ($filename) {
    $this->report['files'][$filename]['size_bytes']++;

    ($this->writeReport)();

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
})->with([
    'database.sql',
    'selected-timestamps.jsonl',
]);

test('een afwijkende bestandshash wordt geweigerd', function ($filename) {
    $this->report['files'][$filename]['sha256']
        = str_repeat('b', 64);

    ($this->writeReport)();

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
})->with([
    'database.sql',
    'selected-timestamps.jsonl',
]);

test('onveilige rapportbestandsrechten worden geweigerd', function () {
    $path = $this->backupPath.'/restore-verification.json';

    chmod($path, 0644);

    clearstatcache(true, $path);

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
});

test('een symbolische rapportkoppeling wordt geweigerd', function () {
    $originalPath = $this->backupPath.'/restore-verification.json';

    $targetPath = $this->storagePath.'/external-report.json';

    rename($originalPath, $targetPath);

    symlink($targetPath, $originalPath);

    expect(fn () => ($this->validateRestore)())
        ->toThrow(RuntimeException::class);
});

test('herstelvalidatie verandert geen back-upbestanden', function () {
    $before = [];

    foreach ([
        'database.sql',
        'selected-timestamps.jsonl',
        'restore-verification.json',
    ] as $filename) {
        $before[$filename] = $this->fileService
            ->calculateFileMetadata(
                $this->backupPath.'/'.$filename,
            );
    }

    ($this->validateRestore)();

    foreach ($before as $filename => $metadata) {
        expect(
            $this->fileService->calculateFileMetadata(
                $this->backupPath.'/'.$filename,
            )
        )->toBe($metadata);
    }
});
