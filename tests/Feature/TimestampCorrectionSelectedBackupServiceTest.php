<?php

use App\Models\TimestampCorrectionLog;
use App\Services\TimestampCorrectionFileService;
use App\Services\TimestampCorrectionSelectedBackupService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->backupPath = storage_path(
        'app/private/timestamp-selected-backup-test-'.Str::uuid()
    );

    mkdir($this->backupPath, 0700, true);

    $this->backupFile = $this->backupPath.'/selected-timestamps.jsonl';

    $this->fileService = app(TimestampCorrectionFileService::class);

    $this->service = app(
        TimestampCorrectionSelectedBackupService::class
    );

    $this->logs = collect([
        new TimestampCorrectionLog([
            'identity_hash' => str_repeat('a', 64),
            'table_name' => 'stamps',
            'record_key' => ['id' => '1'],
            'column_name' => 'created_at',
            'original_utc' => '2026-01-15 11:00:00',
            'original_unix_timestamp' => 1768474800,
            'status' => 'approved',
        ]),
        new TimestampCorrectionLog([
            'identity_hash' => str_repeat('b', 64),
            'table_name' => 'stamps',
            'record_key' => ['id' => '2'],
            'column_name' => 'created_at',
            'original_utc' => '2026-01-15 11:00:00',
            'original_unix_timestamp' => 1768474800,
            'status' => 'approved',
        ]),
    ]);

    $this->records = $this->logs->map(fn ($log) => [
        'identity_hash' => $log->identity_hash,
        'table_name' => $log->table_name,
        'record_key' => $log->record_key,
        'column_name' => $log->column_name,
        'original_utc' => $log->original_utc->format('Y-m-d H:i:s'),
        'original_unix_timestamp' => $log->original_unix_timestamp,
    ])->all();

    $this->writeContent = function (
        string $content,
        string $purpose = 'execution',
    ): array {
        file_put_contents($this->backupFile, $content);

        chmod($this->backupFile, 0600);

        return [
            'backup_path' => $this->backupPath,
            'manifest' => [
                'purpose' => $purpose,
                'files' => [
                    'selected-timestamps.jsonl' => $this->fileService->calculateFileMetadata(
                        $this->backupFile,
                    ),
                ],
            ],
        ];
    };

    $this->writeRecords = function (
        array $records,
        string $purpose = 'execution',
    ): array {
        $content = '';

        foreach ($records as $record) {
            $content .= json_encode(
                $record,
                JSON_THROW_ON_ERROR,
            )."\n";
        }

        return ($this->writeContent)($content, $purpose);
    };

    $this->backup = ($this->writeRecords)($this->records);

    $this->validateBackup = function (
        ?array $backup = null,
        ?iterable $logs = null,
        string $purpose = 'execution',
    ): array {
        return $this->service->validateSelectedBackup(
            $backup ?? $this->backup,
            $logs ?? $this->logs,
            $purpose,
        );
    };
});

afterEach(function () {
    if (
        isset($this->backupPath)
        && str_starts_with(
            $this->backupPath,
            storage_path('app/private/timestamp-selected-backup-test-'),
        )
        && is_dir($this->backupPath)
    ) {
        File::deleteDirectory($this->backupPath);
    }
});

test('een geldige geselecteerde timestampback-up wordt geaccepteerd', function () {
    $result = ($this->validateBackup)();

    expect($result['purpose'])
        ->toBe('execution')
        ->and($result['verified_count'])
        ->toBe(2)
        ->and($result['size_bytes'])
        ->toBe(filesize($this->backupFile))
        ->and($result['sha256'])
        ->toBe(hash_file('sha256', $this->backupFile));
});

test('de volgorde van back-upregels is niet van belang', function () {
    $backup = ($this->writeRecords)(
        array_reverse($this->records),
    );

    expect(($this->validateBackup)($backup)['verified_count'])
        ->toBe(2);
});

test('de volgorde van correctielogs is niet van belang', function () {
    expect(($this->validateBackup)(
        logs: $this->logs->reverse(),
    )['verified_count'])->toBe(2);
});

test('overgeslagen correctielogs hoeven niet in de back-up te staan', function () {
    $this->logs[1]->status = 'skipped';

    $backup = ($this->writeRecords)([$this->records[0]]);

    expect(($this->validateBackup)($backup)['verified_count'])
        ->toBe(1);
});

test('een overgeslagen correctielog mag niet in de back-up staan', function () {
    $this->logs[1]->status = 'skipped';

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
});

test('een geldige back-up voor terugdraaiing wordt geaccepteerd', function () {
    foreach ($this->logs as $log) {
        $log->status = 'applied';
        $log->applied_utc = '2026-01-15 12:00:00';
        $log->applied_unix_timestamp = 1768478400;
    }

    $records = array_map(function ($record) {
        $record['original_utc'] = '2026-01-15 12:00:00';
        $record['original_unix_timestamp'] = 1768478400;

        return $record;
    }, $this->records);

    $backup = ($this->writeRecords)($records, 'reversion');

    $result = ($this->validateBackup)(
        $backup,
        purpose: 'reversion',
    );

    expect($result['purpose'])
        ->toBe('reversion')
        ->and($result['verified_count'])
        ->toBe(2);
});

test('terugdraaiing vereist de toegepaste timestampwaarden', function () {
    foreach ($this->logs as $log) {
        $log->status = 'applied';
        $log->applied_utc = '2026-01-15 12:00:00';
        $log->applied_unix_timestamp = 1768478400;
    }

    $backup = ($this->writeRecords)(
        $this->records,
        'reversion',
    );

    expect(fn () => ($this->validateBackup)(
        $backup,
        purpose: 'reversion',
    ))->toThrow(RuntimeException::class);
});

test('een ongeldig gebruiksdoel wordt geweigerd', function ($purpose) {
    expect(fn () => ($this->validateBackup)(purpose: $purpose))
        ->toThrow(RuntimeException::class);
})->with([
    '',
    'invalid',
    'Execution',
    'restore',
]);

test('een afwijkend gebruiksdoel in het manifest wordt geweigerd', function () {
    $backup = $this->backup;

    $backup['manifest']['purpose'] = 'reversion';

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
});

test('een ongeldige correctielogstatus wordt geweigerd', function ($status) {
    $this->logs[0]->status = $status;

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
})->with([
    'pending',
    'applied',
    'failed',
    'reverted',
]);

test('een lege verzameling correctielogs wordt geweigerd', function () {
    expect(fn () => ($this->validateBackup)(logs: []))
        ->toThrow(RuntimeException::class);
});

test('uitsluitend overgeslagen correctielogs worden geweigerd', function () {
    foreach ($this->logs as $log) {
        $log->status = 'skipped';
    }

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
});

test('een ongeldig correctielogobject wordt geweigerd', function () {
    expect(fn () => ($this->validateBackup)(
        logs: [new stdClass],
    ))->toThrow(RuntimeException::class);
});

test('een dubbele correctielogidentiteit wordt geweigerd', function () {
    expect(fn () => ($this->validateBackup)(
        logs: [$this->logs[0], $this->logs[0]],
    ))->toThrow(RuntimeException::class);
});

test('een ongeldige correctielogidentiteit wordt geweigerd', function ($identity) {
    $this->logs[0]->identity_hash = $identity;

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
})->with([
    '',
    'invalid',
    str_repeat('A', 64),
    str_repeat('a', 63),
]);

test('ontbrekende timestampgegevens in een correctielog worden geweigerd', function ($field) {
    $this->logs[0]->{$field} = null;

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
})->with([
    'original_utc',
    'original_unix_timestamp',
]);

test('inconsistente timestampgegevens in een correctielog worden geweigerd', function () {
    $this->logs[0]->original_unix_timestamp = 1768478400;

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
});

test('een ontbrekende back-upregel wordt geweigerd', function () {
    $backup = ($this->writeRecords)([$this->records[0]]);

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
});

test('een dubbele back-upregel wordt geweigerd', function () {
    $backup = ($this->writeRecords)([
        $this->records[0],
        $this->records[0],
        $this->records[1],
    ]);

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
});

test('een onbekende back-upidentiteit wordt geweigerd', function () {
    $records = $this->records;

    $records[0]['identity_hash'] = str_repeat('c', 64);

    $backup = ($this->writeRecords)($records);

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
});

test('een ontbrekend back-upveld wordt geweigerd', function ($field) {
    $records = $this->records;

    unset($records[0][$field]);

    $backup = ($this->writeRecords)($records);

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
})->with([
    'identity_hash',
    'table_name',
    'record_key',
    'column_name',
    'original_utc',
    'original_unix_timestamp',
]);

test('een onverwacht back-upveld wordt geweigerd', function () {
    $records = $this->records;

    $records[0]['unexpected'] = true;

    $backup = ($this->writeRecords)($records);

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
});

test('afwijkende back-upgegevens worden geweigerd ondanks een geldige bestandshash', function ($field, $value) {
    $records = $this->records;

    $records[0][$field] = $value;

    $backup = ($this->writeRecords)($records);

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
})->with([
    'tabelnaam' => ['table_name', 'other_table'],
    'primaire sleutel' => ['record_key', ['id' => '999']],
    'kolomnaam' => ['column_name', 'updated_at'],
    'UTC-waarde' => ['original_utc', '2026-01-15 12:00:00'],
    'Unix-timestamp' => ['original_unix_timestamp', 1768478400],
]);

test('ongeldige back-upveldtypen worden geweigerd', function ($field, $value) {
    $records = $this->records;

    $records[0][$field] = $value;

    $backup = ($this->writeRecords)($records);

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
})->with([
    'identiteit als getal' => ['identity_hash', 123],
    'identiteit in hoofdletters' => ['identity_hash', str_repeat('A', 64)],
    'lege tabelnaam' => ['table_name', ''],
    'tabelnaam als getal' => ['table_name', 123],
    'lege kolomnaam' => ['column_name', ''],
    'kolomnaam als getal' => ['column_name', 123],
    'UTC als getal' => ['original_utc', 1768474800],
    'UTC als null' => ['original_utc', null],
    'Unix als tekst' => ['original_unix_timestamp', '1768474800'],
    'Unix als null' => ['original_unix_timestamp', null],
    'Unix als boolean' => ['original_unix_timestamp', true],
]);

test('een ongeldige primaire sleutel wordt geweigerd', function ($key) {
    $records = $this->records;

    $records[0]['record_key'] = $key;

    $backup = ($this->writeRecords)($records);

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
})->with([
    'tekst' => ['1'],
    'lege array' => [[]],
    'numerieke sleutel' => [['id' => 1]],
    'nul' => [['id' => '0']],
    'negatief' => [['id' => '-1']],
    'voorloopnul' => [['id' => '01']],
    'spaties' => [['id' => ' 1 ']],
    'decimaal' => [['id' => '1.5']],
    'verkeerde sleutelnaam' => [['other_id' => '1']],
    'extra sleutel' => [['id' => '1', 'other' => '2']],
]);

test('ongeldige JSON wordt geweigerd', function () {
    $backup = ($this->writeContent)("{invalid json}\n");

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(JsonException::class);
});

test('een JSON-regel zonder recordstructuur wordt geweigerd', function ($content) {
    $backup = ($this->writeContent)($content."\n");

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
})->with([
    'null',
    'true',
    '123',
    '"tekst"',
    '[]',
    '{}',
]);

test('een lege back-upregel wordt geweigerd', function () {
    $content = file_get_contents($this->backupFile)."\n";

    $backup = ($this->writeContent)($content);

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
});

test('een back-up zonder records wordt geweigerd', function () {
    $backup = ($this->writeContent)('');

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
});

test('ontbrekende gevalideerde back-upgegevens worden geweigerd', function ($backup) {
    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
})->with([
    'lege gegevens' => [[]],
    'ontbrekend manifest' => [['backup_path' => '/tmp']],
    'ontbrekend pad' => [['manifest' => ['purpose' => 'execution']]],
    'ongeldig pad' => [[
        'backup_path' => 123,
        'manifest' => ['purpose' => 'execution'],
    ]],
]);

test('ontbrekende bestandsmetadata wordt geweigerd', function () {
    $backup = $this->backup;

    unset($backup['manifest']['files']['selected-timestamps.jsonl']);

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
});

test('ongeldige bestandsmetadata wordt geweigerd', function ($field, $value) {
    $backup = $this->backup;

    $backup['manifest']['files']['selected-timestamps.jsonl'][$field] = $value;

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
})->with([
    ['size_bytes', -1],
    ['size_bytes', '123'],
    ['sha256', 'invalid'],
    ['sha256', str_repeat('A', 64)],
]);

test('een afwijkende bestandshash wordt geweigerd', function () {
    $backup = $this->backup;

    $backup['manifest']['files']['selected-timestamps.jsonl']['sha256']
        = str_repeat('c', 64);

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
});

test('een afwijkende bestandsgrootte wordt geweigerd', function () {
    $backup = $this->backup;

    $backup['manifest']['files']['selected-timestamps.jsonl']['size_bytes']++;

    expect(fn () => ($this->validateBackup)($backup))
        ->toThrow(RuntimeException::class);
});

test('een gewijzigd back-upbestand wordt geweigerd', function () {
    file_put_contents(
        $this->backupFile,
        "Gewijzigde inhoud\n",
        FILE_APPEND,
    );

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
});

test('een ontbrekend back-upbestand wordt geweigerd', function () {
    unlink($this->backupFile);

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
});

test('onveilige bestandsrechten worden geweigerd', function () {
    chmod($this->backupFile, 0644);

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
});

test('een symbolische bestandskoppeling wordt geweigerd', function () {
    $target = $this->backupPath.'/target.jsonl';

    rename($this->backupFile, $target);

    symlink($target, $this->backupFile);

    expect(fn () => ($this->validateBackup)())
        ->toThrow(RuntimeException::class);
});

test('back-upvalidatie verandert geen correctielogs of back-upbestanden', function () {
    $originalContent = file_get_contents($this->backupFile);
    $originalHash = hash_file('sha256', $this->backupFile);
    $originalLogs = $this->logs->toJson();

    ($this->validateBackup)();

    expect(file_get_contents($this->backupFile))
        ->toBe($originalContent)
        ->and(hash_file('sha256', $this->backupFile))
        ->toBe($originalHash)
        ->and($this->logs->toJson())
        ->toBe($originalLogs);
});
