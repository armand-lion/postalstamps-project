<?php

namespace App\Services;

use App\Models\TimestampCorrectionBatch;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Str;
use RuntimeException;

class TimestampCorrectionBackupService
{
    private const SCHEMA_VERSION = 1;

    private const MANIFEST_FILENAME = 'manifest.json';

    private const DATABASE_FILENAME = 'database.sql';

    private const TIMESTAMPS_FILENAME = 'selected-timestamps.jsonl';

    private const VERIFICATION_FILENAME = 'restore-verification.json';

    public function __construct(
        private readonly TimestampCorrectionFileService $fileService,
    ) {}

    private function validateUuid(string $uuid): void
    {
        if (! Str::isUuid($uuid)) {
            throw new RuntimeException(
                __('Ongeldige UUID voor de back-up.')
            );
        }
    }

    private function validateHash(string $hash): void
    {
        if (! preg_match('/^[a-f0-9]{64}$/D', $hash)) {
            throw new RuntimeException(
                __('Ongeldige SHA-256-hash voor de back-up.')
            );
        }
    }

    private function validatePurpose(string $purpose): void
    {
        if (! in_array($purpose, ['execution', 'reversion'], true)) {
            throw new RuntimeException(
                __('Ongeldig gebruiksdoel voor de back-up.')
            );
        }
    }

    private function validateUtcTimestamp(string $timestamp): void
    {
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $timestamp,
            new DateTimeZone('UTC'),
        );

        if (
            $date === false
            || $date->format('Y-m-d H:i:s') !== $timestamp
        ) {
            throw new RuntimeException(
                __('Ongeldig UTC-tijdstip in het back-upmanifest.')
            );
        }
    }

    private function resolveBackupPath(string $backupUuid): string
    {
        $this->validateUuid($backupUuid);

        $storagePath = $this->fileService->getStoragePath();

        $backupsPath = $storagePath.'/backups';

        $backupPath = $backupsPath.'/'.$backupUuid;

        foreach ([
            $storagePath,
            $backupsPath,
            $backupPath,
        ] as $path) {
            $this->fileService->ensurePathHasNoSymlinks($path);

            $this->fileService->ensureSecureDirectoryPermissions($path);
        }

        return $backupPath;
    }

    private function ensureCompleteBackupFiles(string $path): void
    {
        $entries = scandir($path);

        if ($entries === false) {
            throw new RuntimeException(
                __('De back-upmap kon niet worden gelezen.')
            );
        }

        $files = array_values(
            array_diff($entries, ['.', '..'])
        );

        $expectedFiles = [
            self::MANIFEST_FILENAME,
            self::DATABASE_FILENAME,
            self::TIMESTAMPS_FILENAME,
            self::VERIFICATION_FILENAME,
        ];

        sort($files, SORT_STRING);

        sort($expectedFiles, SORT_STRING);

        if ($files !== $expectedFiles) {
            throw new RuntimeException(
                __('De back-upmap bevat ontbrekende of onverwachte bestanden.')
            );
        }

        foreach ($files as $filename) {
            $filePath = $path.'/'.$filename;

            $this->fileService->ensurePathHasNoSymlinks($filePath);

            $this->fileService->ensureSecureFilePermissions($filePath);

            if (! is_file($filePath)) {
                throw new RuntimeException(
                    __('Een verplicht back-upbestand is geen regulier bestand.')
                );
            }
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private function readManifest(
        string $path,
        string $expectedHash,
    ): array {
        $manifestPath = $path.'/'.self::MANIFEST_FILENAME;

        $content = file_get_contents($manifestPath);

        if (
            $content === false
            || ! hash_equals(
                $expectedHash,
                hash('sha256', $content),
            )
        ) {
            throw new RuntimeException(
                __('De integriteit van het back-upmanifest is ongeldig.')
            );
        }

        $manifest = json_decode(
            $content,
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        if (! is_array($manifest)) {
            throw new RuntimeException(
                __('Het back-upmanifest bevat geen geldige structuur.')
            );
        }

        return $manifest;
    }

    /**
     * @param  array<array-key, mixed>  $manifest
     */
    private function validateManifestStructure(array $manifest): void
    {
        $expectedKeys = [
            'schema_version',
            'backup_uuid',
            'batch_uuid',
            'created_at',
            'created_by',
            'purpose',
            'connection_name',
            'database_name',
            'database_version',
            'application_timezone',
            'database_session_timezone',
            'git_commit',
            'files',
            'restore_verification',
        ];

        $actualKeys = array_keys($manifest);

        sort($expectedKeys, SORT_STRING);

        sort($actualKeys, SORT_STRING);

        if ($actualKeys !== $expectedKeys) {
            throw new RuntimeException(
                __('Het back-upmanifest bevat ontbrekende of onverwachte velden.')
            );
        }

        if ($manifest['schema_version'] !== self::SCHEMA_VERSION) {
            throw new RuntimeException(
                __('Niet-ondersteunde versie van het back-upmanifest.')
            );
        }

        foreach ([
            'backup_uuid',
            'batch_uuid',
            'created_at',
            'created_by',
            'purpose',
            'connection_name',
            'database_name',
            'database_version',
            'application_timezone',
            'database_session_timezone',
        ] as $field) {
            if (
                ! is_string($manifest[$field])
                || trim($manifest[$field]) === ''
            ) {
                throw new RuntimeException(
                    __('Ongeldig veld in het back-upmanifest: :field', [
                        'field' => $field,
                    ])
                );
            }
        }

        if (mb_strlen($manifest['created_by']) > 255) {
            throw new RuntimeException(
                __('De verantwoordelijke voor de back-up is ongeldig.')
            );
        }

        if (
            $manifest['git_commit'] !== null
            && (
                ! is_string($manifest['git_commit'])
                || ! preg_match(
                    '/^(?:[a-f0-9]{40}|[a-f0-9]{64})$/D',
                    $manifest['git_commit'],
                )
            )
        ) {
            throw new RuntimeException(
                __('Ongeldige Git-versie in het back-upmanifest.')
            );
        }

        if (
            ! is_array($manifest['files'])
            || ! is_array($manifest['restore_verification'])
        ) {
            throw new RuntimeException(
                __('De bestandsmetadata of herstelmetadata is ongeldig.')
            );
        }

        $this->validateUuid($manifest['backup_uuid']);

        $this->validateUuid($manifest['batch_uuid']);

        $this->validateUtcTimestamp($manifest['created_at']);

        $this->validatePurpose($manifest['purpose']);
    }

    /**
     * @param  array<array-key, mixed>  $manifest
     */
    private function validateBatchContext(
        array $manifest,
        TimestampCorrectionBatch $batch,
        string $backupUuid,
        string $purpose,
    ): void {
        if (
            $manifest['backup_uuid'] !== $backupUuid
            || $manifest['batch_uuid'] !== $batch->uuid
            || $manifest['purpose'] !== $purpose
            || $manifest['connection_name'] !== $batch->connection_name
            || $manifest['database_name'] !== $batch->database_name
            || $manifest['database_version'] !== $batch->database_version
            || $manifest['application_timezone'] !== 'UTC'
            || $manifest['database_session_timezone'] !== '+00:00'
            || $batch->application_timezone !== 'UTC'
            || $batch->database_session_timezone !== '+00:00'
        ) {
            throw new RuntimeException(
                __('De back-up komt niet overeen met de correctiebatch of databaseomgeving.')
            );
        }
    }

    /**
     * @param  array<array-key, mixed>  $files
     */
    private function validateBackupFiles(
        string $path,
        array $files,
    ): void {
        $expectedFiles = [
            self::DATABASE_FILENAME,
            self::TIMESTAMPS_FILENAME,
        ];

        $actualFiles = array_keys($files);

        sort($expectedFiles, SORT_STRING);

        sort($actualFiles, SORT_STRING);

        if ($actualFiles !== $expectedFiles) {
            throw new RuntimeException(
                __('De verplichte back-upbestanden ontbreken in het manifest.')
            );
        }

        foreach ($files as $filename => $metadata) {
            if (! is_array($metadata)) {
                throw new RuntimeException(
                    __('Ongeldige bestandsmetadata voor :filename', [
                        'filename' => $filename,
                    ])
                );
            }

            $keys = array_keys($metadata);

            sort($keys, SORT_STRING);

            if ($keys !== ['sha256', 'size_bytes']) {
                throw new RuntimeException(
                    __('Onvolledige bestandsmetadata voor :filename', [
                        'filename' => $filename,
                    ])
                );
            }

            $this->fileService->validateFileMetadata($metadata);

            if ($metadata['size_bytes'] < 1) {
                throw new RuntimeException(
                    __('Een verplicht back-upbestand is leeg: :filename', [
                        'filename' => $filename,
                    ])
                );
            }

            $this->fileService->verifyFileIntegrity(
                $path.'/'.$filename,
                $metadata,
            );
        }
    }

    /**
     * @param  array<array-key, mixed>  $verification
     */
    private function validateVerificationReportIntegrity(
        string $path,
        array $verification,
    ): void {
        $expectedHash = $verification['verification_report_sha256'] ?? null;

        if (! is_string($expectedHash)) {
            throw new RuntimeException(
                __('De integriteitshash van het herstelverificatierapport ontbreekt.')
            );
        }

        $this->validateHash($expectedHash);

        $metadata = $this->fileService->calculateFileMetadata(
            $path.'/'.self::VERIFICATION_FILENAME,
        );

        if (
            $metadata['size_bytes'] < 1
            || ! hash_equals(
                $expectedHash,
                $metadata['sha256'],
            )
        ) {
            throw new RuntimeException(
                __('De integriteit van het herstelverificatierapport is ongeldig.')
            );
        }
    }

    /**
     * @return array{backup_uuid: string, backup_sha256: string, backup_path: string, manifest: array<array-key, mixed>}
     */
    public function validateBackup(
        TimestampCorrectionBatch $batch,
        string $backupUuid,
        string $expectedHash,
        string $purpose,
    ): array {
        $this->validateUuid($backupUuid);

        $this->validateHash($expectedHash);

        $this->validatePurpose($purpose);

        $path = $this->resolveBackupPath($backupUuid);

        $this->ensureCompleteBackupFiles($path);

        $manifest = $this->readManifest(
            $path,
            $expectedHash,
        );

        $this->validateManifestStructure($manifest);

        $this->validateBatchContext(
            $manifest,
            $batch,
            $backupUuid,
            $purpose,
        );

        $this->validateBackupFiles(
            $path,
            $manifest['files'],
        );

        $this->validateVerificationReportIntegrity(
            $path,
            $manifest['restore_verification'],
        );

        $metadata = $this->fileService->calculateFileMetadata(
            $path.'/'.self::MANIFEST_FILENAME,
        );

        if (! hash_equals($expectedHash, $metadata['sha256'])) {
            throw new RuntimeException(
                __('Het back-upmanifest is tijdens de controle gewijzigd.')
            );
        }

        return [
            'backup_uuid' => $backupUuid,
            'backup_sha256' => $expectedHash,
            'backup_path' => $path,
            'manifest' => $manifest,
        ];
    }
}
