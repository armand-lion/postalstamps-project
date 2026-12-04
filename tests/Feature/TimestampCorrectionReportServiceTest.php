<?php

use App\Services\TimestampCorrectionFileService;
use App\Services\TimestampCorrectionReportService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->reportStoragePath = storage_path(
        'app/private/timestamp-report-test-'.Str::uuid()
    );

    config([
        'timestamp-correction.storage_path' => $this->reportStoragePath,
    ]);

    $this->reportService = app(TimestampCorrectionReportService::class);

    $this->invokeReportMethod = function (string $method, ...$arguments) {
        return (new ReflectionMethod(
            $this->reportService,
            $method,
        ))->invoke($this->reportService, ...$arguments);
    };

    $this->reportIdentifier = (string) Str::uuid();

    $this->reportDirectory = ($this->invokeReportMethod)(
        'createTemporaryReportDirectory',
        $this->reportIdentifier,
    );

    $this->writeTestFile = function (string $filename, string $content) {
        $path = $this->reportDirectory.'/'.$filename;

        $handle = ($this->invokeReportMethod)(
            'openSecureFile',
            $path,
        );

        ($this->invokeReportMethod)(
            'writeFileContent',
            $handle,
            $content,
        );

        ($this->invokeReportMethod)(
            'finalizeFile',
            $handle,
        );

        return $path;
    };

    $this->createCompleteReport = function () {
        ($this->writeTestFile)(
            'inventory.jsonl',
            "{\"test\":true}\n",
        );

        ($this->writeTestFile)(
            'report.txt',
            "Testrapport\n",
        );

        $summary = [
            'schema_version' => 1,
            'report_uuid' => $this->reportIdentifier,
            'status' => 'complete',
            'integrity' => ($this->invokeReportMethod)(
                'buildIntegrityMetadata',
                $this->reportDirectory,
            ),
        ];

        ($this->invokeReportMethod)(
            'writeSummaryFile',
            $this->reportDirectory,
            $summary,
        );

        return ($this->invokeReportMethod)(
            'calculateSummaryHash',
            $this->reportDirectory,
        );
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

test('tijdelijke rapportagemappen hebben beveiligde toegangsrechten', function () {
    expect(fileperms($this->reportStoragePath) & 0777)
        ->toBe(0700)
        ->and(fileperms(dirname($this->reportDirectory)) & 0777)
        ->toBe(0700)
        ->and(fileperms($this->reportDirectory) & 0777)
        ->toBe(0700)
        ->and($this->reportDirectory)
        ->toEndWith('.partial');
});

test('rapportagebestanden hebben beveiligde toegangsrechten', function () {
    $path = ($this->writeTestFile)(
        'inventory.jsonl',
        "Testinhoud\n",
    );

    expect(fileperms($path) & 0777)
        ->toBe(0600)
        ->and(file_get_contents($path))
        ->toBe("Testinhoud\n");
});

test('bestaande rapportagebestanden worden niet overschreven', function () {
    $path = ($this->writeTestFile)(
        'inventory.jsonl',
        'Originele inhoud',
    );

    expect(fn () => ($this->writeTestFile)(
        'inventory.jsonl',
        'Gewijzigde inhoud',
    ))->toThrow(RuntimeException::class);

    expect(file_get_contents($path))
        ->toBe('Originele inhoud');
});

test('een bestaande tijdelijke rapportagemap wordt niet overschreven', function () {
    expect(fn () => ($this->invokeReportMethod)(
        'createTemporaryReportDirectory',
        $this->reportIdentifier,
    ))->toThrow(RuntimeException::class);
});

test('een ongeldige rapportidentificatie wordt geweigerd', function () {
    expect(fn () => ($this->invokeReportMethod)(
        'createTemporaryReportDirectory',
        '../ongeldig',
    ))->toThrow(RuntimeException::class);
});

test('rapportagebestanden met onveilige toegangsrechten worden geweigerd', function () {
    $path = ($this->writeTestFile)(
        'inventory.jsonl',
        'Testinhoud',
    );

    chmod($path, 0644);

    expect(fn () => ($this->invokeReportMethod)(
        'calculateFileMetadata',
        $path,
    ))->toThrow(RuntimeException::class);
});

test('symbolische links naar rapportagebestanden worden geweigerd', function () {
    $path = ($this->writeTestFile)(
        'inventory.jsonl',
        'Testinhoud',
    );

    $link = $this->reportDirectory.'/link.jsonl';

    expect(symlink($path, $link))->toBeTrue();

    expect(fn () => ($this->invokeReportMethod)(
        'calculateFileMetadata',
        $link,
    ))->toThrow(RuntimeException::class);
});

test('bestandsgrootte en SHA256-hash worden correct berekend', function () {
    $content = "Testinhoud met bijzondere tekens: é €\n";

    $path = ($this->writeTestFile)(
        'inventory.jsonl',
        $content,
    );

    $metadata = ($this->invokeReportMethod)(
        'calculateFileMetadata',
        $path,
    );

    expect($metadata)->toBe([
        'size_bytes' => strlen($content),
        'sha256' => hash('sha256', $content),
    ]);
});

test('ongeldige bestandsmetadata wordt geweigerd', function (array $metadata) {
    expect(fn () => app(TimestampCorrectionFileService::class)
        ->validateFileMetadata($metadata)
    )->toThrow(RuntimeException::class);
})->with([
    'ontbrekende metadata' => [[]],
    'negatieve bestandsgrootte' => [[
        'size_bytes' => -1,
        'sha256' => str_repeat('a', 64),
    ]],
    'bestandsgrootte als string' => [[
        'size_bytes' => '10',
        'sha256' => str_repeat('a', 64),
    ]],
    'ontbrekende hash' => [[
        'size_bytes' => 10,
    ]],
    'te korte hash' => [[
        'size_bytes' => 10,
        'sha256' => 'abc',
    ]],
    'ongeldige hashtekens' => [[
        'size_bytes' => 10,
        'sha256' => str_repeat('z', 64),
    ]],
]);

test('een volledig rapport doorstaat de integriteitscontrole', function () {
    $hash = ($this->createCompleteReport)();

    ($this->invokeReportMethod)(
        'ensureCompleteReportFiles',
        $this->reportDirectory,
    );

    $summary = ($this->invokeReportMethod)(
        'verifyCompleteReportIntegrity',
        $this->reportDirectory,
        $hash,
        $this->reportIdentifier,
    );

    expect($summary['report_uuid'])
        ->toBe($this->reportIdentifier)
        ->and($summary['status'])
        ->toBe('complete')
        ->and($summary['integrity']['algorithm'])
        ->toBe('sha256')
        ->and(strlen($hash))
        ->toBe(64);
});

test('een gewijzigde bestandsgrootte wordt gedetecteerd', function () {
    $hash = ($this->createCompleteReport)();

    file_put_contents(
        $this->reportDirectory.'/inventory.jsonl',
        "Extra inhoud\n",
        FILE_APPEND,
    );

    expect(fn () => ($this->invokeReportMethod)(
        'verifyCompleteReportIntegrity',
        $this->reportDirectory,
        $hash,
        $this->reportIdentifier,
    ))->toThrow(
        RuntimeException::class,
        'De bestandsgrootte komt niet overeen',
    );
});

test('gewijzigde bestandsinhoud met dezelfde grootte wordt gedetecteerd', function () {
    $hash = ($this->createCompleteReport)();

    $path = $this->reportDirectory.'/report.txt';

    $content = file_get_contents($path);

    file_put_contents(
        $path,
        str_repeat('X', strlen($content)),
    );

    expect(fn () => ($this->invokeReportMethod)(
        'verifyCompleteReportIntegrity',
        $this->reportDirectory,
        $hash,
        $this->reportIdentifier,
    ))->toThrow(
        RuntimeException::class,
        'De SHA256-hash komt niet overeen',
    );
});

test('een gewijzigde JSON-samenvatting wordt gedetecteerd', function () {
    $hash = ($this->createCompleteReport)();

    file_put_contents(
        $this->reportDirectory.'/summary.json',
        "\n",
        FILE_APPEND,
    );

    expect(fn () => ($this->invokeReportMethod)(
        'verifyCompleteReportIntegrity',
        $this->reportDirectory,
        $hash,
        $this->reportIdentifier,
    ))->toThrow(
        RuntimeException::class,
        'De SHA256-hash van de samenvatting komt niet overeen',
    );
});

test('een onjuiste verwachte rapporthash wordt geweigerd', function () {
    ($this->createCompleteReport)();

    expect(fn () => ($this->invokeReportMethod)(
        'verifyCompleteReportIntegrity',
        $this->reportDirectory,
        str_repeat('0', 64),
        $this->reportIdentifier,
    ))->toThrow(RuntimeException::class);
});

test('een afwijkende rapportidentificatie wordt geweigerd', function () {
    $hash = ($this->createCompleteReport)();

    expect(fn () => ($this->invokeReportMethod)(
        'verifyCompleteReportIntegrity',
        $this->reportDirectory,
        $hash,
        (string) Str::uuid(),
    ))->toThrow(
        RuntimeException::class,
        'De JSON-samenvatting is ongeldig of onvolledig',
    );
});

test('ongeldige rapportmetadata wordt geweigerd', function (
    string $key,
    mixed $value,
) {
    ($this->createCompleteReport)();

    $path = $this->reportDirectory.'/summary.json';

    $summary = json_decode(
        file_get_contents($path),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );

    $summary[$key] = $value;

    file_put_contents(
        $path,
        json_encode($summary, JSON_THROW_ON_ERROR),
    );

    $hash = hash_file('sha256', $path);

    expect(fn () => ($this->invokeReportMethod)(
        'verifyCompleteReportIntegrity',
        $this->reportDirectory,
        $hash,
        $this->reportIdentifier,
    ))->toThrow(RuntimeException::class);
})->with([
    'onjuiste schemaversie' => ['schema_version', 999],
    'onvolledig rapport' => ['status', 'partial'],
    'ontbrekende integriteit' => ['integrity', null],
    'ongeldig algoritme' => ['integrity', [
        'algorithm' => 'md5',
        'files' => [],
    ]],
    'onvolledige bestandslijst' => ['integrity', [
        'algorithm' => 'sha256',
        'files' => [],
    ]],
]);

test('ongeldige JSON wordt geweigerd ondanks een overeenkomende hash', function () {
    ($this->createCompleteReport)();

    $path = $this->reportDirectory.'/summary.json';

    file_put_contents($path, '{ongeldige-json');

    expect(fn () => ($this->invokeReportMethod)(
        'verifyCompleteReportIntegrity',
        $this->reportDirectory,
        hash_file('sha256', $path),
        $this->reportIdentifier,
    ))->toThrow(JsonException::class);
});

test('een ontbrekend rapportagebestand wordt gedetecteerd', function () {
    ($this->createCompleteReport)();

    unlink($this->reportDirectory.'/report.txt');

    expect(fn () => ($this->invokeReportMethod)(
        'ensureCompleteReportFiles',
        $this->reportDirectory,
    ))->toThrow(RuntimeException::class);
});

test('een onverwacht rapportagebestand wordt geweigerd', function () {
    ($this->createCompleteReport)();

    ($this->writeTestFile)(
        'onverwacht.txt',
        'Onverwachte inhoud',
    );

    expect(fn () => ($this->invokeReportMethod)(
        'ensureCompleteReportFiles',
        $this->reportDirectory,
    ))->toThrow(RuntimeException::class);
});

test('een gecontroleerd rapport wordt definitief gepubliceerd', function () {
    $hash = ($this->createCompleteReport)();

    ($this->invokeReportMethod)(
        'ensureCompleteReportFiles',
        $this->reportDirectory,
    );

    ($this->invokeReportMethod)(
        'verifyCompleteReportIntegrity',
        $this->reportDirectory,
        $hash,
        $this->reportIdentifier,
    );

    $finalPath = ($this->invokeReportMethod)(
        'publishReport',
        $this->reportDirectory,
        $this->reportIdentifier,
    );

    expect(is_dir($finalPath))
        ->toBeTrue()
        ->and(is_dir($this->reportDirectory))
        ->toBeFalse()
        ->and($finalPath)
        ->not->toEndWith('.partial')
        ->and(fileperms($finalPath) & 0777)
        ->toBe(0700);

    expect(hash_file('sha256', $finalPath.'/summary.json'))
        ->toBe($hash);
});

test('een bestaand definitief rapport wordt niet overschreven', function () {
    ($this->createCompleteReport)();

    $finalPath = dirname($this->reportDirectory)
        .'/'.$this->reportIdentifier;

    mkdir($finalPath, 0700);

    expect(fn () => ($this->invokeReportMethod)(
        'publishReport',
        $this->reportDirectory,
        $this->reportIdentifier,
    ))->toThrow(RuntimeException::class);

    expect(is_dir($finalPath))
        ->toBeTrue()
        ->and(is_dir($this->reportDirectory))
        ->toBeTrue();
});

test('publicatie vanuit een afwijkend tijdelijk pad wordt geweigerd', function () {
    ($this->createCompleteReport)();

    expect(fn () => ($this->invokeReportMethod)(
        'publishReport',
        $this->reportDirectory,
        (string) Str::uuid(),
    ))->toThrow(RuntimeException::class);

    expect(is_dir($this->reportDirectory))
        ->toBeTrue();
});
