<?php

use App\Enums\TimestampCorrectionBatchStatus;
use App\Models\TimestampCorrectionBatch;
use App\Services\TimestampCorrectionCancellationDocumentService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->cancellationStoragePath = storage_path(
        'app/private/timestamp-cancellation-document-test-'.Str::uuid()
    );

    config([
        'timestamp-correction.storage_path' => $this->cancellationStoragePath,
    ]);

    $this->documentService = app(
        TimestampCorrectionCancellationDocumentService::class
    );

    $this->previousStatus = TimestampCorrectionBatchStatus::Approved;

    $this->batch = new TimestampCorrectionBatch([
        'uuid' => (string) Str::uuid(),
        'connection_name' => 'timestamp_test',
        'database_name' => 'postzegels_timestamp_test',
        'database_version' => '10.11.14-MariaDB',
        'application_timezone' => 'UTC',
        'database_session_timezone' => '+00:00',
        'source_timezone' => 'Europe/Amsterdam',
        'git_commit' => str_repeat('a', 40),
        'report_identifier' => (string) Str::uuid(),
        'report_sha256' => str_repeat('b', 64),
        'schema_version' => 1,
        'status' => TimestampCorrectionBatchStatus::Cancelled,
        'approved_by' => 'Testgoedkeurder',
        'approved_at' => '2026-12-02 12:00:00',
        'approval_sha256' => str_repeat('c', 64),
        'approval_notes' => 'Testgoedkeuring',
        'cancelled_by' => 'Testannuleerder',
        'cancelled_at' => '2026-12-02 13:00:00',
        'cancellation_reason' => 'Testannulering',
        'inventory_count' => 10,
        'selected_count' => 2,
        'approved_count' => 1,
        'skipped_count' => 1,
        'applied_count' => 0,
        'reverted_count' => 0,
    ]);

    $this->prepareDocuments = function () {
        return $this->documentService->prepareDocuments(
            $this->batch,
            $this->previousStatus,
        );
    };

    $this->publishDocuments = function () {
        $prepared = ($this->prepareDocuments)();

        $path = $this->documentService->publishDocuments(
            $this->batch->uuid,
            $prepared['cancellation_sha256'],
        );

        return [
            ...$prepared,
            'final_path' => $path,
        ];
    };

    $this->readDocument = function (string $path) {
        return json_decode(
            file_get_contents($path.'/cancellation.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    };
});

afterEach(function () {
    if (
        isset($this->cancellationStoragePath)
        && is_dir($this->cancellationStoragePath)
    ) {
        File::deleteDirectory($this->cancellationStoragePath);
    }
});

test('annuleringsdocumenten worden eerst tijdelijk aangemaakt', function () {
    $prepared = ($this->prepareDocuments)();

    expect($prepared['batch_uuid'])
        ->toBe($this->batch->uuid)
        ->and($prepared['temporary_path'])
        ->toEndWith('.partial')
        ->and(is_file($prepared['temporary_path'].'/cancellation.json'))
        ->toBeTrue()
        ->and(is_file($prepared['temporary_path'].'/cancellation.txt'))
        ->toBeTrue()
        ->and(is_dir($this->cancellationStoragePath.'/cancellations/'.$this->batch->uuid))
        ->toBeFalse();
});

test('het annuleringsdocument bevat de volledige batchmetadata', function () {
    $prepared = ($this->prepareDocuments)();

    $document = ($this->readDocument)($prepared['temporary_path']);

    expect($document['schema_version'])
        ->toBe(1)
        ->and($document['document_type'])
        ->toBe('timestamp_correction_cancellation')
        ->and($document['batch_uuid'])
        ->toBe($this->batch->uuid)
        ->and($document['connection_name'])
        ->toBe('timestamp_test')
        ->and($document['database_name'])
        ->toBe('postzegels_timestamp_test')
        ->and($document['application_timezone'])
        ->toBe('UTC')
        ->and($document['database_session_timezone'])
        ->toBe('+00:00')
        ->and($document['report_identifier'])
        ->toBe($this->batch->report_identifier)
        ->and($document['report_sha256'])
        ->toBe($this->batch->report_sha256)
        ->and($document['previous_status'])
        ->toBe('approved')
        ->and($document['status'])
        ->toBe('cancelled')
        ->and($document['approved_by'])
        ->toBe('Testgoedkeurder')
        ->and($document['approval_sha256'])
        ->toBe(str_repeat('c', 64))
        ->and($document['cancelled_by'])
        ->toBe('Testannuleerder')
        ->and($document['cancelled_at'])
        ->toBe('2026-12-02 13:00:00')
        ->and($document['cancellation_reason'])
        ->toBe('Testannulering')
        ->and($document['inventory_count'])
        ->toBe(10)
        ->and($document['selected_count'])
        ->toBe(2)
        ->and($document['approved_count'])
        ->toBe(1)
        ->and($document['skipped_count'])
        ->toBe(1)
        ->and($document['applied_count'])
        ->toBe(0)
        ->and($document['reverted_count'])
        ->toBe(0);
});

test('een geregistreerde batch krijgt een annuleringsdocument zonder goedkeuringsgegevens', function () {
    $this->previousStatus = TimestampCorrectionBatchStatus::Pending;

    $this->batch->fill([
        'approved_by' => null,
        'approved_at' => null,
        'approval_sha256' => null,
        'approval_notes' => null,
        'approved_count' => 0,
        'skipped_count' => 0,
    ]);

    $prepared = ($this->prepareDocuments)();

    $document = ($this->readDocument)($prepared['temporary_path']);

    expect($document['previous_status'])
        ->toBe('pending')
        ->and($document['status'])
        ->toBe('cancelled')
        ->and($document['approved_by'])
        ->toBeNull()
        ->and($document['approved_at'])
        ->toBeNull()
        ->and($document['approval_sha256'])
        ->toBeNull()
        ->and($document['approved_count'])
        ->toBe(0)
        ->and($document['skipped_count'])
        ->toBe(0);
});

test('het tekstbestand bevat de belangrijkste annuleringsgegevens', function () {
    $prepared = ($this->prepareDocuments)();

    $content = file_get_contents(
        $prepared['temporary_path'].'/cancellation.txt'
    );

    expect($content)
        ->toContain('ANNULERING HISTORISCHE TIMESTAMPCORRECTIES')
        ->toContain($this->batch->uuid)
        ->toContain('Testannuleerder')
        ->toContain('Testannulering')
        ->toContain('2026-12-02 13:00:00')
        ->toContain('Er zijn hiermee geen historische timestamps gewijzigd.');
});

test('de integriteitshashes en bestandsgrootte zijn correct', function () {
    $prepared = ($this->prepareDocuments)();

    $path = $prepared['temporary_path'];

    $document = ($this->readDocument)($path);

    $metadata = $document['integrity']['files']['cancellation.txt'];

    expect($document['integrity']['algorithm'])
        ->toBe('sha256')
        ->and($prepared['cancellation_sha256'])
        ->toBe(hash_file('sha256', $path.'/cancellation.json'))
        ->and($metadata['sha256'])
        ->toBe(hash_file('sha256', $path.'/cancellation.txt'))
        ->and($metadata['size_bytes'])
        ->toBe(filesize($path.'/cancellation.txt'));
});

test('annuleringsdocumenten krijgen veilige bestandsrechten', function () {
    $prepared = ($this->prepareDocuments)();

    $path = $prepared['temporary_path'];

    expect(fileperms($this->cancellationStoragePath) & 0777)
        ->toBe(0700)
        ->and(fileperms($this->cancellationStoragePath.'/cancellations') & 0777)
        ->toBe(0700)
        ->and(fileperms($path) & 0777)
        ->toBe(0700)
        ->and(fileperms($path.'/cancellation.json') & 0777)
        ->toBe(0600)
        ->and(fileperms($path.'/cancellation.txt') & 0777)
        ->toBe(0600);
});

test('annuleringsdocumenten worden definitief gepubliceerd', function () {
    $published = ($this->publishDocuments)();

    expect(is_dir($published['final_path']))
        ->toBeTrue()
        ->and(is_dir($published['temporary_path']))
        ->toBeFalse()
        ->and(is_file($published['final_path'].'/cancellation.json'))
        ->toBeTrue()
        ->and(is_file($published['final_path'].'/cancellation.txt'))
        ->toBeTrue();
});

test('gepubliceerde annuleringsdocumenten kunnen worden gevalideerd', function () {
    $published = ($this->publishDocuments)();

    $document = $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $published['cancellation_sha256'],
    );

    expect($document['batch_uuid'])
        ->toBe($this->batch->uuid)
        ->and($document['status'])
        ->toBe('cancelled');
});

test('een ongeldige oorspronkelijke status verhindert documentgeneratie', function (
    TimestampCorrectionBatchStatus $status,
) {
    $this->previousStatus = $status;

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);
})->with([
    TimestampCorrectionBatchStatus::Cancelled,
    TimestampCorrectionBatchStatus::Executing,
    TimestampCorrectionBatchStatus::Applied,
    TimestampCorrectionBatchStatus::Failed,
    TimestampCorrectionBatchStatus::Reverting,
    TimestampCorrectionBatchStatus::Reverted,
]);

test('een niet geannuleerde batch verhindert documentgeneratie', function () {
    $this->batch->status = TimestampCorrectionBatchStatus::Approved;

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);
});

test('ontbrekende annuleringsgegevens verhinderen documentgeneratie', function (
    string $field,
    mixed $value,
) {
    $this->batch->{$field} = $value;

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);
})->with([
    'ontbrekend tijdstip' => ['cancelled_at', null],
    'ontbrekende verantwoordelijke' => ['cancelled_by', null],
    'lege verantwoordelijke' => ['cancelled_by', '   '],
    'ontbrekende reden' => ['cancellation_reason', null],
    'lege reden' => ['cancellation_reason', '   '],
]);

test('uitgevoerde of teruggedraaide correcties verhinderen documentgeneratie', function (
    string $field,
) {
    $this->batch->{$field} = 1;

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);
})->with([
    'applied_count',
    'reverted_count',
]);

test('ontbrekende goedkeuringsgegevens verhinderen documentgeneratie', function (
    string $field,
    mixed $value,
) {
    $this->batch->{$field} = $value;

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);
})->with([
    'ontbrekende goedkeurder' => ['approved_by', null],
    'ontbrekend goedkeuringstijdstip' => ['approved_at', null],
    'ontbrekende goedkeuringshash' => ['approval_sha256', null],
    'ongeldige goedkeuringshash' => ['approval_sha256', 'ongeldig'],
]);

test('onverwachte goedkeuringsgegevens bij een geregistreerde batch worden geweigerd', function () {
    $this->previousStatus = TimestampCorrectionBatchStatus::Pending;

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);
});

test('een ongeldige batch UUID verhindert documentgeneratie', function () {
    $this->batch->uuid = 'ongeldige-uuid';

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);
});

test('een bestaande tijdelijke annuleringsmap wordt niet overschreven', function () {
    $prepared = ($this->prepareDocuments)();

    $before = hash_file(
        'sha256',
        $prepared['temporary_path'].'/cancellation.json',
    );

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);

    expect(hash_file(
        'sha256',
        $prepared['temporary_path'].'/cancellation.json',
    ))->toBe($before);
});

test('een bestaande definitieve annuleringsmap wordt niet overschreven', function () {
    $published = ($this->publishDocuments)();

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);

    expect(hash_file(
        'sha256',
        $published['final_path'].'/cancellation.json',
    ))->toBe($published['cancellation_sha256']);
});

test('een tijdelijke annuleringsmap geldt niet als gepubliceerd document', function () {
    $prepared = ($this->prepareDocuments)();

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $prepared['cancellation_sha256'],
    ))->toThrow(RuntimeException::class);
});

test('een gewijzigde tijdelijke documentinhoud verhindert publicatie', function (
    string $filename,
) {
    $prepared = ($this->prepareDocuments)();

    file_put_contents(
        $prepared['temporary_path'].'/'.$filename,
        'Gewijzigde inhoud',
        FILE_APPEND,
    );

    expect(fn () => $this->documentService->publishDocuments(
        $this->batch->uuid,
        $prepared['cancellation_sha256'],
    ))->toThrow(RuntimeException::class);

    expect(is_dir($prepared['temporary_path']))
        ->toBeTrue();
})->with([
    'cancellation.json',
    'cancellation.txt',
]);

test('gewijzigde gepubliceerde documenten worden geweigerd', function (
    string $filename,
) {
    $published = ($this->publishDocuments)();

    file_put_contents(
        $published['final_path'].'/'.$filename,
        'Gewijzigde inhoud',
        FILE_APPEND,
    );

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $published['cancellation_sha256'],
    ))->toThrow(RuntimeException::class);
})->with([
    'cancellation.json',
    'cancellation.txt',
]);

test('ontbrekende annuleringsbestanden worden geweigerd', function (
    string $filename,
) {
    $published = ($this->publishDocuments)();

    unlink($published['final_path'].'/'.$filename);

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $published['cancellation_sha256'],
    ))->toThrow(RuntimeException::class);
})->with([
    'cancellation.json',
    'cancellation.txt',
]);

test('onverwachte bestanden in een annuleringsmap worden geweigerd', function () {
    $published = ($this->publishDocuments)();

    file_put_contents(
        $published['final_path'].'/onverwacht.txt',
        'Onverwacht bestand',
    );

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $published['cancellation_sha256'],
    ))->toThrow(RuntimeException::class);
});

test('een ongeldige of afwijkende integriteitshash wordt geweigerd', function (
    string $hash,
) {
    $published = ($this->publishDocuments)();

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $hash,
    ))->toThrow(RuntimeException::class);
})->with([
    'ongeldige hash' => ['ongeldig'],
    'afwijkende hash' => [str_repeat('f', 64)],
]);

test('onveilige bestandsrechten worden geweigerd', function () {
    $published = ($this->publishDocuments)();

    $path = $published['final_path'].'/cancellation.json';

    chmod($path, 0644);

    clearstatcache(true, $path);

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $published['cancellation_sha256'],
    ))->toThrow(RuntimeException::class);
});

test('onveilige maprechten worden geweigerd', function () {
    $published = ($this->publishDocuments)();

    chmod($published['final_path'], 0755);

    clearstatcache(true, $published['final_path']);

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $published['cancellation_sha256'],
    ))->toThrow(RuntimeException::class);
});

test('een symbolische koppeling naar een annuleringsbestand wordt geweigerd', function () {
    $published = ($this->publishDocuments)();

    $path = $published['final_path'].'/cancellation.txt';

    $target = $this->cancellationStoragePath.'/linked-document.txt';

    rename($path, $target);

    symlink($target, $path);

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $published['cancellation_sha256'],
    ))->toThrow(RuntimeException::class);
});

test('een symbolische koppeling naar een annuleringsmap wordt geweigerd', function () {
    $published = ($this->publishDocuments)();

    $target = $this->cancellationStoragePath.'/linked-directory';

    rename($published['final_path'], $target);

    symlink($target, $published['final_path']);

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $published['cancellation_sha256'],
    ))->toThrow(RuntimeException::class);
});
