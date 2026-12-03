<?php

use App\Enums\TimestampCorrectionBatchStatus;
use App\Enums\TimestampCorrectionClassification;
use App\Enums\TimestampCorrectionStatus;
use App\Models\TimestampCorrectionBatch;
use App\Models\TimestampCorrectionLog;
use App\Services\TimestampCorrectionApprovalDocumentService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->approvalStoragePath = storage_path(
        'app/private/timestamp-approval-document-test-'.Str::uuid()
    );

    config([
        'timestamp-correction.storage_path' => $this->approvalStoragePath,
    ]);

    $this->documentService = app(
        TimestampCorrectionApprovalDocumentService::class
    );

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
        'status' => TimestampCorrectionBatchStatus::Approved,
        'approved_by' => 'Testgoedkeurder',
        'approved_at' => '2026-12-02 12:00:00',
        'approval_notes' => 'Testgoedkeuring',
        'inventory_count' => 10,
        'selected_count' => 2,
        'approved_count' => 1,
        'skipped_count' => 1,
    ]);

    $this->batch->id = 1;

    $this->createLog = function (
        string $recordId,
        TimestampCorrectionStatus $status,
    ) {
        $log = new TimestampCorrectionLog([
            'timestamp_correction_batch_id' => 1,
            'table_name' => 'stamps',
            'record_key' => ['id' => $recordId],
            'column_name' => 'created_at',
            'identity_hash' => hash('sha256', 'identity-'.$recordId),
            'proposal_sha256' => hash('sha256', 'proposal-'.$recordId),
            'original_utc' => '2026-01-15 11:00:00',
            'original_unix_timestamp' => 1768474800,
            'proposed_utc' => '2026-01-15 12:00:00',
            'proposed_unix_timestamp' => 1768478400,
            'difference_seconds' => 3600,
            'classification' => TimestampCorrectionClassification::CorrectionRequired,
            'reason' => 'Fictief bewezen correctievoorstel',
            'status' => $status,
            'approval_notes' => $status === TimestampCorrectionStatus::Approved
                ? 'Testgoedkeuring'
                : null,
            'skip_reason' => $status === TimestampCorrectionStatus::Skipped
                ? 'Niet geselecteerd voor goedkeuring.'
                : null,
            'approved_at' => $status === TimestampCorrectionStatus::Approved
                ? '2026-12-02 12:00:00'
                : null,
            'skipped_at' => $status === TimestampCorrectionStatus::Skipped
                ? '2026-12-02 12:00:00'
                : null,
        ]);

        return $log;
    };

    $this->logs = [
        ($this->createLog)('1', TimestampCorrectionStatus::Approved),
        ($this->createLog)('2', TimestampCorrectionStatus::Skipped),
    ];

    $this->prepareDocuments = function () {
        return $this->documentService->prepareDocuments(
            $this->batch,
            $this->logs,
        );
    };

    $this->publishDocuments = function () {
        $prepared = ($this->prepareDocuments)();

        $path = $this->documentService->publishDocuments(
            $this->batch->uuid,
            $prepared['approval_sha256'],
        );

        return [
            ...$prepared,
            'final_path' => $path,
        ];
    };

    $this->readDocument = function (string $path) {
        return json_decode(
            file_get_contents($path.'/approval.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    };
});

afterEach(function () {
    if (
        isset($this->approvalStoragePath)
        && is_dir($this->approvalStoragePath)
    ) {
        File::deleteDirectory($this->approvalStoragePath);
    }
});

test('goedkeuringsdocumenten worden tijdelijk gegenereerd', function () {
    $result = ($this->prepareDocuments)();

    expect($result['temporary_path'])
        ->toEndWith('.partial')
        ->and(is_file($result['temporary_path'].'/approval.json'))
        ->toBeTrue()
        ->and(is_file($result['temporary_path'].'/approval.txt'))
        ->toBeTrue()
        ->and($result['batch_uuid'])
        ->toBe($this->batch->uuid)
        ->and($result['approved_count'])
        ->toBe(1)
        ->and($result['skipped_count'])
        ->toBe(1);
});

test('goedkeuringsmappen hebben beveiligde toegangsrechten', function () {
    $result = ($this->prepareDocuments)();

    expect(fileperms($this->approvalStoragePath) & 0777)
        ->toBe(0700)
        ->and(fileperms(dirname($result['temporary_path'])) & 0777)
        ->toBe(0700)
        ->and(fileperms($result['temporary_path']) & 0777)
        ->toBe(0700);
});

test('goedkeuringsbestanden hebben beveiligde toegangsrechten', function () {
    $result = ($this->prepareDocuments)();

    foreach (['approval.json', 'approval.txt'] as $filename) {
        expect(fileperms(
            $result['temporary_path'].'/'.$filename
        ) & 0777)->toBe(0600);
    }
});

test('het JSON document bevat de juiste batchgegevens', function () {
    $result = ($this->prepareDocuments)();

    $document = ($this->readDocument)($result['temporary_path']);

    expect($document['schema_version'])
        ->toBe(1)
        ->and($document['document_type'])
        ->toBe('timestamp_correction_approval')
        ->and($document['batch_uuid'])
        ->toBe($this->batch->uuid)
        ->and($document['database_name'])
        ->toBe($this->batch->database_name)
        ->and($document['report_identifier'])
        ->toBe($this->batch->report_identifier)
        ->and($document['report_sha256'])
        ->toBe($this->batch->report_sha256)
        ->and($document['approved_by'])
        ->toBe('Testgoedkeurder')
        ->and($document['approved_at'])
        ->toBe('2026-12-02 12:00:00')
        ->and($document['approval_notes'])
        ->toBe('Testgoedkeuring');
});

test('alle goedgekeurde en overgeslagen beslissingen worden vastgelegd', function () {
    $result = ($this->prepareDocuments)();

    $document = ($this->readDocument)($result['temporary_path']);

    $decisions = collect($document['decisions'])->keyBy('status');

    expect($document['inventory_count'])
        ->toBe(10)
        ->and($document['selected_count'])
        ->toBe(2)
        ->and($document['approved_count'])
        ->toBe(1)
        ->and($document['skipped_count'])
        ->toBe(1)
        ->and($decisions->count())
        ->toBe(2)
        ->and($decisions['approved']['record_key'])
        ->toBe(['id' => '1'])
        ->and($decisions['skipped']['record_key'])
        ->toBe(['id' => '2'])
        ->and($decisions['skipped']['skip_reason'])
        ->toBe('Niet geselecteerd voor goedkeuring.');
});

test('goedkeuringsbeslissingen worden deterministisch gesorteerd', function () {
    $result = ($this->prepareDocuments)();

    $document = ($this->readDocument)($result['temporary_path']);

    $identities = array_column(
        $document['decisions'],
        'identity_hash',
    );

    $sorted = $identities;

    sort($sorted, SORT_STRING);

    expect($identities)->toBe($sorted);
});

test('het leesbare document bevat de goedkeuringsbeslissingen', function () {
    $result = ($this->prepareDocuments)();

    $content = file_get_contents(
        $result['temporary_path'].'/approval.txt'
    );

    expect($content)
        ->toContain('GOEDKEURING HISTORISCHE TIMESTAMPCORRECTIES')
        ->toContain('Testgoedkeurder')
        ->toContain('Beslissing: Goedgekeurd')
        ->toContain('Beslissing: Overgeslagen')
        ->toContain('Er zijn hiermee nog geen historische timestamps gewijzigd.');
});

test('de documenthash en bestandsmetadata zijn correct', function () {
    $result = ($this->prepareDocuments)();

    $path = $result['temporary_path'];

    $document = ($this->readDocument)($path);

    expect($result['approval_sha256'])
        ->toBe(hash_file('sha256', $path.'/approval.json'))
        ->and($document['integrity']['algorithm'])
        ->toBe('sha256')
        ->and($document['integrity']['files']['approval.txt']['sha256'])
        ->toBe(hash_file('sha256', $path.'/approval.txt'))
        ->and($document['integrity']['files']['approval.txt']['size_bytes'])
        ->toBe(filesize($path.'/approval.txt'));
});

test('een ongeldige batch UUID wordt geweigerd', function () {
    $this->batch->uuid = '../ongeldig';

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);
});

test('een niet goedgekeurde batch wordt geweigerd', function () {
    $this->batch->status = TimestampCorrectionBatchStatus::Pending;

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);
});

test('ontbrekende goedkeuringsgegevens worden geweigerd', function (string $field) {
    $this->batch->{$field} = null;

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);
})->with([
    'approved_at',
    'approved_by',
]);

test('een afwijkende batchteller wordt geweigerd', function (string $field) {
    $this->batch->{$field} = 99;

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);
})->with([
    'selected_count',
    'approved_count',
    'skipped_count',
]);

test('een correctielog van een andere batch wordt geweigerd', function () {
    $this->logs[0]->timestamp_correction_batch_id = 99;

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);
});

test('een correctielog zonder geldige beslissing wordt geweigerd', function () {
    $this->logs[0]->status = TimestampCorrectionStatus::Pending;

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);
});

test('dubbele recordidentiteiten worden geweigerd', function () {
    $this->logs[1]->identity_hash = $this->logs[0]->identity_hash;

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);
});

test('een bestaande tijdelijke goedkeuringsmap wordt niet overschreven', function () {
    $result = ($this->prepareDocuments)();

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);

    expect(hash_file(
        'sha256',
        $result['temporary_path'].'/approval.json',
    ))->toBe($result['approval_sha256']);
});

test('tijdelijke documenten worden niet als definitieve goedkeuring geaccepteerd', function () {
    $result = ($this->prepareDocuments)();

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $result['approval_sha256'],
    ))->toThrow(RuntimeException::class);
});

test('gecontroleerde documenten worden definitief gepubliceerd', function () {
    $result = ($this->publishDocuments)();

    expect(is_dir($result['temporary_path']))
        ->toBeFalse()
        ->and(is_dir($result['final_path']))
        ->toBeTrue()
        ->and(is_file($result['final_path'].'/approval.json'))
        ->toBeTrue()
        ->and(is_file($result['final_path'].'/approval.txt'))
        ->toBeTrue();
});

test('gepubliceerde documenten kunnen opnieuw worden gevalideerd', function () {
    $result = ($this->publishDocuments)();

    $document = $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $result['approval_sha256'],
    );

    expect($document)
        ->toBe(($this->readDocument)($result['final_path']));
});

test('een bestaande definitieve goedkeuringsmap wordt niet overschreven', function () {
    $result = ($this->publishDocuments)();

    expect(fn () => ($this->prepareDocuments)())
        ->toThrow(RuntimeException::class);

    expect(hash_file(
        'sha256',
        $result['final_path'].'/approval.json',
    ))->toBe($result['approval_sha256']);
});

test('een onjuiste goedkeuringshash verhindert publicatie', function () {
    $result = ($this->prepareDocuments)();

    expect(fn () => $this->documentService->publishDocuments(
        $this->batch->uuid,
        str_repeat('f', 64),
    ))->toThrow(RuntimeException::class);

    expect(is_dir($result['temporary_path']))->toBeTrue();
});

test('gewijzigde tijdelijke documenten verhinderen publicatie', function (string $filename) {
    $result = ($this->prepareDocuments)();

    file_put_contents(
        $result['temporary_path'].'/'.$filename,
        'Gewijzigde inhoud',
        FILE_APPEND,
    );

    expect(fn () => $this->documentService->publishDocuments(
        $this->batch->uuid,
        $result['approval_sha256'],
    ))->toThrow(RuntimeException::class);

    expect(is_dir($result['temporary_path']))->toBeTrue();
})->with([
    'approval.json',
    'approval.txt',
]);

test('gewijzigde gepubliceerde documenten worden geweigerd', function (string $filename) {
    $result = ($this->publishDocuments)();

    file_put_contents(
        $result['final_path'].'/'.$filename,
        'Gewijzigde inhoud',
        FILE_APPEND,
    );

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $result['approval_sha256'],
    ))->toThrow(RuntimeException::class);
})->with([
    'approval.json',
    'approval.txt',
]);

test('ontbrekende goedkeuringsbestanden worden geweigerd', function (string $filename) {
    $result = ($this->publishDocuments)();

    unlink($result['final_path'].'/'.$filename);

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $result['approval_sha256'],
    ))->toThrow(RuntimeException::class);
})->with([
    'approval.json',
    'approval.txt',
]);

test('onverwachte bestanden in de goedkeuringsmap worden geweigerd', function () {
    $result = ($this->publishDocuments)();

    file_put_contents(
        $result['final_path'].'/onverwacht.txt',
        'Onverwachte inhoud',
    );

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $result['approval_sha256'],
    ))->toThrow(RuntimeException::class);
});

test('onveilige toegangsrechten van goedkeuringsbestanden worden geweigerd', function (string $filename) {
    $result = ($this->publishDocuments)();

    chmod($result['final_path'].'/'.$filename, 0644);

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $result['approval_sha256'],
    ))->toThrow(RuntimeException::class);
})->with([
    'approval.json',
    'approval.txt',
]);

test('symbolische links naar goedkeuringsbestanden worden geweigerd', function () {
    $result = ($this->publishDocuments)();

    $path = $result['final_path'].'/approval.txt';

    $target = $this->approvalStoragePath.'/target.txt';

    rename($path, $target);

    expect(symlink($target, $path))->toBeTrue();

    expect(fn () => $this->documentService->validatePublishedDocuments(
        $this->batch->uuid,
        $result['approval_sha256'],
    ))->toThrow(RuntimeException::class);
});
