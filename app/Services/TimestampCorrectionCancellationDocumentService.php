<?php

namespace App\Services;

use App\Enums\TimestampCorrectionBatchStatus;
use App\Models\TimestampCorrectionBatch;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class TimestampCorrectionCancellationDocumentService
{
    private const SCHEMA_VERSION = 1;

    private const JSON_FILENAME = 'cancellation.json';

    private const TEXT_FILENAME = 'cancellation.txt';

    public function __construct(
        private readonly TimestampCorrectionFileService $fileService,
    ) {}

    private function prepareStorage(): string
    {
        $storagePath = $this->fileService->getStoragePath();

        $this->fileService->createSecureDirectory($storagePath);

        $cancellationPath = $storagePath.'/cancellations';

        $this->fileService->createSecureDirectory($cancellationPath);

        return $cancellationPath;
    }

    private function validateBatchUuid(string $batchUuid): void
    {
        if (! Str::isUuid($batchUuid)) {
            throw new RuntimeException(
                'Ongeldige UUID voor de geannuleerde correctiebatch.'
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
            $this->fileService->ensurePathHasNoSymlinks($path);

            if (file_exists($path) || is_link($path)) {
                throw new RuntimeException(
                    'Er bestaat al een annuleringsmap voor deze batch.'
                );
            }
        }

        $this->fileService->createSecureDirectory($temporaryPath);

        return $temporaryPath;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDocument(
        TimestampCorrectionBatch $batch,
        TimestampCorrectionBatchStatus $previousStatus,
    ): array {
        if (
            ! $previousStatus->canTransitionTo(
                TimestampCorrectionBatchStatus::Cancelled
            )
            || $batch->status !== TimestampCorrectionBatchStatus::Cancelled
        ) {
            throw new RuntimeException(
                'Ongeldige statusovergang voor het annuleringsdocument.'
            );
        }

        if (
            $batch->cancelled_at === null
            || trim((string) $batch->cancelled_by) === ''
            || trim((string) $batch->cancellation_reason) === ''
        ) {
            throw new RuntimeException(
                'De verplichte annuleringsgegevens ontbreken.'
            );
        }

        if (
            $batch->applied_count !== 0
            || $batch->reverted_count !== 0
        ) {
            throw new RuntimeException(
                'Een batch met uitgevoerde correcties kan niet worden geannuleerd.'
            );
        }

        if (
            $previousStatus === TimestampCorrectionBatchStatus::Approved
            && (
                $batch->approved_at === null
                || trim((string) $batch->approved_by) === ''
                || ! preg_match(
                    '/^[a-f0-9]{64}$/D',
                    (string) $batch->approval_sha256,
                )
            )
        ) {
            throw new RuntimeException(
                'De oorspronkelijke goedkeuringsgegevens ontbreken.'
            );
        }

        if (
            $previousStatus === TimestampCorrectionBatchStatus::Pending
            && (
                $batch->approval_sha256 !== null
                || $batch->approved_at !== null
                || $batch->approved_by !== null
                || $batch->approved_count !== 0
                || $batch->skipped_count !== 0
            )
        ) {
            throw new RuntimeException(
                'De geregistreerde batch bevat onverwachte goedkeuringsgegevens.'
            );
        }

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'document_type' => 'timestamp_correction_cancellation',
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
            'previous_status' => $previousStatus->value,
            'status' => $batch->status->value,
            'approved_by' => $batch->approved_by,
            'approved_at' => $batch->approved_at?->format('Y-m-d H:i:s'),
            'approval_sha256' => $batch->approval_sha256,
            'cancelled_by' => $batch->cancelled_by,
            'cancelled_at' => $batch->cancelled_at->format('Y-m-d H:i:s'),
            'cancellation_reason' => $batch->cancellation_reason,
            'inventory_count' => $batch->inventory_count,
            'selected_count' => $batch->selected_count,
            'approved_count' => $batch->approved_count,
            'skipped_count' => $batch->skipped_count,
            'applied_count' => $batch->applied_count,
            'reverted_count' => $batch->reverted_count,
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function buildTextDocument(array $document): string
    {
        $lines = [
            'ANNULERING HISTORISCHE TIMESTAMPCORRECTIES',
            str_repeat('=', 55),
            '',
            'Batch UUID: '.$document['batch_uuid'],
            'Databaseverbinding: '.$document['connection_name'],
            'Database: '.$document['database_name'],
            'Databaseversie: '.$document['database_version'],
            'Rapportidentificatie: '.$document['report_identifier'],
            'Rapporthash: '.$document['report_sha256'],
            '',
            'STATUSOVERGANG',
            str_repeat('-', 55),
            'Oorspronkelijke status: '.$document['previous_status'],
            'Nieuwe status: '.$document['status'],
            '',
            'OORSPRONKELIJKE GOEDKEURING',
            str_repeat('-', 55),
            'Goedgekeurd door: '.($document['approved_by'] ?? 'Niet van toepassing'),
            'Goedgekeurd op (UTC): '.($document['approved_at'] ?? 'Niet van toepassing'),
            'Goedkeuringshash: '.($document['approval_sha256'] ?? 'Niet van toepassing'),
            '',
            'ANNULERING',
            str_repeat('-', 55),
            'Geannuleerd door: '.$document['cancelled_by'],
            'Geannuleerd op (UTC): '.$document['cancelled_at'],
            'Reden: '.$document['cancellation_reason'],
            '',
            'REGISTRATIEOVERZICHT',
            str_repeat('-', 55),
            'Geïnventariseerd: '.$document['inventory_count'],
            'Geselecteerd: '.$document['selected_count'],
            'Goedgekeurd: '.$document['approved_count'],
            'Overgeslagen: '.$document['skipped_count'],
            'Uitgevoerd: '.$document['applied_count'],
            'Teruggedraaid: '.$document['reverted_count'],
            '',
            'CONCLUSIE',
            str_repeat('-', 55),
            'Deze correctiebatch is definitief geannuleerd.',
            'De oorspronkelijke correctielogs blijven behouden.',
            'Eventuele goedkeuringsdocumenten blijven behouden.',
            'Er zijn hiermee geen historische timestamps gewijzigd.',
            '',
        ];

        return implode("\n", $lines);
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
        } catch (Throwable $exception) {
            fclose($handle);

            throw $exception;
        }

        $this->fileService->finalizeFile($handle);
    }

    private function ensureCompleteDocumentFiles(string $path): void
    {
        $this->fileService->ensurePathHasNoSymlinks($path);

        $this->fileService->ensureSecureDirectoryPermissions($path);

        $entries = scandir($path);

        if ($entries === false) {
            throw new RuntimeException(
                'De annuleringsmap kon niet worden gelezen.'
            );
        }

        $files = array_values(
            array_diff($entries, ['.', '..'])
        );

        sort($files, SORT_STRING);

        if ($files !== [
            self::JSON_FILENAME,
            self::TEXT_FILENAME,
        ]) {
            throw new RuntimeException(
                'De annuleringsmap bevat ontbrekende of onverwachte bestanden.'
            );
        }

        foreach ($files as $filename) {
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

        if (! preg_match('/^[a-f0-9]{64}$/D', $expectedHash)) {
            throw new RuntimeException(
                'Ongeldige integriteitshash voor de annulering.'
            );
        }

        $this->ensureCompleteDocumentFiles($path);

        $jsonPath = $path.'/'.self::JSON_FILENAME;

        $content = file_get_contents($jsonPath);

        if (
            $content === false
            || ! hash_equals(
                $expectedHash,
                hash('sha256', $content),
            )
        ) {
            throw new RuntimeException(
                'De integriteit van het annuleringsdocument is ongeldig.'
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
            || ($document['document_type'] ?? null)
                !== 'timestamp_correction_cancellation'
            || ($document['batch_uuid'] ?? null) !== $batchUuid
            || ($document['status'] ?? null)
                !== TimestampCorrectionBatchStatus::Cancelled->value
            || ! in_array(
                $document['previous_status'] ?? null,
                [
                    TimestampCorrectionBatchStatus::Pending->value,
                    TimestampCorrectionBatchStatus::Approved->value,
                ],
                true,
            )
        ) {
            throw new RuntimeException(
                'Ongeldige metadata in het annuleringsdocument.'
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
                'Ongeldige integriteitsmetadata voor de annulering.'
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
                'Het annuleringsdocument is tijdens de controle gewijzigd.'
            );
        }

        return $document;
    }

    /**
     * @return array<string, mixed>
     */
    public function prepareDocuments(
        TimestampCorrectionBatch $batch,
        TimestampCorrectionBatchStatus $previousStatus,
    ): array {
        $this->validateBatchUuid($batch->uuid);

        $document = $this->buildDocument(
            $batch,
            $previousStatus,
        );

        $temporaryPath = $this->createTemporaryDirectory(
            $batch->uuid,
        );

        $textPath = $temporaryPath.'/'.self::TEXT_FILENAME;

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

        $jsonPath = $temporaryPath.'/'.self::JSON_FILENAME;

        $this->writeDocument(
            $jsonPath,
            $this->fileService->encodeJson($document, true)."\n",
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
            'cancellation_sha256' => $metadata['sha256'],
        ];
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

        $this->fileService->ensurePathHasNoSymlinks($finalPath);

        if (file_exists($finalPath) || is_link($finalPath)) {
            throw new RuntimeException(
                'De definitieve annuleringsmap bestaat al.'
            );
        }

        if (! rename($temporaryPath, $finalPath)) {
            throw new RuntimeException(
                'De annuleringsdocumenten konden niet worden gepubliceerd.'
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

        $cancellationPath = $storagePath.'/cancellations';
        $temporaryPath = $cancellationPath.'/'.$batchUuid.'.partial';

        $this->fileService->ensurePathHasNoSymlinks(
            $temporaryPath,
        );

        $this->fileService->ensureSecureDirectoryPermissions(
            $storagePath,
        );

        $this->fileService->ensureSecureDirectoryPermissions(
            $cancellationPath,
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

        $cancellationPath = $storagePath.'/cancellations';

        $finalPath = $cancellationPath.'/'.$batchUuid;

        $this->fileService->ensurePathHasNoSymlinks($finalPath);

        $this->fileService->ensureSecureDirectoryPermissions(
            $storagePath,
        );

        $this->fileService->ensureSecureDirectoryPermissions(
            $cancellationPath,
        );

        return $this->verifyDocumentIntegrity(
            $finalPath,
            $batchUuid,
            $expectedHash,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function validateCancelledBatch(
        TimestampCorrectionBatch $batch,
        bool $partial = false,
    ): array {
        $document = $partial
            ? $this->validatePartialDocuments(
                $batch->uuid,
                $batch->cancellation_sha256,
            )
            : $this->validatePublishedDocuments(
                $batch->uuid,
                $batch->cancellation_sha256,
            );

        $previousStatus = $batch->approved_at === null
            ? TimestampCorrectionBatchStatus::Pending
            : TimestampCorrectionBatchStatus::Approved;

        $expectedDocument = $this->buildDocument(
            $batch,
            $previousStatus,
        );

        $actualDocument = $document;

        unset($actualDocument['integrity']);

        if ($actualDocument !== $expectedDocument) {
            throw new RuntimeException(
                'Het annuleringsdocument komt niet overeen met de geregistreerde correctiebatch.'
            );
        }

        return $document;
    }
}
