<?php

namespace App\Services;

use App\Enums\TimestampCorrectionBatchStatus;
use App\Enums\TimestampCorrectionReversionAttemptStatus;
use App\Enums\TimestampCorrectionStatus;
use App\Models\TimestampCorrectionBatch;
use App\Models\TimestampCorrectionLog;
use App\Models\TimestampCorrectionReversionAttempt;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class TimestampCorrectionReversionDocumentService
{
    private const SCHEMA_VERSION = 1;

    private const JSON_FILENAME = 'reversion.json';

    private const TEXT_FILENAME = 'reversion.txt';

    public function __construct(
        private readonly TimestampCorrectionFileService $fileService,
    ) {}

    private function validateUuid(string $uuid): void
    {
        if (! Str::isUuid($uuid)) {
            throw new RuntimeException(
                __('De herstelrapportage bevat een ongeldige UUID.')
            );
        }
    }

    private function validateHash(string $hash): void
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $hash) !== 1) {
            throw new RuntimeException(
                __('De SHA256-hash van de herstelrapportage is ongeldig.')
            );
        }
    }

    private function prepareStorage(): string
    {
        $storagePath = $this->fileService->getStoragePath();

        $this->fileService->createSecureDirectory($storagePath);

        $reversionPath = $storagePath.'/reversions';

        $this->fileService->createSecureDirectory($reversionPath);

        return $reversionPath;
    }

    private function createTemporaryDirectory(
        string $attemptUuid,
    ): string {
        $this->validateUuid($attemptUuid);

        $storagePath = $this->prepareStorage();

        $finalPath = $storagePath.'/'.$attemptUuid;
        $temporaryPath = $finalPath.'.partial';

        foreach ([$finalPath, $temporaryPath] as $path) {
            clearstatcache(true, $path);

            if (file_exists($path) || is_link($path)) {
                throw new RuntimeException(
                    __('Er bestaat al een rapportmap voor deze herstelpoging.')
                );
            }
        }

        if (! mkdir($temporaryPath, 0700)) {
            throw new RuntimeException(
                __('De tijdelijke herstelrapportmap kon niet worden aangemaakt.')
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
     * @param  array<string, mixed>  $reversionStart
     * @param  array<string, mixed>  $reversions
     * @param  array<string, mixed>  $chronology
     * @return array<string, mixed>
     */
    private function buildDocument(
        TimestampCorrectionBatch $batch,
        array $reversionStart,
        array $reversions,
        array $chronology,
        ?string $notes,
    ): array {
        if (
            $batch->status !== TimestampCorrectionBatchStatus::Reverting
            || ($reversionStart['batch_uuid'] ?? null) !== $batch->uuid
            || ($reversionStart['batch_id'] ?? null) !== $batch->getKey()
            || ($reversionStart['status'] ?? null) !== 'reverting'
            || ($reversionStart['attempt_status'] ?? null) !== 'executing'
            || ($reversionStart['applied_count'] ?? null) !== $batch->applied_count
            || $batch->applied_count < 1
        ) {
            throw new RuntimeException(
                __('De herstelrapportage behoort niet tot een actieve herstelpoging.')
            );
        }

        $attemptUuid = $reversionStart['attempt_uuid'] ?? null;
        $backupUuid = $reversionStart['backup_identifier'] ?? null;
        $backupHash = $reversionStart['backup_sha256'] ?? null;

        if (
            ! is_string($attemptUuid)
            || ! is_string($backupUuid)
            || ! is_string($backupHash)
        ) {
            throw new RuntimeException(
                __('De herstelrapportage bevat onvolledige startgegevens.')
            );
        }

        $this->validateUuid($batch->uuid);
        $this->validateUuid($attemptUuid);
        $this->validateUuid($backupUuid);
        $this->validateHash($backupHash);
        $this->validateHash($batch->report_sha256);
        $this->validateHash($batch->approval_sha256);

        $verifiedTimestamps = $reversions['verified_timestamps'] ?? null;

        if (
            ! is_array($verifiedTimestamps)
            || ! array_is_list($verifiedTimestamps)
            || count($verifiedTimestamps) !== $batch->applied_count
            || ($reversions['reverted_timestamp_count'] ?? null)
                !== $batch->applied_count
            || ($reversions['verified_timestamp_count'] ?? null)
                !== $batch->applied_count
        ) {
            throw new RuntimeException(
                __('Het aantal herstelde timestamps komt niet overeen met de batchtellers.')
            );
        }

        $identities = [];
        $tables = [];
        $records = [];

        foreach ($verifiedTimestamps as $timestamp) {
            if (
                ! is_array($timestamp)
                || array_keys($timestamp) !== [
                    'table_name',
                    'record_key',
                    'column_name',
                    'reverted_utc',
                    'reverted_unix_timestamp',
                ]
                || ! is_string($timestamp['table_name'])
                || preg_match(
                    '/\A[a-z][a-z0-9_]*\z/',
                    $timestamp['table_name'],
                ) !== 1
                || ! is_array($timestamp['record_key'])
                || array_keys($timestamp['record_key']) !== ['id']
                || ! is_string($timestamp['record_key']['id'])
                || preg_match(
                    '/\A[1-9][0-9]*\z/',
                    $timestamp['record_key']['id'],
                ) !== 1
                || ! in_array(
                    $timestamp['column_name'],
                    ['created_at', 'updated_at'],
                    true,
                )
                || ! is_string($timestamp['reverted_utc'])
                || ! is_int($timestamp['reverted_unix_timestamp'])
                || gmdate(
                    'Y-m-d H:i:s',
                    $timestamp['reverted_unix_timestamp'],
                ) !== $timestamp['reverted_utc']
            ) {
                throw new RuntimeException(
                    __('De herstelrapportage bevat een ongeldige timestamp.')
                );
            }

            $table = $timestamp['table_name'];
            $recordId = $timestamp['record_key']['id'];

            $recordKey = $table.':'.$recordId;
            $identity = $recordKey.':'.$timestamp['column_name'];

            if (isset($identities[$identity])) {
                throw new RuntimeException(
                    __('De herstelrapportage bevat een dubbele timestamp.')
                );
            }

            $identities[$identity] = $timestamp;
            $tables[$table] = true;
            $records[$recordKey] = true;
        }

        if (
            ($reversions['reverted_table_count'] ?? null) !== count($tables)
            || ($reversions['reverted_record_count'] ?? null) !== count($records)
        ) {
            throw new RuntimeException(
                __('De herstelrapportage bevat afwijkende tabel- of recordtellers.')
            );
        }

        if (
            ! is_int($chronology['checked_record_count'] ?? null)
            || $chronology['checked_record_count'] < count($records)
            || ! is_int($chronology['check_count'] ?? null)
            || ! is_array($chronology['checks'] ?? null)
            || count($chronology['checks']) !== $chronology['check_count']
            || $chronology['check_count'] < $chronology['checked_record_count']
        ) {
            throw new RuntimeException(
                __('De herstelrapportage bevat ongeldige chronologiegegevens.')
            );
        }

        foreach ($chronology['checks'] as $check) {
            if (
                ! is_array($check)
                || ! in_array(
                    $check['status'] ?? null,
                    [
                        'valid',
                        'not_applicable',
                        'existing_violation',
                        'improved_violation',
                        'resolved_violation',
                    ],
                    true,
                )
            ) {
                throw new RuntimeException(
                    __('De herstelrapportage bevat een ontoelaatbare chronologische afwijking.')
                );
            }
        }

        ksort($identities, SORT_STRING);

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'document_type' => 'timestamp_correction_reversion',
            'batch_uuid' => $batch->uuid,
            'attempt_uuid' => $attemptUuid,
            'connection_name' => $batch->connection_name,
            'database_name' => $batch->database_name,
            'database_version' => $batch->database_version,
            'application_timezone' => $batch->application_timezone,
            'database_session_timezone' => $batch->database_session_timezone,
            'git_commit' => $batch->git_commit,
            'report_identifier' => $batch->report_identifier,
            'report_sha256' => $batch->report_sha256,
            'approval_sha256' => $batch->approval_sha256,
            'execution_backup_identifier' => $batch->backup_identifier,
            'execution_backup_sha256' => $batch->backup_sha256,
            'reversion_backup_identifier' => $backupUuid,
            'reversion_backup_sha256' => $backupHash,
            'executed_by' => $reversionStart['executed_by'],
            'started_at' => $reversionStart['started_at'],
            'verified_at' => now('UTC')->format('Y-m-d H:i:s'),
            'reversion_notes' => $notes,
            'applied_count' => $batch->applied_count,
            'skipped_count' => $batch->skipped_count,
            'reverted_table_count' => count($tables),
            'reverted_record_count' => count($records),
            'reverted_timestamp_count' => count($identities),
            'verified_timestamp_count' => count($identities),
            'verified_timestamps' => array_values($identities),
            'chronology' => $chronology,
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function buildTextDocument(array $document): string
    {
        $lines = [
            __('HERSTEL HISTORISCHE TIMESTAMPCORRECTIES'),
            str_repeat('=', 48),
            '',
            __('Batch UUID:').' '.$document['batch_uuid'],
            __('Herstelpoging UUID:').' '.$document['attempt_uuid'],
            __('Databaseverbinding:').' '.$document['connection_name'],
            __('Database:').' '.$document['database_name'],
            __('Rapport SHA256:').' '.$document['report_sha256'],
            __('Goedkeuring SHA256:').' '.$document['approval_sha256'],
            '',
            __('Herstelbackup:').' '.$document['reversion_backup_identifier'],
            __('Herstelbackup SHA256:').' '.$document['reversion_backup_sha256'],
            '',
            __('Uitgevoerd door').': '.$document['executed_by'],
            __('Gestart op (UTC):').' '.$document['started_at'],
            __('Geverifieerd op (UTC):').' '.$document['verified_at'],
            __('Opmerkingen:').' '.($document['reversion_notes'] ?? '-'),
            '',
            __('Oorspronkelijk toegepast:').' '.$document['applied_count'],
            __('Overgeslagen:').' '.$document['skipped_count'],
            __('Herstelde tabellen:').' '.$document['reverted_table_count'],
            __('Herstelde records:').' '.$document['reverted_record_count'],
            __('Herstelde timestamps:').' '.$document['reverted_timestamp_count'],
            __('Geverifieerde timestamps:').' '.$document['verified_timestamp_count'],
            '',
            __('HERSTELDE TIMESTAMPS'),
            str_repeat('-', 48),
        ];

        foreach ($document['verified_timestamps'] as $timestamp) {
            $lines[] = '';
            $lines[] = __('Tabel:').' '.$timestamp['table_name'];
            $lines[] = __('Record:').' '.$this->fileService->encodeJson(
                $timestamp['record_key'],
            );
            $lines[] = __('Kolom:').' '.$timestamp['column_name'];
            $lines[] = __('Hersteld (UTC):').' '.$timestamp['reverted_utc'];
            $lines[] = __('Unix-timestamp:').' '.$timestamp['reverted_unix_timestamp'];
            $lines[] = str_repeat('-', 48);
        }

        $lines[] = '';
        $lines[] = __('CHRONOLOGIECONTROLE');
        $lines[] = str_repeat('-', 48);
        $lines[] = __('Gecontroleerde records:').' '
            .$document['chronology']['checked_record_count'];
        $lines[] = __('Uitgevoerde controles:').' '
            .$document['chronology']['check_count'];

        $statusLabels = [
            'valid' => __('Geldig'),
            'not_applicable' => __('Niet van toepassing'),
            'existing_violation' => __('Bestaande afwijking'),
            'improved_violation' => __('Verbeterde afwijking'),
            'resolved_violation' => __('Opgeloste afwijking'),
        ];

        foreach ($document['chronology']['checks'] as $key => $check) {
            [$type, $identity] = explode(':', $key, 2);

            $typeLabel = match ($type) {
                'record' => __('Recordchronologie'),
                'history' => __('Geschiedenischronologie'),
                default => $type,
            };

            $statusLabel = $statusLabels[$check['status']]
                ?? $check['status'];

            $lines[] = $typeLabel.': '.$identity.': '.$statusLabel;
        }

        $lines[] = '';
        $lines[] = __('Dit rapport bevat de geverifieerde herstelwaarden.');
        $lines[] = __('Publicatie vindt uitsluitend plaats na bevestigde databasecommit.');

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
        } catch (Throwable $exception) {
            fclose($handle);

            throw $exception;
        }

        $this->fileService->finalizeFile($handle);
    }

    /**
     * @param  array<string, mixed>  $reversionStart
     * @param  array<string, mixed>  $reversions
     * @param  array<string, mixed>  $chronology
     * @return array<string, mixed>
     */
    public function prepareDocuments(
        TimestampCorrectionBatch $batch,
        array $reversionStart,
        array $reversions,
        array $chronology,
        ?string $notes = null,
    ): array {
        $document = $this->buildDocument(
            $batch,
            $reversionStart,
            $reversions,
            $chronology,
            $notes,
        );

        $temporaryPath = $this->createTemporaryDirectory(
            $document['attempt_uuid'],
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
            $document['batch_uuid'],
            $document['attempt_uuid'],
            $metadata['sha256'],
        );

        return [
            'batch_uuid' => $document['batch_uuid'],
            'attempt_uuid' => $document['attempt_uuid'],
            'temporary_path' => $temporaryPath,
            'report_sha256' => $metadata['sha256'],
            'reverted_count' => $document['reverted_timestamp_count'],
        ];
    }

    private function ensureCompleteDocumentFiles(
        string $path,
    ): void {
        $this->fileService->ensurePathHasNoSymlinks($path);

        $this->fileService->ensureSecureDirectoryPermissions(
            $path,
        );

        $files = @scandir($path);

        if ($files === false) {
            throw new RuntimeException(
                __('De herstelrapportmap kon niet worden gelezen.')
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
                __('De herstelrapportmap bevat ontbrekende of onverwachte bestanden.')
            );
        }

        foreach ($expectedFiles as $filename) {
            $this->fileService->ensurePathHasNoSymlinks(
                $path.'/'.$filename,
            );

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
        string $attemptUuid,
        string $expectedHash,
    ): array {
        $this->validateUuid($batchUuid);
        $this->validateUuid($attemptUuid);
        $this->validateHash($expectedHash);

        $this->ensureCompleteDocumentFiles($path);

        $jsonPath = $path.'/'.self::JSON_FILENAME;

        $content = @file_get_contents($jsonPath);

        if ($content === false) {
            throw new RuntimeException(
                __('Het JSON-herstelrapport kon niet worden gelezen.')
            );
        }

        if (! hash_equals($expectedHash, hash('sha256', $content))) {
            throw new RuntimeException(
                __('De SHA256-hash van het herstelrapport komt niet overeen.')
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
                !== 'timestamp_correction_reversion'
            || ($document['batch_uuid'] ?? null) !== $batchUuid
            || ($document['attempt_uuid'] ?? null) !== $attemptUuid
        ) {
            throw new RuntimeException(
                __('Het herstelrapport bevat ongeldige documentmetadata.')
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
                __('Het herstelrapport bevat ongeldige integriteitsmetadata.')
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
                __('Het herstelrapport is tijdens de verificatie gewijzigd.')
            );
        }

        return $document;
    }

    public function publishDocuments(
        string $batchUuid,
        string $attemptUuid,
        string $expectedHash,
    ): string {
        $this->validateUuid($batchUuid);
        $this->validateUuid($attemptUuid);
        $this->validateHash($expectedHash);

        $storagePath = $this->prepareStorage();

        $finalPath = $storagePath.'/'.$attemptUuid;
        $temporaryPath = $finalPath.'.partial';

        $this->verifyDocumentIntegrity(
            $temporaryPath,
            $batchUuid,
            $attemptUuid,
            $expectedHash,
        );

        $this->fileService->ensurePathHasNoSymlinks(
            $finalPath,
        );

        clearstatcache(true, $finalPath);

        if (file_exists($finalPath) || is_link($finalPath)) {
            throw new RuntimeException(
                __('De definitieve herstelrapportmap bestaat al.')
            );
        }

        if (! @rename($temporaryPath, $finalPath)) {
            throw new RuntimeException(
                __('De herstelrapporten konden niet worden gepubliceerd.')
            );
        }

        $this->verifyDocumentIntegrity(
            $finalPath,
            $batchUuid,
            $attemptUuid,
            $expectedHash,
        );

        return $finalPath;
    }

    /**
     * @return array<string, mixed>
     */
    public function validatePartialDocuments(
        string $batchUuid,
        string $attemptUuid,
        string $expectedHash,
    ): array {
        $this->validateUuid($batchUuid);
        $this->validateUuid($attemptUuid);
        $this->validateHash($expectedHash);

        $storagePath = $this->fileService->getStoragePath();

        $reversionPath = $storagePath.'/reversions';
        $temporaryPath = $reversionPath.'/'.$attemptUuid.'.partial';

        $this->fileService->ensurePathHasNoSymlinks(
            $temporaryPath,
        );

        $this->fileService->ensureSecureDirectoryPermissions(
            $storagePath,
        );

        $this->fileService->ensureSecureDirectoryPermissions(
            $reversionPath,
        );

        return $this->verifyDocumentIntegrity(
            $temporaryPath,
            $batchUuid,
            $attemptUuid,
            $expectedHash,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function validatePublishedDocuments(
        string $batchUuid,
        string $attemptUuid,
        string $expectedHash,
    ): array {
        $this->validateUuid($batchUuid);
        $this->validateUuid($attemptUuid);
        $this->validateHash($expectedHash);

        $storagePath = $this->fileService->getStoragePath();

        $reversionPath = $storagePath.'/reversions';
        $finalPath = $reversionPath.'/'.$attemptUuid;

        $this->fileService->ensurePathHasNoSymlinks(
            $finalPath,
        );

        $this->fileService->ensureSecureDirectoryPermissions(
            $storagePath,
        );

        $this->fileService->ensureSecureDirectoryPermissions(
            $reversionPath,
        );

        return $this->verifyDocumentIntegrity(
            $finalPath,
            $batchUuid,
            $attemptUuid,
            $expectedHash,
        );
    }

    /**
     * @param  iterable<array-key, mixed>  $logs
     * @return array<string, mixed>
     */
    public function validateRevertedBatch(
        TimestampCorrectionBatch $batch,
        TimestampCorrectionReversionAttempt $attempt,
        iterable $logs,
        bool $partial = false,
    ): array {
        if (
            $batch->status !== TimestampCorrectionBatchStatus::Reverted
            || $attempt->status !== TimestampCorrectionReversionAttemptStatus::Completed
            || (string) $attempt->timestamp_correction_batch_id
                !== (string) $batch->id
            || $batch->reverted_at === null
            || $attempt->started_at === null
            || $attempt->completed_at === null
            || $attempt->completed_at->lt($attempt->started_at)
            || $batch->reversion_sha256 !== $attempt->report_sha256
            || $batch->reverted_by !== $attempt->executed_by
            || $batch->reverted_at->getTimestamp()
                !== $attempt->completed_at->getTimestamp()
            || $batch->applied_count < 1
            || $batch->applied_count !== $batch->approved_count
            || $batch->reverted_count !== $batch->applied_count
            || $batch->selected_count
                !== $batch->reverted_count + $batch->skipped_count
        ) {
            throw new RuntimeException(
                __('De voltooide herstelregistratie is inconsistent.')
            );
        }

        $document = $partial
            ? $this->validatePartialDocuments(
                $batch->uuid,
                $attempt->uuid,
                $attempt->report_sha256,
            )
            : $this->validatePublishedDocuments(
                $batch->uuid,
                $attempt->uuid,
                $attempt->report_sha256,
            );

        $timestamps = [];
        $tables = [];
        $records = [];
        $skippedCount = 0;

        foreach ($logs as $log) {
            if (
                ! $log instanceof TimestampCorrectionLog
                || (string) $log->timestamp_correction_batch_id
                    !== (string) $batch->id
            ) {
                throw new RuntimeException(
                    __('Een correctielog behoort niet tot de herstelbatch.')
                );
            }

            if ($log->status === TimestampCorrectionStatus::Skipped) {
                $skippedCount++;

                continue;
            }

            if (
                $log->status !== TimestampCorrectionStatus::Reverted
                || $log->reverted_at === null
                || $log->reverted_utc === null
                || $log->reverted_unix_timestamp === null
                || $log->getAttribute('original_utc') === null
                || $log->reverted_utc->getTimestamp()
                    !== $log->original_utc->getTimestamp()
                || $log->reverted_unix_timestamp
                    !== $log->original_unix_timestamp
                || $log->reverted_utc->getTimestamp()
                    !== $log->reverted_unix_timestamp
            ) {
                throw new RuntimeException(
                    __('Een hersteld correctielog is inconsistent.')
                );
            }

            $table = $log->table_name;
            $recordKey = $table.':'.$log->record_key['id'];
            $identity = $recordKey.':'.$log->column_name;

            if (isset($timestamps[$identity])) {
                throw new RuntimeException(
                    __('De herstelregistratie bevat een dubbele timestamp.')
                );
            }

            $timestamps[$identity] = [
                'table_name' => $table,
                'record_key' => $log->record_key,
                'column_name' => $log->column_name,
                'reverted_utc' => $log->reverted_utc
                    ->utc()
                    ->format('Y-m-d H:i:s'),
                'reverted_unix_timestamp' => $log->reverted_unix_timestamp,
            ];

            $tables[$table] = true;
            $records[$recordKey] = true;
        }

        if (
            count($timestamps) !== $batch->reverted_count
            || $skippedCount !== $batch->skipped_count
        ) {
            throw new RuntimeException(
                __('De herstelde correctielogs komen niet overeen met de batchtellers.')
            );
        }

        ksort($timestamps, SORT_STRING);

        $historicalBatch = clone $batch;

        $historicalBatch->status =
            TimestampCorrectionBatchStatus::Reverting;

        $reversionStart = [
            'batch_id' => $batch->id,
            'batch_uuid' => $batch->uuid,
            'status' => 'reverting',
            'attempt_id' => $attempt->id,
            'attempt_uuid' => $attempt->uuid,
            'attempt_status' => 'executing',
            'applied_count' => $batch->applied_count,
            'backup_identifier' => $attempt->backup_identifier,
            'backup_sha256' => $attempt->backup_sha256,
            'executed_by' => $attempt->executed_by,
            'started_at' => $attempt->started_at
                ->utc()
                ->format('Y-m-d H:i:s'),
        ];

        $reversions = [
            'reverted_table_count' => count($tables),
            'reverted_record_count' => count($records),
            'reverted_timestamp_count' => count($timestamps),
            'verified_timestamp_count' => count($timestamps),
            'verified_timestamps' => array_values($timestamps),
        ];

        $verifiedAt = $document['verified_at'] ?? null;

        if (
            ! is_string($verifiedAt)
            || $verifiedAt < $reversionStart['started_at']
            || $verifiedAt > $attempt->completed_at
                ->utc()
                ->format('Y-m-d H:i:s')
        ) {
            throw new RuntimeException(
                __('Het verificatiemoment van het herstelrapport is ongeldig.')
            );
        }

        $expectedDocument = $this->buildDocument(
            $historicalBatch,
            $reversionStart,
            $reversions,
            $document['chronology'],
            $batch->reversion_notes,
        );

        $expectedDocument['verified_at'] = $verifiedAt;

        $actualDocument = $document;

        unset($actualDocument['integrity']);

        if ($actualDocument !== $expectedDocument) {
            throw new RuntimeException(
                __('Het herstelrapport komt niet overeen met de geregistreerde herstelgegevens.')
            );
        }

        return $document;
    }
}
