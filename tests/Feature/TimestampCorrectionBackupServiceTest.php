<?php

use App\Models\TimestampCorrectionBatch;
use App\Services\TimestampCorrectionBackupService;
use App\Services\TimestampCorrectionFileService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->fileService = app(TimestampCorrectionFileService::class);

    $this->backupService = app(TimestampCorrectionBackupService::class);

    $this->storagePath = storage_path(
        'app/private/timestamp-backup-test-'.Str::uuid()
    );

    config([
        'timestamp-correction.storage_path' => $this->storagePath,
    ]);

    $this->backupUuid = (string) Str::uuid();

    $this->batch = new TimestampCorrectionBatch([
        'uuid' => (string) Str::uuid(),
        'connection_name' => 'timestamp_test',
        'database_name' => 'postzegels_timestamp_test',
        'database_version' => '10.11.14-MariaDB',
        'application_timezone' => 'UTC',
        'database_session_timezone' => '+00:00',
    ]);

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
        "{\"id\":\"1\"}\n",
    );

    ($this->writeBackupFile)(
        'restore-verification.json',
        '{"status":"verified"}',
    );

    $this->manifest = [
        'schema_version' => 1,
        'backup_uuid' => $this->backupUuid,
        'batch_uuid' => $this->batch->uuid,
        'created_at' => '2026-01-15 12:00:00',
        'created_by' => 'Testoperator',
        'purpose' => 'execution',
        'connection_name' => $this->batch->connection_name,
        'database_name' => $this->batch->database_name,
        'database_version' => $this->batch->database_version,
        'application_timezone' => 'UTC',
        'database_session_timezone' => '+00:00',
        'git_commit' => str_repeat('a', 40),
        'files' => [
            'database.sql' => $this->fileService
                ->calculateFileMetadata(
                    $this->backupPath.'/database.sql'
                ),
            'selected-timestamps.jsonl' => $this->fileService
                ->calculateFileMetadata(
                    $this->backupPath.'/selected-timestamps.jsonl'
                ),
        ],
        'restore_verification' => [
            'verification_report_sha256' => hash_file(
                'sha256',
                $this->backupPath.'/restore-verification.json',
            ),
        ],
    ];

    $this->writeManifest = function (): string {
        ($this->writeBackupFile)(
            'manifest.json',
            json_encode(
                $this->manifest,
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT,
            ),
        );

        return hash_file(
            'sha256',
            $this->backupPath.'/manifest.json',
        );
    };

    $this->manifestHash = ($this->writeManifest)();

    $this->validateBackup = function (
        ?string $hash = null,
        string $purpose = 'execution',
        ?string $uuid = null,
    ): array {
        return $this->backupService->validateBackup(
            $this->batch,
            $uuid ?? $this->backupUuid,
            $hash ?? $this->manifestHash,
            $purpose,
        );
    };
});

afterEach(function () {
    if (
        isset($this->storagePath)
        && str_starts_with(
            $this->storagePath,
            storage_path('app/private/timestamp-backup-test-'),
        )
    ) {
        File::deleteDirectory($this->storagePath);
    }
});

test('een volledige geldige back-up wordt geaccepteerd', function () {
    $result = ($this->validateBackup)();

    expect($result)
        ->toBe([
            'backup_uuid' => $this->backupUuid,
            'backup_sha256' => $this->manifestHash,
            'backup_path' => $this->backupPath,
            'manifest' => $this->manifest,
        ]);
});

test('een geldige herstelback-up wordt geaccepteerd', function () {
    $this->manifest['purpose'] = 'reversion';

    $hash = ($this->writeManifest)();

    $result = ($this->validateBackup)($hash, 'reversion');

    expect($result['manifest']['purpose'])->toBe('reversion');
});

test('een ontbrekende Git-versie is toegestaan', function () {
    $this->manifest['git_commit'] = null;

    $hash = ($this->writeManifest)();

    expect(($this->validateBackup)($hash)['manifest']['git_commit'])
        ->toBeNull();
});

test('een ongeldige back-up UUID wordt geweigerd', function () {
    expect(fn () => ($this->validateBackup)(
        uuid: '../ongeldig',
    ))->toThrow(RuntimeException::class);
});

test('een ongeldige manifesthash wordt geweigerd', function ($hash) {
    expect(fn () => ($this->validateBackup)($hash))
        ->toThrow(RuntimeException::class);
})->with([
    'lege hash' => '',
    'te korte hash' => str_repeat('a', 63),
    'te lange hash' => str_repeat('a', 65),
    'hoofdletters' => str_repeat('A', 64),
    'ongeldige tekens' => str_repeat('z', 64),
    'afwijkende hash' => str_repeat('b', 64),
]);

test('een ongeldig gebruiksdoel wordt geweigerd', function () {
    expect(fn () => ($this->validateBackup)(purpose: 'unknown'))
        ->toThrow(RuntimeException::class);
});

test('een ontbrekend verplicht bestand wordt geweigerd', function ($filename) {
    unlink($this->backupPath.'/'.$filename);

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
})->with([
    'manifest.json',
    'database.sql',
    'selected-timestamps.jsonl',
    'restore-verification.json',
]);

test('een onverwacht bestand wordt geweigerd', function () {
    ($this->writeBackupFile)('unexpected.txt', 'Onverwacht');

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
});

test('een gewijzigde manifestinhoud wordt geweigerd', function () {
    $this->manifest['created_by'] = 'Andere operator';

    ($this->writeManifest)();

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
});

test('ongeldige manifest JSON wordt geweigerd', function () {
    ($this->writeBackupFile)('manifest.json', '{invalid');

    $hash = hash_file(
        'sha256',
        $this->backupPath.'/manifest.json',
    );

    expect(fn () => ($this->validateBackup)($hash))
        ->toThrow(JsonException::class);
});

test('een ontbrekend manifestveld wordt geweigerd', function () {
    unset($this->manifest['created_by']);

    $hash = ($this->writeManifest)();

    expect(fn () => ($this->validateBackup)($hash))
        ->toThrow(RuntimeException::class);
});

test('een onverwacht manifestveld wordt geweigerd', function () {
    $this->manifest['unexpected'] = true;

    $hash = ($this->writeManifest)();

    expect(fn () => ($this->validateBackup)($hash))
        ->toThrow(RuntimeException::class);
});

test('ongeldige manifestgegevens worden geweigerd', function ($field, $value) {
    $this->manifest[$field] = $value;

    $hash = ($this->writeManifest)();

    expect(fn () => ($this->validateBackup)($hash))
        ->toThrow(RuntimeException::class);
})->with([
    'onbekende schemaversie' => ['schema_version', 2],
    'schemaversie als tekst' => ['schema_version', '1'],
    'lege operator' => ['created_by', ''],
    'operator met spaties' => ['created_by', '   '],
    'te lange operator' => ['created_by', str_repeat('a', 256)],
    'ongeldige datum' => ['created_at', '2026-02-30 12:00:00'],
    'ongeldig datumformaat' => ['created_at', '2026-01-15'],
    'ongeldige Git-hash' => ['git_commit', 'invalid'],
    'ongeldige bestandsmetadata' => ['files', 'invalid'],
    'ongeldige herstelmetadata' => ['restore_verification', null],
    'ongeldige batch UUID' => ['batch_uuid', 'invalid'],
    'ongeldige back-up UUID' => ['backup_uuid', 'invalid'],
]);

test('een afwijkende back-upcontext wordt geweigerd', function ($field, $value) {
    $this->manifest[$field] = $value;

    $hash = ($this->writeManifest)();

    expect(fn () => ($this->validateBackup)($hash))
        ->toThrow(RuntimeException::class);
})->with([
    'andere back-up' => ['backup_uuid', '11111111-1111-4111-8111-111111111111'],
    'andere batch' => ['batch_uuid', '22222222-2222-4222-8222-222222222222'],
    'ander gebruiksdoel' => ['purpose', 'reversion'],
    'andere verbinding' => ['connection_name', 'mysql'],
    'andere database' => ['database_name', 'other_database'],
    'andere databaseversie' => ['database_version', '11.0-MariaDB'],
    'andere applicatietijdzone' => ['application_timezone', 'Europe/Amsterdam'],
    'andere sessietijdzone' => ['database_session_timezone', 'SYSTEM'],
]);

test('een afwijkende batchtijdzone wordt geweigerd', function ($field, $value) {
    $this->batch->{$field} = $value;

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
})->with([
    'applicatietijdzone' => ['application_timezone', 'Europe/Amsterdam'],
    'sessietijdzone' => ['database_session_timezone', 'SYSTEM'],
]);

test('een gewijzigd back-upbestand wordt geweigerd', function ($filename) {
    ($this->writeBackupFile)($filename, 'Gewijzigde inhoud');

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
})->with([
    'database.sql',
    'selected-timestamps.jsonl',
    'restore-verification.json',
]);

test('een leeg back-upbestand wordt geweigerd', function ($filename) {
    ($this->writeBackupFile)($filename, '');

    $this->manifest['files'][$filename] = $this->fileService
        ->calculateFileMetadata(
            $this->backupPath.'/'.$filename,
        );

    $hash = ($this->writeManifest)();

    expect(fn () => ($this->validateBackup)($hash))
        ->toThrow(RuntimeException::class);
})->with([
    'database.sql',
    'selected-timestamps.jsonl',
]);

test('een leeg herstelverificatierapport wordt geweigerd', function () {
    ($this->writeBackupFile)('restore-verification.json', '');

    $this->manifest['restore_verification']['verification_report_sha256']
        = hash_file(
            'sha256',
            $this->backupPath.'/restore-verification.json',
        );

    $hash = ($this->writeManifest)();

    expect(fn () => ($this->validateBackup)($hash))
        ->toThrow(RuntimeException::class);
});

test('ontbrekende bestandsmetadata wordt geweigerd', function () {
    unset($this->manifest['files']['database.sql']);

    $hash = ($this->writeManifest)();

    expect(fn () => ($this->validateBackup)($hash))
        ->toThrow(RuntimeException::class);
});

test('onverwachte bestandsmetadata wordt geweigerd', function () {
    $this->manifest['files']['unexpected.txt'] = [
        'size_bytes' => 1,
        'sha256' => str_repeat('a', 64),
    ];

    $hash = ($this->writeManifest)();

    expect(fn () => ($this->validateBackup)($hash))
        ->toThrow(RuntimeException::class);
});

test('ongeldige bestandsmetadata wordt geweigerd', function ($metadata) {
    $this->manifest['files']['database.sql'] = $metadata;

    $hash = ($this->writeManifest)();

    expect(fn () => ($this->validateBackup)($hash))
        ->toThrow(RuntimeException::class);
})->with([
    'geen array' => ['invalid'],
    'ontbrekende hash' => [['size_bytes' => 10]],
    'ontbrekende grootte' => [['sha256' => str_repeat('a', 64)]],
    'negatieve grootte' => [[
        'size_bytes' => -1,
        'sha256' => str_repeat('a', 64),
    ]],
    'grootte als tekst' => [[
        'size_bytes' => '10',
        'sha256' => str_repeat('a', 64),
    ]],
    'ongeldige hash' => [[
        'size_bytes' => 10,
        'sha256' => 'invalid',
    ]],
    'afwijkende grootte' => [[
        'size_bytes' => 99999,
        'sha256' => str_repeat('a', 64),
    ]],
]);

test('een ontbrekende herstelverificatiehash wordt geweigerd', function () {
    unset(
        $this->manifest['restore_verification']['verification_report_sha256']
    );

    $hash = ($this->writeManifest)();

    expect(fn () => ($this->validateBackup)($hash))
        ->toThrow(RuntimeException::class);
});

test('een ongeldige herstelverificatiehash wordt geweigerd', function () {
    $this->manifest['restore_verification']['verification_report_sha256']
        = 'invalid';

    $hash = ($this->writeManifest)();

    expect(fn () => ($this->validateBackup)($hash))
        ->toThrow(RuntimeException::class);
});

test('onveilige bestandsrechten worden geweigerd', function ($filename) {
    $path = $this->backupPath.'/'.$filename;

    chmod($path, 0644);

    clearstatcache(true, $path);

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
})->with([
    'manifest.json',
    'database.sql',
    'selected-timestamps.jsonl',
    'restore-verification.json',
]);

test('onveilige maprechten worden geweigerd', function () {
    chmod($this->backupPath, 0755);

    clearstatcache(true, $this->backupPath);

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
});

test('een symbolische bestandskoppeling wordt geweigerd', function () {
    $originalPath = $this->backupPath.'/database.sql';

    $targetPath = $this->storagePath.'/external.sql';

    rename($originalPath, $targetPath);

    symlink($targetPath, $originalPath);

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
});

test('een symbolische back-upmap wordt geweigerd', function () {
    $targetPath = $this->storagePath.'/external-backup';

    rename($this->backupPath, $targetPath);

    symlink($targetPath, $this->backupPath);

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
});

test('back-upvalidatie verandert geen back-upbestanden', function () {
    $before = [];

    foreach ([
        'manifest.json',
        'database.sql',
        'selected-timestamps.jsonl',
        'restore-verification.json',
    ] as $filename) {
        $before[$filename] = $this->fileService
            ->calculateFileMetadata(
                $this->backupPath.'/'.$filename,
            );
    }

    ($this->validateBackup)();

    foreach ($before as $filename => $metadata) {
        expect(
            $this->fileService->calculateFileMetadata(
                $this->backupPath.'/'.$filename,
            )
        )->toBe($metadata);
    }
});
