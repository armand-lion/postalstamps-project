<?php

use App\Data\TimestampCorrection\TimestampInventoryItem;
use App\Enums\TimestampCorrectionClassification;
use App\Services\TimestampClassificationService;
use App\Services\TimestampCorrectionReportService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->reportStoragePath = storage_path(
        'app/private/timestamp-validation-test-'.Str::uuid()
    );

    config([
        'timestamp-correction.storage_path' => $this->reportStoragePath,
    ]);

    $this->reportService = app(TimestampCorrectionReportService::class);

    $this->reportIdentifier = (string) Str::uuid();

    $this->invokeReportMethod = function (string $method, ...$arguments) {
        return (new ReflectionMethod(
            $this->reportService,
            $method,
        ))->invoke($this->reportService, ...$arguments);
    };

    $this->inventoryItem = new TimestampInventoryItem(
        connectionName: 'timestamp_test',
        databaseName: 'postzegels_timestamp_test',
        tableName: 'timestamp_report_fixture',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: '2026-12-01 12:00:00',
        originalUnixTimestamp: 1796126400,
    );

    $this->proposal = app(TimestampClassificationService::class)
        ->classify($this->inventoryItem);

    $this->record = ($this->invokeReportMethod)(
        'buildInventoryRecord',
        $this->reportIdentifier,
        $this->proposal,
    );

    $this->createReport = function (
        ?array $records = null,
        array $summaryOverrides = [],
        bool $publish = true,
    ) {
        $records ??= [$this->record];

        $directory = ($this->invokeReportMethod)(
            'createTemporaryReportDirectory',
            $this->reportIdentifier,
        );

        $counts = ($this->invokeReportMethod)(
            'initializeClassificationCounts',
        );

        $content = '';

        foreach ($records as $record) {
            $content .= ($this->invokeReportMethod)(
                'encodeJson',
                $record,
            )."\n";

            if (isset($counts[$record['classification'] ?? ''])) {
                $counts[$record['classification']]++;
            }
        }

        foreach ([
            'inventory.jsonl' => $content,
            'report.txt' => "Testrapport\n",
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

        $summary = array_replace([
            'schema_version' => 1,
            'report_uuid' => $this->reportIdentifier,
            'status' => 'complete',
            'inventory_count' => count($records),
            'classification_counts' => $counts,
            'integrity' => ($this->invokeReportMethod)(
                'buildIntegrityMetadata',
                $directory,
            ),
        ], $summaryOverrides);

        ($this->invokeReportMethod)(
            'writeSummaryFile',
            $directory,
            $summary,
        );

        $hash = ($this->invokeReportMethod)(
            'calculateSummaryHash',
            $directory,
        );

        $this->reportDirectory = $publish
            ? ($this->invokeReportMethod)(
                'publishReport',
                $directory,
                $this->reportIdentifier,
            )
            : $directory;

        return $hash;
    };
});

afterEach(function () {
    if (
        isset($this->reportStoragePath)
        && is_dir($this->reportStoragePath)
    ) {
        File::deleteDirectory($this->reportStoragePath);
    }
});

test('een gepubliceerd rapport kan publiek worden gevalideerd', function () {
    $hash = ($this->createReport)();

    $summary = $this->reportService->validatePublishedReport(
        $this->reportIdentifier,
        $hash,
    );

    expect($summary['report_uuid'])
        ->toBe($this->reportIdentifier)
        ->and($summary['inventory_count'])
        ->toBe(1)
        ->and($summary['status'])
        ->toBe('complete');
});

test('een tijdelijk rapport wordt niet geaccepteerd', function () {
    $hash = ($this->createReport)(publish: false);

    expect(fn () => $this->reportService->validatePublishedReport(
        $this->reportIdentifier,
        $hash,
    ))->toThrow(RuntimeException::class);
});

test('een ongeldige publieke rapportidentificatie wordt geweigerd', function () {
    expect(fn () => $this->reportService->validatePublishedReport(
        '../ongeldig',
        str_repeat('a', 64),
    ))->toThrow(RuntimeException::class);
});

test('een onjuiste publieke rapporthash wordt geweigerd', function () {
    ($this->createReport)();

    expect(fn () => $this->reportService->validatePublishedReport(
        $this->reportIdentifier,
        str_repeat('0', 64),
    ))->toThrow(RuntimeException::class);
});

test('een gewijzigd gepubliceerd rapport wordt geweigerd', function (
    string $filename,
) {
    $hash = ($this->createReport)();

    file_put_contents(
        $this->reportDirectory.'/'.$filename,
        "Gewijzigde inhoud\n",
        FILE_APPEND,
    );

    expect(fn () => $this->reportService->validatePublishedReport(
        $this->reportIdentifier,
        $hash,
    ))->toThrow(RuntimeException::class);
})->with([
    'inventarisatie' => ['inventory.jsonl'],
    'samenvatting' => ['summary.json'],
    'tekstueel rapport' => ['report.txt'],
]);

test('een geldig inventarisatierecord wordt gereconstrueerd', function () {
    $proposal = $this->reportService->validateInventoryRecord(
        $this->record,
        $this->reportIdentifier,
    );

    expect($proposal->classification)
        ->toBe(TimestampCorrectionClassification::Uncertain)
        ->and((array) $proposal->inventoryItem)
        ->toBe((array) $this->inventoryItem)
        ->and($proposal->proposedUtc)
        ->toBeNull()
        ->and($proposal->evidence)
        ->toBe($this->proposal->evidence);
});

test('een ontbrekend inventarisatieveld wordt geweigerd', function () {
    $record = $this->record;

    unset($record['identity_hash']);

    expect(fn () => $this->reportService->validateInventoryRecord(
        $record,
        $this->reportIdentifier,
    ))->toThrow(RuntimeException::class);
});

test('een onverwacht inventarisatieveld wordt geweigerd', function () {
    $record = $this->record;

    $record['unexpected'] = true;

    expect(fn () => $this->reportService->validateInventoryRecord(
        $record,
        $this->reportIdentifier,
    ))->toThrow(RuntimeException::class);
});

test('ongeldige inventarisatievelden worden geweigerd', function (
    string $field,
    mixed $value,
) {
    $record = $this->record;

    $record[$field] = $value;

    expect(fn () => $this->reportService->validateInventoryRecord(
        $record,
        $this->reportIdentifier,
    ))->toThrow(RuntimeException::class);
})->with([
    'schemaversie' => ['schema_version', 999],
    'rapportidentificatie' => ['report_uuid', 'ongeldig'],
    'verbindingsnaam' => ['connection_name', 123],
    'databasenaam' => ['database_name', null],
    'tabelnaam' => ['table_name', false],
    'kolomnaam' => ['column_name', []],
    'record key' => ['record_key', '1'],
    'identiteitshash' => ['identity_hash', str_repeat('0', 64)],
    'classificatie' => ['classification', 'onbekend'],
    'UTC-tijd' => ['original_utc', 123],
    'Unix-timestamp' => ['original_unix_timestamp', '1796126400'],
    'ambiguiteit' => ['is_ambiguous', 'false'],
    'reden' => ['reason', []],
    'bewijsstructuur' => ['evidence', null],
    'onterechte voorstelhash' => ['proposal_sha256', str_repeat('a', 64)],
]);

test('een gewijzigde recordidentiteit wordt gedetecteerd', function () {
    $record = $this->record;

    $record['record_key'] = ['id' => '2'];

    expect(fn () => $this->reportService->validateInventoryRecord(
        $record,
        $this->reportIdentifier,
    ))->toThrow(
        RuntimeException::class,
        'De identiteitshash',
    );
});

test('een gepubliceerd inventarisatiebestand wordt volledig verwerkt', function () {
    $hash = ($this->createReport)();

    $processed = [];

    $summary = $this->reportService->readPublishedInventory(
        $this->reportIdentifier,
        $hash,
        function ($record, $proposal) use (&$processed) {
            $processed[] = [
                'record' => $record,
                'classification' => $proposal->classification,
            ];
        },
    );

    expect($processed)
        ->toHaveCount(1)
        ->and($processed[0]['record'])
        ->toBe($this->record)
        ->and($processed[0]['classification'])
        ->toBe(TimestampCorrectionClassification::Uncertain)
        ->and($summary['inventory_count'])
        ->toBe(1);
});

test('een leeg gepubliceerd inventarisatiebestand wordt geaccepteerd', function () {
    $hash = ($this->createReport)(records: []);

    $processed = 0;

    $summary = $this->reportService->readPublishedInventory(
        $this->reportIdentifier,
        $hash,
        function () use (&$processed) {
            $processed++;
        },
    );

    expect($processed)
        ->toBe(0)
        ->and($summary['inventory_count'])
        ->toBe(0);
});

test('een afwijkend inventarisatieaantal wordt geweigerd', function () {
    $hash = ($this->createReport)(
        summaryOverrides: ['inventory_count' => 2],
    );

    expect(fn () => $this->reportService->readPublishedInventory(
        $this->reportIdentifier,
        $hash,
        fn () => null,
    ))->toThrow(
        RuntimeException::class,
        'Het aantal inventarisatierecords komt niet overeen',
    );
});

test('afwijkende classificatietellingen worden geweigerd', function () {
    $counts = ($this->invokeReportMethod)(
        'initializeClassificationCounts',
    );

    $counts['already_correct'] = 1;

    $hash = ($this->createReport)(
        summaryOverrides: ['classification_counts' => $counts],
    );

    expect(fn () => $this->reportService->readPublishedInventory(
        $this->reportIdentifier,
        $hash,
        fn () => null,
    ))->toThrow(
        RuntimeException::class,
        'De classificatietellingen komen niet overeen',
    );
});

test('een wijziging tijdens het lezen wordt gedetecteerd', function () {
    $hash = ($this->createReport)();

    expect(fn () => $this->reportService->readPublishedInventory(
        $this->reportIdentifier,
        $hash,
        function () {
            file_put_contents(
                $this->reportDirectory.'/report.txt',
                "Gewijzigd tijdens verwerking\n",
                FILE_APPEND,
            );
        },
    ))->toThrow(RuntimeException::class);
});

test('een uitzondering tijdens recordverwerking wordt doorgegeven', function () {
    $hash = ($this->createReport)();

    expect(fn () => $this->reportService->readPublishedInventory(
        $this->reportIdentifier,
        $hash,
        function () {
            throw new RuntimeException('Gesimuleerde verwerkingsfout');
        },
    ))->toThrow(
        RuntimeException::class,
        'Gesimuleerde verwerkingsfout',
    );
});
