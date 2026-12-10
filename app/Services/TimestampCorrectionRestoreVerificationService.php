<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

class TimestampCorrectionRestoreVerificationService
{
    private const SCHEMA_VERSION = 1;

    private const VERIFICATION_FILENAME = 'restore-verification.json';

    public function __construct(
        private readonly TimestampCorrectionFileService $fileService,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $expectedKeys
     */
    private function validateRequiredKeys(
        array $data,
        array $expectedKeys,
        string $context,
    ): void {
        $actualKeys = array_keys($data);

        sort($actualKeys, SORT_STRING);
        sort($expectedKeys, SORT_STRING);

        if ($actualKeys !== $expectedKeys) {
            throw new RuntimeException(
                __('Ontbrekende of onverwachte velden in :context.', [
                    'context' => $context,
                ])
            );
        }
    }

    private function parseUtcTimestamp(
        mixed $timestamp,
    ): DateTimeImmutable {
        if (! is_string($timestamp)) {
            throw new RuntimeException(
                __('Ongeldig tijdstip in de herstelverificatie.')
            );
        }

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
                __('Ongeldig UTC-tijdstip in de herstelverificatie.')
            );
        }

        return $date;
    }

    /**
     * @param  array<array-key, mixed>  $manifest
     */
    private function validateVerificationMetadata(
        array $manifest,
        int $expectedTimestampCount,
    ): void {
        $verification = $manifest['restore_verification'];

        $this->validateRequiredKeys(
            $verification,
            [
                'status',
                'verified_at',
                'verified_by',
                'restore_database_name',
                'schema_matches',
                'record_counts_match',
                'foreign_keys_valid',
                'timestamps_match',
                'verified_timestamp_count',
                'verification_report_sha256',
            ],
            __('de herstelverificatiemetadata'),
        );

        if ($verification['status'] !== 'verified') {
            throw new RuntimeException(
                __('De herstelverificatie is niet succesvol afgerond.')
            );
        }

        foreach ([
            'verified_by',
            'restore_database_name',
        ] as $field) {
            if (
                ! is_string($verification[$field])
                || trim($verification[$field]) === ''
                || trim($verification[$field]) !== $verification[$field]
                || mb_strlen($verification[$field]) > 255
            ) {
                throw new RuntimeException(
                    __('Ongeldige herstelverificatiemetadata: :field', [
                        'field' => $field,
                    ])
                );
            }
        }

        if (
            strcasecmp(
                $verification['restore_database_name'],
                $manifest['database_name'],
            ) === 0
        ) {
            throw new RuntimeException(
                __('De hersteldatabase mag niet de oorspronkelijke database zijn.')
            );
        }

        foreach ([
            'schema_matches',
            'record_counts_match',
            'foreign_keys_valid',
            'timestamps_match',
        ] as $field) {
            if ($verification[$field] !== true) {
                throw new RuntimeException(
                    __('Een verplichte herstelcontrole is niet geslaagd: :field', [
                        'field' => $field,
                    ])
                );
            }
        }

        if (
            $expectedTimestampCount < 1
            || ! is_int($verification['verified_timestamp_count'])
            || $verification['verified_timestamp_count']
                !== $expectedTimestampCount
        ) {
            throw new RuntimeException(
                __('Het aantal geverifieerde timestamps is ongeldig.')
            );
        }

        if (
            ! is_string($verification['verification_report_sha256'])
            || ! preg_match(
                '/^[a-f0-9]{64}$/D',
                $verification['verification_report_sha256'],
            )
        ) {
            throw new RuntimeException(
                __('De hash van het herstelverificatierapport is ongeldig.')
            );
        }

        $createdAt = $this->parseUtcTimestamp(
            $manifest['created_at'],
        );

        $verifiedAt = $this->parseUtcTimestamp(
            $verification['verified_at'],
        );

        $now = new DateTimeImmutable(
            'now',
            new DateTimeZone('UTC'),
        );

        if (
            $verifiedAt < $createdAt
            || $verifiedAt > $now
        ) {
            throw new RuntimeException(
                __('Het herstelverificatietijdstip is chronologisch ongeldig.')
            );
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private function readVerificationReport(
        string $backupPath,
        string $expectedHash,
    ): array {
        $path = $backupPath.'/'.self::VERIFICATION_FILENAME;

        $this->fileService->ensurePathHasNoSymlinks($path);

        $this->fileService->ensureSecureFilePermissions($path);

        if (! is_file($path)) {
            throw new RuntimeException(
                __('Het herstelverificatierapport is geen regulier bestand.')
            );
        }

        $content = file_get_contents($path);

        if (
            $content === false
            || ! hash_equals(
                $expectedHash,
                hash('sha256', $content),
            )
        ) {
            throw new RuntimeException(
                __('De integriteit van het herstelverificatierapport is ongeldig.')
            );
        }

        $report = json_decode(
            $content,
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        if (! is_array($report)) {
            throw new RuntimeException(
                __('Het herstelverificatierapport heeft een ongeldige structuur.')
            );
        }

        return $report;
    }

    /**
     * @param  array<array-key, mixed>  $report
     * @param  array<array-key, mixed>  $manifest
     */
    private function validateReportContext(
        array $report,
        array $manifest,
    ): void {
        $this->validateRequiredKeys(
            $report,
            [
                'schema_version',
                'document_type',
                'backup_uuid',
                'batch_uuid',
                'purpose',
                'connection_name',
                'database_name',
                'database_version',
                'database_session_timezone',
                'backup_created_at',
                'files',
                'status',
                'verified_at',
                'verified_by',
                'restore_database_name',
                'schema_matches',
                'record_counts_match',
                'foreign_keys_valid',
                'timestamps_match',
                'verified_timestamp_count',
            ],
            __('de herstelverificatiemetadata'),
        );

        if (
            $report['schema_version'] !== self::SCHEMA_VERSION
            || $report['document_type']
                !== 'timestamp_correction_restore_verification'
        ) {
            throw new RuntimeException(
                __('Ongeldige versie of documentsoort van het herstelverificatierapport.')
            );
        }

        foreach ([
            'backup_uuid',
            'batch_uuid',
            'purpose',
            'connection_name',
            'database_name',
            'database_version',
            'database_session_timezone',
        ] as $field) {
            if ($report[$field] !== $manifest[$field]) {
                throw new RuntimeException(
                    __('Het herstelverificatierapport wijkt af van het back-upmanifest: :field', [
                        'field' => $field,
                    ])
                );
            }
        }

        if (
            $report['backup_created_at']
                !== $manifest['created_at']
        ) {
            throw new RuntimeException(
                __('Het oorspronkelijke back-uptijdstip komt niet overeen.')
            );
        }

        $verification = $manifest['restore_verification'];

        foreach ([
            'status',
            'verified_at',
            'verified_by',
            'restore_database_name',
            'schema_matches',
            'record_counts_match',
            'foreign_keys_valid',
            'timestamps_match',
            'verified_timestamp_count',
        ] as $field) {
            if ($report[$field] !== $verification[$field]) {
                throw new RuntimeException(
                    __('Het herstelverificatieresultaat wijkt af van het manifest: :field', [
                        'field' => $field,
                    ])
                );
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $report
     * @param  array<array-key, mixed>  $manifest
     */
    private function validateReportFiles(
        array $report,
        array $manifest,
    ): void {
        if (! is_array($report['files'])) {
            throw new RuntimeException(
                __('De bestandsmetadata in het herstelverificatierapport is ongeldig.')
            );
        }

        $this->validateRequiredKeys(
            $report['files'],
            [
                'database.sql',
                'selected-timestamps.jsonl',
            ],
            __('de geverifieerde back-upbestanden'),
        );

        foreach ($report['files'] as $filename => $metadata) {
            if (! is_array($metadata)) {
                throw new RuntimeException(
                    __('Ongeldige verificatiemetadata voor :filename', [
                        'filename' => $filename,
                    ])
                );
            }

            $this->validateRequiredKeys(
                $metadata,
                ['sha256', 'size_bytes'],
                __('de verificatiemetadata van :filename', [
                    'filename' => $filename,
                ])
            );

            $this->fileService->validateFileMetadata(
                $metadata,
            );

            $expectedMetadata = $manifest['files'][$filename];

            if (
                $metadata['size_bytes']
                    !== $expectedMetadata['size_bytes']
                || ! hash_equals(
                    $expectedMetadata['sha256'],
                    $metadata['sha256'],
                )
            ) {
                throw new RuntimeException(
                    __('De herstelverificatie hoort niet bij het exacte back-upbestand: :filename', [
                        'filename' => $filename,
                    ])
                );
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $validatedBackup
     * @return array<array-key, mixed>
     */
    public function validateRestoreVerification(
        array $validatedBackup,
        int $expectedTimestampCount,
    ): array {
        if (
            ! is_array($validatedBackup['manifest'] ?? null)
            || ! is_string($validatedBackup['backup_path'] ?? null)
        ) {
            throw new RuntimeException(
                __('De gevalideerde back-upgegevens ontbreken.')
            );
        }

        $manifest = $validatedBackup['manifest'];

        $backupPath = $validatedBackup['backup_path'];

        if (
            ! is_array($manifest['restore_verification'] ?? null)
            || ! is_array($manifest['files'] ?? null)
        ) {
            throw new RuntimeException(
                __('De vereiste herstelverificatiegegevens ontbreken.')
            );
        }

        $this->validateVerificationMetadata(
            $manifest,
            $expectedTimestampCount,
        );

        $expectedHash = $manifest['restore_verification']['verification_report_sha256'];

        $report = $this->readVerificationReport(
            $backupPath,
            $expectedHash,
        );

        $this->validateReportContext(
            $report,
            $manifest,
        );

        $this->validateReportFiles(
            $report,
            $manifest,
        );

        $metadata = $this->fileService->calculateFileMetadata(
            $backupPath.'/'.self::VERIFICATION_FILENAME,
        );

        if (! hash_equals($expectedHash, $metadata['sha256'])) {
            throw new RuntimeException(
                __('Het herstelverificatierapport is tijdens de controle gewijzigd.')
            );
        }

        return $report;
    }
}
