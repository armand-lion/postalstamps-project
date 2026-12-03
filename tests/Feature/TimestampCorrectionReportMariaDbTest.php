<?php

use App\Services\TimestampCorrectionReportService;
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
    ]);

    DB::purge('timestamp_test');

    $database = DB::connection('timestamp_test')
        ->selectOne('SELECT DATABASE() AS name')
        ->name;

    if ($database !== 'postzegels_timestamp_test') {
        throw new RuntimeException(
            'Onveilige databaseverbinding voor MariaDB-integratietests.'
        );
    }

    Schema::connection('timestamp_test')
        ->create('timestamp_report_fixture', function (Blueprint $table) {
            $table->engine = 'InnoDB';

            $table->id();
            $table->timestamps();
        });

    $this->reportStoragePath = storage_path(
        'app/private/timestamp-report-test-'.Str::uuid()
    );

    config([
        'timestamp-correction.storage_path' => $this->reportStoragePath,
        'timestamp-correction.allowed_tables' => [
            'test' => ['timestamp_report_fixture'],
        ],
        'timestamp-correction.chunk_size' => 2,
    ]);

    $this->inventoryService = app(TimestampInventoryService::class);
    $this->reportService = app(TimestampCorrectionReportService::class);

    $this->inventoryService->setUtcSession('timestamp_test');

    DB::connection('timestamp_test')
        ->table('timestamp_report_fixture')
        ->insert([
            [
                'id' => 1,
                'created_at' => '2026-01-15 12:00:00',
                'updated_at' => '2026-07-15 12:00:00',
            ],
            [
                'id' => 2,
                'created_at' => '2026-11-15 12:00:00',
                'updated_at' => null,
            ],
            [
                'id' => 3,
                'created_at' => null,
                'updated_at' => null,
            ],
        ]);

    $this->generateTestReport = function (?string $sourceTimezone = 'Europe/Amsterdam') {
        return $this->reportService->generateReport(
            'timestamp_test',
            $sourceTimezone,
        );
    };

    $this->readReportSummary = function (array $result) {
        return json_decode(
            file_get_contents($result['report_path'].'/summary.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    };

    $this->readInventoryRecords = function (array $result) {
        $lines = file(
            $result['report_path'].'/inventory.jsonl',
            FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES,
        );

        return array_map(
            fn (string $line) => json_decode(
                $line,
                true,
                512,
                JSON_THROW_ON_ERROR,
            ),
            $lines,
        );
    };
});

afterEach(function () {
    try {
        if (
            getenv('RUN_MARIADB_TESTS') === '1'
            && config('database.connections.timestamp_test.database')
                === 'postzegels_timestamp_test'
        ) {
            $connection = DB::connection('timestamp_test');

            if (
                $connection->selectOne('SELECT DATABASE() AS name')->name
                === 'postzegels_timestamp_test'
            ) {
                Schema::connection('timestamp_test')
                    ->dropIfExists('timestamp_report_fixture');
            }
        }
    } finally {
        DB::purge('timestamp_test');

        if (
            isset($this->reportStoragePath)
            && is_dir($this->reportStoragePath)
        ) {
            File::deleteDirectory($this->reportStoragePath);
        }
    }
});

test('de volledige dry-run genereert en publiceert drie rapportagebestanden', function () {
    $result = ($this->generateTestReport)();

    expect(Str::isUuid($result['report_identifier']))
        ->toBeTrue()
        ->and(strlen($result['report_sha256']))
        ->toBe(64)
        ->and(is_dir($result['report_path']))
        ->toBeTrue()
        ->and($result['report_path'])
        ->not->toEndWith('.partial');

    $files = array_values(array_diff(
        scandir($result['report_path']),
        ['.', '..'],
    ));

    sort($files);

    expect($files)->toBe([
        'inventory.jsonl',
        'report.txt',
        'summary.json',
    ]);

    expect(is_dir($result['report_path'].'.partial'))
        ->toBeFalse();
});

test('de volledige dry-run classificeert gevulde en lege tijdstempels correct', function () {
    $result = ($this->generateTestReport)();

    expect($result['inventory_count'])->toBe(6)
        ->and($result['classification_counts'])->toBe([
            'correction_required' => 0,
            'already_correct' => 0,
            'uncertain' => 3,
            'ambiguous' => 0,
            'excluded' => 0,
            'empty' => 3,
        ]);

    $records = ($this->readInventoryRecords)($result);

    expect($records)->toHaveCount(6);

    foreach ($records as $record) {
        expect($record['proposed_utc'])->toBeNull()
            ->and($record['proposed_unix_timestamp'])->toBeNull()
            ->and($record['difference_seconds'])->toBeNull()
            ->and($record['proposal_sha256'])->toBeNull();
    }
});

test('de inventarisatie bewaart exacte UTC-waarden en recordidentiteiten', function () {
    $result = ($this->generateTestReport)();

    $records = ($this->readInventoryRecords)($result);

    expect($records[0]['record_key'])->toBe(['id' => '1'])
        ->and($records[0]['column_name'])->toBe('created_at')
        ->and($records[0]['original_utc'])
        ->toBe('2026-01-15 12:00:00')
        ->and($records[0]['original_unix_timestamp'])
        ->toBe(strtotime('2026-01-15 12:00:00 UTC'));

    expect($records[1]['record_key'])->toBe(['id' => '1'])
        ->and($records[1]['column_name'])->toBe('updated_at')
        ->and($records[1]['original_utc'])
        ->toBe('2026-07-15 12:00:00');

    expect($records[5]['record_key'])->toBe(['id' => '3'])
        ->and($records[5]['column_name'])->toBe('updated_at')
        ->and($records[5]['original_utc'])->toBeNull()
        ->and($records[5]['original_unix_timestamp'])->toBeNull();

    expect(array_unique(array_column($records, 'identity_hash')))
        ->toHaveCount(6);

    foreach ($records as $record) {
        expect($record)->toHaveCount(21)
            ->and($record['report_uuid'])
            ->toBe($result['report_identifier'])
            ->and($record['database_name'])
            ->toBe('postzegels_timestamp_test')
            ->and($record['table_name'])
            ->toBe('timestamp_report_fixture');
    }
});

test('de JSON-samenvatting bevat de werkelijke databasemetadata', function () {
    $result = ($this->generateTestReport)();

    $summary = ($this->readReportSummary)($result);

    expect($summary['schema_version'])->toBe(1)
        ->and($summary['report_uuid'])
        ->toBe($result['report_identifier'])
        ->and($summary['status'])->toBe('complete')
        ->and($summary['database']['connection_name'])
        ->toBe('timestamp_test')
        ->and($summary['database']['database_name'])
        ->toBe('postzegels_timestamp_test')
        ->and($summary['database']['database_session_timezone'])
        ->toBe('+00:00')
        ->and($summary['database']['table_count'])->toBe(1)
        ->and($summary['source_timezone'])->toBe('Europe/Amsterdam')
        ->and($summary['inventory_count'])->toBe(6)
        ->and($summary['classification_counts'])
        ->toBe($result['classification_counts'])
        ->and($summary['chronology']['status'])
        ->toBe('not_performed');

    expect($summary['database']['tables']['timestamp_report_fixture'])
        ->toBe([
            'primary_keys' => ['id'],
            'timestamp_columns' => [
                'created_at',
                'updated_at',
            ],
        ]);
});

test('alle gepubliceerde rapportagebestanden hebben correcte integriteitsgegevens', function () {
    $result = ($this->generateTestReport)();

    $summary = ($this->readReportSummary)($result);

    expect($summary['integrity']['algorithm'])->toBe('sha256');

    foreach (['inventory.jsonl', 'report.txt'] as $filename) {
        $path = $result['report_path'].'/'.$filename;

        expect($summary['integrity']['files'][$filename])
            ->toBe([
                'size_bytes' => filesize($path),
                'sha256' => hash_file('sha256', $path),
            ]);
    }

    expect(hash_file(
        'sha256',
        $result['report_path'].'/summary.json',
    ))->toBe($result['report_sha256']);
});

test('alle gepubliceerde rapportagebestanden hebben beveiligde toegangsrechten', function () {
    $result = ($this->generateTestReport)();

    expect(fileperms($result['report_path']) & 0777)
        ->toBe(0700);

    foreach (['inventory.jsonl', 'summary.json', 'report.txt'] as $filename) {
        expect(fileperms($result['report_path'].'/'.$filename) & 0777)
            ->toBe(0600);
    }
});

test('het leesbare rapport bevat de resultaten en onderzoeksbeperkingen', function () {
    $result = ($this->generateTestReport)();

    $content = file_get_contents(
        $result['report_path'].'/report.txt'
    );

    expect($content)
        ->toContain('RAPPORT HISTORISCHE TIJDCORRECTIES')
        ->toContain($result['report_identifier'])
        ->toContain('OMGEVINGSGEGEVENS')
        ->toContain('INVENTARISATIERESULTATEN')
        ->toContain('Geïnventariseerde tijdstempels: 6')
        ->toContain('INVENTARISATIEBELEID')
        ->toContain('test: 1 tabel')
        ->toContain('CHRONOLOGIECONTROLE')
        ->toContain('Status: Niet uitgevoerd')
        ->toContain('BEPERKINGEN VAN HET ONDERZOEK')
        ->toContain('CONCLUSIE')
        ->toContain('Er zijn geen bewezen noodzakelijke tijdcorrecties vastgesteld.')
        ->toContain('EINDE RAPPORT');
});

test('een dry-run zonder historische brontijdzone blijft mogelijk', function () {
    $result = ($this->generateTestReport)(null);

    $summary = ($this->readReportSummary)($result);

    expect($summary['source_timezone'])->toBeNull()
        ->and($result['classification_counts']['uncertain'])->toBe(3)
        ->and($result['classification_counts']['empty'])->toBe(3)
        ->and($result['classification_counts']['correction_required'])->toBe(0);
});

test('de dry-run wijzigt geen databasegegevens of oorspronkelijke sessietijdzone', function () {
    $connection = DB::connection('timestamp_test');

    $connection->statement(
        "SET SESSION time_zone = '+01:00'"
    );

    $originalTimezone = $this->inventoryService
        ->getSessionTimezone('timestamp_test');

    $before = $connection
        ->table('timestamp_report_fixture')
        ->orderBy('id')
        ->get()
        ->toJson();

    ($this->generateTestReport)();

    $after = $connection
        ->table('timestamp_report_fixture')
        ->orderBy('id')
        ->get()
        ->toJson();

    expect($after)->toBe($before)
        ->and($this->inventoryService->getSessionTimezone('timestamp_test'))
        ->toBe($originalTimezone)
        ->and($connection->transactionLevel())
        ->toBe(0);

    foreach (array_keys(DB::getConnections()) as $name) {
        expect(str_starts_with($name, 'timestamp_inventory_'))
            ->toBeFalse();
    }
});

test('opeenvolgende dry-runs krijgen volledig gescheiden rapportagemappen', function () {
    $first = ($this->generateTestReport)();

    $second = ($this->generateTestReport)();

    expect($second['report_identifier'])
        ->not->toBe($first['report_identifier'])
        ->and($second['report_path'])
        ->not->toBe($first['report_path'])
        ->and(is_dir($first['report_path']))
        ->toBeTrue()
        ->and(is_dir($second['report_path']))
        ->toBeTrue();

    expect(hash_file(
        'sha256',
        $first['report_path'].'/summary.json',
    ))->toBe($first['report_sha256']);
});

test('een lege inventarisatie levert een geldig volledig rapport op', function () {
    DB::connection('timestamp_test')
        ->table('timestamp_report_fixture')
        ->delete();

    $result = ($this->generateTestReport)();

    expect($result['inventory_count'])->toBe(0)
        ->and(array_sum($result['classification_counts']))->toBe(0)
        ->and(filesize($result['report_path'].'/inventory.jsonl'))
        ->toBe(0);

    $summary = ($this->readReportSummary)($result);

    expect($summary['status'])->toBe('complete')
        ->and($summary['integrity']['files']['inventory.jsonl']['sha256'])
        ->toBe(hash('sha256', ''));
});

test('een databaseschemafout voorkomt definitieve rapportpublicatie', function () {
    Schema::connection('timestamp_test')
        ->table('timestamp_report_fixture', function (Blueprint $table) {
            $table->dropColumn('updated_at');
        });

    expect(fn () => ($this->generateTestReport)())
        ->toThrow(RuntimeException::class, 'Rapportgeneratie mislukt');

    $directories = glob(
        $this->reportStoragePath.'/dry-runs/*',
        GLOB_ONLYDIR,
    );

    expect($directories)->toHaveCount(1)
        ->and($directories[0])->toEndWith('.partial');

    expect(is_file($directories[0].'/summary.json'))
        ->toBeFalse();

    expect(DB::connection('timestamp_test')->transactionLevel())
        ->toBe(0);

    foreach (array_keys(DB::getConnections()) as $name) {
        expect(str_starts_with($name, 'timestamp_inventory_'))
            ->toBeFalse();
    }
});

test('een ongeldige historische brontijdzone voorkomt definitieve rapportpublicatie', function () {
    expect(fn () => ($this->generateTestReport)('Invalid/Timezone'))
        ->toThrow(RuntimeException::class, 'Rapportgeneratie mislukt');

    $directories = glob(
        $this->reportStoragePath.'/dry-runs/*',
        GLOB_ONLYDIR,
    );

    expect($directories)->toHaveCount(1)
        ->and($directories[0])->toEndWith('.partial');

    expect(is_file($directories[0].'/summary.json'))
        ->toBeFalse();
});
