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
                __('Ongeldige UUID voor de geannuleerde correctiebatch.')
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
                    __('Er bestaat al een annuleringsmap voor deze batch.')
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
                __('Ongeldige statusovergang voor het annuleringsdocument.')
            );
        }

        if (
            $batch->cancelled_at === null
            || trim((string) $batch->cancelled_by) === ''
            || trim((string) $batch->cancellation_reason) === ''
        ) {
            throw new RuntimeException(
                __('De verplichte annuleringsgegevens ontbreken.')
            );
        }

        if (
            $batch->applied_count !== 0
            || $batch->reverted_count !== 0
        ) {
            throw new RuntimeException(
                __('Een batch met uitgevoerde correcties kan niet worden geannuleerd.')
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
                __('De oorspronkelijke goedkeuringsgegevens ontbreken.')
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
                __('De geregistreerde batch bevat onverwachte goedkeuringsgegevens.')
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
            __('ANNULERING HISTORISCHE TIMESTAMPCORRECTIES'),
            str_repeat('=', 55),
            '',
            __('Batch UUID: :uuid', [
                'uuid' => $document['batch_uuid'],
            ]),
            __('Databaseverbinding: :connection', [
                'connection' => $document['connection_name'],
            ]),
            __('Database: :database', [
                'database' => $document['database_name'],
            ]),
            __('Databaseversie: :version', [
                'version' => $document['database_version'],
            ]),
            __('Rapportidentificatie: :identifier', [
                'identifier' => $document['report_identifier'],
            ]),
            __('Rapporthash: :hash', [
                'hash' => $document['report_sha256'],
            ]),
            '',
            __('STATUSOVERGANG'),
            str_repeat('-', 55),
            __('Oorspronkelijke status: :status', [
                'status' => $document['previous_status'],
            ]),
            __('Nieuwe status: :status', [
                'status' => $document['status'],
            ]),
            '',
            __('OORSPRONKELIJKE GOEDKEURING'),
            str_repeat('-', 55),
            __('Goedgekeurd door: :name', [
                'name' => $document['approved_by'] ?? __('Niet van toepassing'),
            ]),
            __('Goedgekeurd op (UTC): :date', [
                'date' => $document['approved_at'] ?? __('Niet van toepassing'),
            ]),
            __('Goedkeuringshash: :hash', [
                'hash' => $document['approval_sha256'] ?? __('Niet van toepassing'),
            ]),
            '',
            __('ANNULERING'),
            str_repeat('-', 55),
            __('Geannuleerd door: :name', [
                'name' => $document['cancelled_by'],
            ]),
            __('Geannuleerd op (UTC): :date', [
                'date' => $document['cancelled_at'],
            ]),
            __('Reden: :reason', [
                'reason' => $document['cancellation_reason'],
            ]),
            '',
            __('REGISTRATIEOVERZICHT'),
            str_repeat('-', 55),
            __('Geïnventariseerd: :count', [
                'count' => $document['inventory_count'],
            ]),
            __('Geselecteerd: :count', [
                'count' => $document['selected_count'],
            ]),
            __('Goedgekeurd: :count', [
                'count' => $document['approved_count'],
            ]),
            __('Overgeslagen: :count', [
                'count' => $document['skipped_count'],
            ]),
            __('Uitgevoerd: :count', [
                'count' => $document['applied_count'],
            ]),
            __('Teruggedraaid: :count', [
                'count' => $document['reverted_count'],
            ]),
            '',
            __('CONCLUSIE'),
            str_repeat('-', 55),
            __('Deze correctiebatch is definitief geannuleerd.'),
            __('De oorspronkelijke correctielogs blijven behouden.'),
            __('Eventuele goedkeuringsdocumenten blijven behouden.'),
            __('Er zijn hiermee geen historische timestamps gewijzigd.'),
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
                __('De annuleringsmap kon niet worden gelezen.')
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
                __('De annuleringsmap bevat ontbrekende of onverwachte bestanden.')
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
                __('Ongeldige integriteitshash voor de annulering.')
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
                __('De integriteit van het annuleringsdocument is ongeldig.')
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
                __('Ongeldige metadata in het annuleringsdocument.')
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
                __('Ongeldige integriteitsmetadata voor de annulering.')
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
                __('Het annuleringsdocument is tijdens de controle gewijzigd.')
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
                __('De definitieve annuleringsmap bestaat al.')
            );
        }

        if (! rename($temporaryPath, $finalPath)) {
            throw new RuntimeException(
                __('De annuleringsdocumenten konden niet worden gepubliceerd.')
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
                __('Het annuleringsdocument komt niet overeen met de geregistreerde correctiebatch.')
            );
        }

        return $document;
    }
}
