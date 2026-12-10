<?php

namespace App\Services;

use App\Enums\TimestampCorrectionBatchStatus;
use App\Enums\TimestampCorrectionStatus;
use App\Models\TimestampCorrectionBatch;
use App\Models\TimestampCorrectionLog;
use Illuminate\Support\Str;
use RuntimeException;

class TimestampCorrectionApprovalDocumentService
{
    private const SCHEMA_VERSION = 1;

    private const JSON_FILENAME = 'approval.json';

    private const TEXT_FILENAME = 'approval.txt';

    public function __construct(
        private readonly TimestampCorrectionFileService $fileService,
    ) {}

    private function prepareStorage(): string
    {
        $storagePath = $this->fileService->getStoragePath();

        $this->fileService->createSecureDirectory($storagePath);

        $approvalPath = $storagePath.'/approvals';

        $this->fileService->createSecureDirectory($approvalPath);

        return $approvalPath;
    }

    private function validateBatchUuid(string $batchUuid): void
    {
        if (! Str::isUuid($batchUuid)) {
            throw new RuntimeException(
                __('De correctiebatch heeft een ongeldige UUID.')
            );
        }
    }

    private function createTemporaryDirectory(string $batchUuid): string
    {
        $this->validateBatchUuid($batchUuid);

        $storagePath = $this->prepareStorage();

        $finalPath = $storagePath.'/'.$batchUuid;
        $temporaryPath = $finalPath.'.partial';

        foreach ([$finalPath, $temporaryPath] as $path) {
            clearstatcache(true, $path);

            if (file_exists($path) || is_link($path)) {
                throw new RuntimeException(
                    __('Er bestaat al een goedkeuringsmap voor deze correctiebatch.')
                );
            }
        }

        if (! mkdir($temporaryPath, 0700)) {
            throw new RuntimeException(
                __('De tijdelijke goedkeuringsmap kon niet worden aangemaakt.')
            );
        }

        $this->fileService->ensurePathHasNoSymlinks(
            $temporaryPath,
        );

        $this->fileService->ensureSecureDirectoryPermissions(
            $temporaryPath,
        );

        return $temporaryPath;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDecision(
        TimestampCorrectionLog $log,
    ): array {
        if (! in_array($log->status, [
            TimestampCorrectionStatus::Approved,
            TimestampCorrectionStatus::Skipped,
        ], true)) {
            throw new RuntimeException(
                __('Het correctielog bevat geen geldige goedkeuringsbeslissing.')
            );
        }

        return [
            'identity_hash' => $log->identity_hash,
            'proposal_sha256' => $log->proposal_sha256,
            'table_name' => $log->table_name,
            'record_key' => $log->record_key,
            'column_name' => $log->column_name,
            'original_utc' => $log->original_utc->format('Y-m-d H:i:s'),
            'original_unix_timestamp' => $log->original_unix_timestamp,
            'proposed_utc' => $log->proposed_utc->format('Y-m-d H:i:s'),
            'proposed_unix_timestamp' => $log->proposed_unix_timestamp,
            'difference_seconds' => $log->difference_seconds,
            'classification' => $log->classification->value,
            'reason' => $log->reason,
            'status' => $log->status->value,
            'approval_notes' => $log->approval_notes,
            'skip_reason' => $log->skip_reason,
            'approved_at' => $log->approved_at?->format('Y-m-d H:i:s'),
            'skipped_at' => $log->skipped_at?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param  iterable<array-key, mixed>  $logs
     * @return array<string, mixed>
     */
    private function buildDocument(
        TimestampCorrectionBatch $batch,
        iterable $logs,
    ): array {
        if (
            ! in_array(
                $batch->status,
                [
                    TimestampCorrectionBatchStatus::Approved,
                    TimestampCorrectionBatchStatus::Executing,
                ],
                true,
            )
            || $batch->approved_at === null
            || ! is_string($batch->approved_by)
            || trim($batch->approved_by) === ''
        ) {
            throw new RuntimeException(
                __('De correctiebatch bevat geen geldige goedkeuring.')
            );
        }

        $decisions = [];
        $approvedCount = 0;
        $skippedCount = 0;

        foreach ($logs as $log) {
            if (
                ! $log instanceof TimestampCorrectionLog
                || (string) $log->timestamp_correction_batch_id
                    !== (string) $batch->getKey()
            ) {
                throw new RuntimeException(
                    __('Het correctielog behoort niet tot deze correctiebatch.')
                );
            }

            $decision = $this->buildDecision($log);

            $identityHash = $decision['identity_hash'];

            if (isset($decisions[$identityHash])) {
                throw new RuntimeException(
                    __('De goedkeuring bevat een dubbele recordidentiteit.')
                );
            }

            $decisions[$identityHash] = $decision;

            if ($log->status === TimestampCorrectionStatus::Approved) {
                $approvedCount++;
            } else {
                $skippedCount++;
            }
        }

        if (
            $approvedCount < 1
            || $approvedCount !== $batch->approved_count
            || $skippedCount !== $batch->skipped_count
            || count($decisions) !== $batch->selected_count
        ) {
            throw new RuntimeException(
                __('De goedkeuringsbeslissingen komen niet overeen met de batchtellers.')
            );
        }

        ksort($decisions, SORT_STRING);

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'document_type' => 'timestamp_correction_approval',
            'batch_uuid' => $batch->uuid,
            'connection_name' => $batch->connection_name,
            'database_name' => $batch->database_name,
            'database_version' => $batch->database_version,
            'application_timezone' => $batch->application_timezone,
            'database_session_timezone' => $batch->database_session_timezone,
            'source_timezone' => $batch->source_timezone,
            'git_commit' => $batch->git_commit,
            'report_identifier' => $batch->report_identifier,
            'report_sha256' => $batch->report_sha256,
            'report_schema_version' => $batch->schema_version,
            'approved_by' => $batch->approved_by,
            'approved_at' => $batch->approved_at->format('Y-m-d H:i:s'),
            'approval_notes' => $batch->approval_notes,
            'inventory_count' => $batch->inventory_count,
            'selected_count' => $batch->selected_count,
            'approved_count' => $approvedCount,
            'skipped_count' => $skippedCount,
            'decisions' => array_values($decisions),
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function buildTextDocument(array $document): string
    {
        $lines = [
            __('GOEDKEURING HISTORISCHE TIMESTAMPCORRECTIES'),
            str_repeat('=', 48),
            '',
            '',
            __('Batch UUID:').' '.$document['batch_uuid'],
            __('Databaseverbinding:').' '.$document['connection_name'],
            __('Database:').' '.$document['database_name'],
            __('Rapportidentificatie:').' '.$document['report_identifier'],
            __('Rapport SHA256:').' '.$document['report_sha256'],
            '',
            __('Goedgekeurd door:').' '.$document['approved_by'],
            __('Goedgekeurd op (UTC):').' '.$document['approved_at'],
            __('Opmerkingen:').' '.($document['approval_notes'] ?? '-'),
            '',
            __('Geïnventariseerd:').' '.$document['inventory_count'],
            __('Geselecteerd:').' '.$document['selected_count'],
            __('Goedgekeurd:').' '.$document['approved_count'],
            __('Overgeslagen:').' '.$document['skipped_count'],
            '',
            __('GOEDKEURINGSBESLISSINGEN'),
            str_repeat('-', 48),
        ];

        foreach ($document['decisions'] as $decision) {
            $lines[] = '';
            $lines[] = __('Identiteit:').' '.$decision['identity_hash'];
            $lines[] = __('Voorstel SHA256:').' '.$decision['proposal_sha256'];
            $lines[] = __('Tabel:').' '.$decision['table_name'];
            $lines[] = __('Record:').' '.$this->fileService->encodeJson(
                $decision['record_key'],
            );
            $lines[] = __('Kolom:').' '.$decision['column_name'];
            $lines[] = __('Oorspronkelijk (UTC):').' '.$decision['original_utc'];
            $lines[] = __('Voorgesteld (UTC):').' '.$decision['proposed_utc'];
            $lines[] = __('Verschil in seconden:').' '.$decision['difference_seconds'];
            $lines[] = __('Reden:').' '.$decision['reason'];
            $lines[] = __('Beslissing: ').match ($decision['status']) {
                'approved' => __('Goedgekeurd'),
                'skipped' => __('Overgeslagen'),
                default => throw new RuntimeException(
                    __('Ongeldige goedkeuringsbeslissing.')
                ),
            };
            $lines[] = __('Opmerkingen: ').($decision['approval_notes'] ?? '-');
            $lines[] = __('Overslagreden: ').($decision['skip_reason'] ?? '-');
            $lines[] = str_repeat('-', 48);
        }

        $lines[] = '';
        $lines[] = __('Dit document registreert uitsluitend de goedkeuring.');
        $lines[] = __('Er zijn hiermee nog geen historische timestamps gewijzigd.');

        return implode("\n", $lines)."\n";
    }

    private function writeDocument(
        string $path,
        string $content,
    ): void {
        $handle = $this->fileService->openSecureFile($path);

        try {
            $this->fileService->writeFileContent(
                $handle,
                $content,
            );
        } catch (\Throwable $exception) {
            fclose($handle);

            throw $exception;
        }

        $this->fileService->finalizeFile($handle);
    }

    /**
     * @param  iterable<array-key, mixed>  $logs
     * @return array<string, mixed>
     */
    public function prepareDocuments(
        TimestampCorrectionBatch $batch,
        iterable $logs,
    ): array {
        $this->validateBatchUuid($batch->uuid);

        $document = $this->buildDocument($batch, $logs);

        $temporaryPath = $this->createTemporaryDirectory(
            $batch->uuid,
        );

        $textPath = $temporaryPath.'/'.self::TEXT_FILENAME;
        $jsonPath = $temporaryPath.'/'.self::JSON_FILENAME;

        $this->writeDocument(
            $textPath,
            $this->buildTextDocument($document),
        );

        $document['integrity'] = [
            'algorithm' => 'sha256',
            'files' => [
                self::TEXT_FILENAME => $this->fileService
                    ->calculateFileMetadata($textPath),
            ],
        ];

        $this->writeDocument(
            $jsonPath,
            $this->fileService->encodeJson(
                $document,
                prettyPrint: true,
            )."\n",
        );

        $metadata = $this->fileService->calculateFileMetadata(
            $jsonPath,
        );

        $this->verifyDocumentIntegrity(
            $temporaryPath,
            $batch->uuid,
            $metadata['sha256'],
        );

        return [
            'batch_uuid' => $batch->uuid,
            'temporary_path' => $temporaryPath,
            'approval_sha256' => $metadata['sha256'],
            'approved_count' => $document['approved_count'],
            'skipped_count' => $document['skipped_count'],
        ];
    }

    private function ensureCompleteDocumentFiles(string $path): void
    {
        $this->fileService->ensurePathHasNoSymlinks($path);
        $this->fileService->ensureSecureDirectoryPermissions($path);

        $files = @scandir($path);

        if ($files === false) {
            throw new RuntimeException(
                __('De goedkeuringsmap kon niet worden gelezen.')
            );
        }

        $actualFiles = array_values(
            array_diff($files, ['.', '..']),
        );

        $expectedFiles = [
            self::JSON_FILENAME,
            self::TEXT_FILENAME,
        ];

        sort($actualFiles);
        sort($expectedFiles);

        if ($actualFiles !== $expectedFiles) {
            throw new RuntimeException(
                __('De goedkeuringsmap bevat ontbrekende of onverwachte bestanden.')
            );
        }

        foreach ($expectedFiles as $filename) {
            $this->fileService->ensureSecureFilePermissions(
                $path.'/'.$filename,
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function verifyDocumentIntegrity(
        string $path,
        string $batchUuid,
        string $expectedHash,
    ): array {
        $this->validateBatchUuid($batchUuid);

        if (preg_match('/\A[a-f0-9]{64}\z/', $expectedHash) !== 1) {
            throw new RuntimeException(
                __('De verwachte goedkeuringshash is ongeldig.')
            );
        }

        $this->ensureCompleteDocumentFiles($path);

        $jsonPath = $path.'/'.self::JSON_FILENAME;

        $content = @file_get_contents($jsonPath);

        if ($content === false) {
            throw new RuntimeException(
                __('Het JSON-goedkeuringsdocument kon niet worden gelezen.')
            );
        }

        if (! hash_equals($expectedHash, hash('sha256', $content))) {
            throw new RuntimeException(
                __('De SHA256-hash van het goedkeuringsdocument komt niet overeen.')
            );
        }

        $document = json_decode(
            $content,
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        if (
            ! is_array($document)
            || ($document['schema_version'] ?? null) !== self::SCHEMA_VERSION
            || ($document['document_type'] ?? null) !== 'timestamp_correction_approval'
            || ($document['batch_uuid'] ?? null) !== $batchUuid
        ) {
            throw new RuntimeException(
                __('Het goedkeuringsdocument bevat ongeldige documentmetadata.')
            );
        }

        $integrity = $document['integrity'] ?? null;

        if (
            ! is_array($integrity)
            || ($integrity['algorithm'] ?? null) !== 'sha256'
            || ! is_array($integrity['files'] ?? null)
            || array_keys($integrity['files']) !== [self::TEXT_FILENAME]
            || ! is_array($integrity['files'][self::TEXT_FILENAME])
        ) {
            throw new RuntimeException(
                __('Het goedkeuringsdocument bevat ongeldige integriteitsmetadata.')
            );
        }

        $this->fileService->verifyFileIntegrity(
            $path.'/'.self::TEXT_FILENAME,
            $integrity['files'][self::TEXT_FILENAME],
        );

        $metadata = $this->fileService->calculateFileMetadata(
            $jsonPath,
        );

        if (! hash_equals($expectedHash, $metadata['sha256'])) {
            throw new RuntimeException(
                __('Het goedkeuringsdocument is tijdens de verificatie gewijzigd.')
            );
        }

        return $document;
    }

    public function publishDocuments(
        string $batchUuid,
        string $expectedHash,
    ): string {
        $this->validateBatchUuid($batchUuid);

        $storagePath = $this->prepareStorage();

        $finalPath = $storagePath.'/'.$batchUuid;
        $temporaryPath = $finalPath.'.partial';

        $this->verifyDocumentIntegrity(
            $temporaryPath,
            $batchUuid,
            $expectedHash,
        );

        $this->fileService->ensurePathHasNoSymlinks(
            $finalPath,
        );

        clearstatcache(true, $finalPath);

        if (file_exists($finalPath) || is_link($finalPath)) {
            throw new RuntimeException(
                __('De definitieve goedkeuringsmap bestaat al.')
            );
        }

        if (! @rename($temporaryPath, $finalPath)) {
            throw new RuntimeException(
                __('De goedkeuringsdocumenten konden niet worden gepubliceerd.')
            );
        }

        $this->verifyDocumentIntegrity(
            $finalPath,
            $batchUuid,
            $expectedHash,
        );

        return $finalPath;
    }

    /**
     * @return array<string, mixed>
     */
    public function validatePartialDocuments(
        string $batchUuid,
        string $expectedHash,
    ): array {
        $this->validateBatchUuid($batchUuid);

        $storagePath = $this->fileService->getStoragePath();

        $approvalPath = $storagePath.'/approvals';
        $temporaryPath = $approvalPath.'/'.$batchUuid.'.partial';

        $this->fileService->ensurePathHasNoSymlinks(
            $temporaryPath,
        );

        $this->fileService->ensureSecureDirectoryPermissions(
            $storagePath,
        );

        $this->fileService->ensureSecureDirectoryPermissions(
            $approvalPath,
        );

        return $this->verifyDocumentIntegrity(
            $temporaryPath,
            $batchUuid,
            $expectedHash,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function validatePublishedDocuments(
        string $batchUuid,
        string $expectedHash,
    ): array {
        $this->validateBatchUuid($batchUuid);

        $storagePath = $this->fileService->getStoragePath();

        $approvalPath = $storagePath.'/approvals';
        $finalPath = $approvalPath.'/'.$batchUuid;

        $this->fileService->ensurePathHasNoSymlinks(
            $finalPath,
        );

        $this->fileService->ensureSecureDirectoryPermissions(
            $storagePath,
        );

        $this->fileService->ensureSecureDirectoryPermissions(
            $approvalPath,
        );

        return $this->verifyDocumentIntegrity(
            $finalPath,
            $batchUuid,
            $expectedHash,
        );
    }

    /**
     * @param  iterable<array-key, mixed>  $logs
     * @return array<string, mixed>
     */
    public function validatePartialApprovedBatch(
        TimestampCorrectionBatch $batch,
        iterable $logs,
    ): array {
        $document = $this->validatePartialDocuments(
            $batch->uuid,
            $batch->approval_sha256,
        );

        $actualDocument = $document;

        unset($actualDocument['integrity']);

        if ($actualDocument !== $this->buildDocument($batch, $logs)) {
            throw new RuntimeException(
                __('Het tijdelijke goedkeuringsdocument komt niet overeen met de geregistreerde correctiebatch en correctielogs.')
            );
        }

        return $document;
    }

    /**
     * @param  iterable<array-key, mixed>  $logs
     * @return array<string, mixed>
     */
    public function validateApprovedBatch(
        TimestampCorrectionBatch $batch,
        iterable $logs,
    ): array {
        if (
            ! is_string($batch->approval_sha256)
            || ! preg_match(
                '/^[a-f0-9]{64}$/D',
                $batch->approval_sha256,
            )
        ) {
            throw new RuntimeException(
                __('De opgeslagen goedkeuringshash ontbreekt of is ongeldig.')
            );
        }

        $publishedDocument = $this->validatePublishedDocuments(
            $batch->uuid,
            $batch->approval_sha256,
        );

        $expectedDocument = $this->buildDocument(
            $batch,
            $logs,
        );

        $actualDocument = $publishedDocument;

        unset($actualDocument['integrity']);

        if ($actualDocument !== $expectedDocument) {
            throw new RuntimeException(
                __('Het goedkeuringsdocument komt inhoudelijk niet overeen met de geregistreerde correctiebatch en correctielogs.')
            );
        }

        return $publishedDocument;
    }

    /**
     * @param  iterable<array-key, mixed>  $logs
     * @return array<string, mixed>
     */
    public function validateAppliedBatch(
        TimestampCorrectionBatch $batch,
        iterable $logs,
    ): array {
        if (! in_array($batch->status, [
            TimestampCorrectionBatchStatus::Applied,
            TimestampCorrectionBatchStatus::Reverting,
        ], true)) {
            throw new RuntimeException(
                __('Alleen uitgevoerde correctiebatches komen in aanmerking voor historische goedkeuringsvalidatie.')
            );
        }

        $historicalBatch = clone $batch;

        $historicalBatch->status =
            TimestampCorrectionBatchStatus::Approved;

        $historicalLogs = [];

        foreach ($logs as $log) {
            if (
                ! $log instanceof TimestampCorrectionLog
                || ! in_array($log->status, [
                    TimestampCorrectionStatus::Applied,
                    TimestampCorrectionStatus::Skipped,
                ], true)
            ) {
                throw new RuntimeException(
                    __('Het correctielog bevat geen geldige historische goedkeuringsbeslissing.')
                );
            }

            $historicalLog = clone $log;

            if ($historicalLog->status === TimestampCorrectionStatus::Applied) {
                $historicalLog->status =
                    TimestampCorrectionStatus::Approved;
            }

            $historicalLogs[] = $historicalLog;
        }

        return $this->validateApprovedBatch(
            $historicalBatch,
            $historicalLogs,
        );
    }
}
