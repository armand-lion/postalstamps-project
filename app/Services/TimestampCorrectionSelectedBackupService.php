<?php

namespace App\Services;

use App\Models\TimestampCorrectionLog;
use RuntimeException;

class TimestampCorrectionSelectedBackupService
{
    private const FILENAME = 'selected-timestamps.jsonl';

    private const REQUIRED_FIELDS = [
        'identity_hash',
        'table_name',
        'record_key',
        'column_name',
        'original_utc',
        'original_unix_timestamp',
    ];

    public function __construct(
        private readonly TimestampCorrectionFileService $fileService,
    ) {}

    /**
     * @param  iterable<array-key, mixed>  $logs
     * @return array<string, array<string, mixed>>
     */
    private function buildExpectedRecords(
        iterable $logs,
        string $purpose,
    ): array {
        if (! in_array($purpose, ['execution', 'reversion'], true)) {
            throw new RuntimeException(
                __('Ongeldig gebruiksdoel voor de timestampback-up.')
            );
        }

        $expectedStatus = $purpose === 'execution'
            ? 'approved'
            : 'applied';

        $records = [];

        foreach ($logs as $log) {
            if (! $log instanceof TimestampCorrectionLog) {
                throw new RuntimeException(
                    __('Ongeldig correctielog voor de timestampback-up.')
                );
            }

            if ($log->status->value === 'skipped') {
                continue;
            }

            if ($log->status->value !== $expectedStatus) {
                throw new RuntimeException(
                    __('Een correctielog heeft een ongeldige back-upstatus.')
                );
            }

            $identity = $log->getAttribute('identity_hash');

            if (
                ! is_string($identity)
                || ! preg_match('/\A[a-f0-9]{64}\z/', $identity)
                || isset($records[$identity])
            ) {
                throw new RuntimeException(
                    __('Ongeldige of dubbele correctie-identiteit.')
                );
            }

            $utc = $purpose === 'execution'
                ? $log->original_utc
                : $log->applied_utc;

            $unixTimestamp = $purpose === 'execution'
                ? $log->original_unix_timestamp
                : $log->applied_unix_timestamp;

            if (
                $utc === null
                || ! is_int($unixTimestamp)
                || $utc->getTimestamp() !== $unixTimestamp
            ) {
                throw new RuntimeException(
                    __('Het correctielog bevat ongeldige timestampgegevens.')
                );
            }

            $records[$identity] = [
                'identity_hash' => $identity,
                'table_name' => $log->table_name,
                'record_key' => $log->record_key,
                'column_name' => $log->column_name,
                'original_utc' => $utc->utc()->format('Y-m-d H:i:s'),
                'original_unix_timestamp' => $unixTimestamp,
            ];
        }

        if ($records === []) {
            throw new RuntimeException(
                __('Er zijn geen correctielogs voor de timestampback-up.')
            );
        }

        return $records;
    }

    /**
     * @param  array<array-key, mixed>  $record
     */
    private function validateRecordStructure(
        array $record,
        int $lineNumber,
    ): void {
        $actualFields = array_keys($record);
        $expectedFields = self::REQUIRED_FIELDS;

        sort($actualFields);
        sort($expectedFields);

        if ($actualFields !== $expectedFields) {
            throw new RuntimeException(
                __('Ongeldige back-upvelden op regel :line.', [
                    'line' => $lineNumber,
                ])
            );
        }

        foreach ([
            'identity_hash',
            'table_name',
            'column_name',
            'original_utc',
        ] as $field) {
            if (
                ! is_string($record[$field])
                || trim($record[$field]) === ''
            ) {
                throw new RuntimeException(
                    __('Ongeldig veld :field op regel :line.', [
                        'field' => $field,
                        'line' => $lineNumber,
                    ])
                );
            }
        }

        if (! preg_match('/\A[a-f0-9]{64}\z/', $record['identity_hash'])) {
            throw new RuntimeException(
                __('Ongeldige identiteit op regel :line.', [
                    'line' => $lineNumber,
                ])
            );
        }

        if (
            ! is_array($record['record_key'])
            || array_keys($record['record_key']) !== ['id']
            || ! is_string($record['record_key']['id'])
            || ! preg_match(
                '/\A[1-9][0-9]*\z/',
                $record['record_key']['id'],
            )
        ) {
            throw new RuntimeException(
                __('Ongeldige primaire sleutel op regel :line.', [
                    'line' => $lineNumber,
                ])
            );
        }

        if (! is_int($record['original_unix_timestamp'])) {
            throw new RuntimeException(
                __('Ongeldige Unix-timestamp op regel :line.', [
                    'line' => $lineNumber,
                ])
            );
        }
    }

    /**
     * @param  array<array-key, mixed>  $record
     * @param  array<string, array<string, mixed>>  $expectedRecords
     * @param  array<array-key, bool>  $seenIdentities
     */
    private function validateRecord(
        array $record,
        array $expectedRecords,
        array &$seenIdentities,
        int $lineNumber,
    ): void {
        $this->validateRecordStructure($record, $lineNumber);

        $identity = $record['identity_hash'];

        if (isset($seenIdentities[$identity])) {
            throw new RuntimeException(
                __('Dubbele back-upidentiteit op regel :line.', [
                    'line' => $lineNumber,
                ])
            );
        }

        if (! isset($expectedRecords[$identity])) {
            throw new RuntimeException(
                __('Onbekende back-upidentiteit op regel :line.', [
                    'line' => $lineNumber,
                ])
            );
        }

        foreach ($expectedRecords[$identity] as $field => $value) {
            if ($record[$field] !== $value) {
                throw new RuntimeException(
                    __('Afwijkend back-upveld :field op regel :line.', [
                        'field' => $field,
                        'line' => $lineNumber,
                    ])
                );
            }
        }

        $seenIdentities[$identity] = true;
    }

    /**
     * @param  array<array-key, mixed>  $validatedBackup
     * @param  iterable<array-key, mixed>  $logs
     * @return array{purpose: string, verified_count: int, size_bytes: int, sha256: string}
     */
    public function validateSelectedBackup(
        array $validatedBackup,
        iterable $logs,
        string $purpose,
    ): array {
        $expectedRecords = $this->buildExpectedRecords(
            $logs,
            $purpose,
        );

        $backupPath = $validatedBackup['backup_path'] ?? null;
        $manifest = $validatedBackup['manifest'] ?? null;

        if (
            ! is_string($backupPath)
            || trim($backupPath) === ''
            || ! is_array($manifest)
            || ($manifest['purpose'] ?? null) !== $purpose
        ) {
            throw new RuntimeException(
                __('Ongeldige gevalideerde back-upgegevens.')
            );
        }

        $metadata = $manifest['files'][self::FILENAME] ?? null;

        if (! is_array($metadata)) {
            throw new RuntimeException(
                __('De metadata van de geselecteerde timestampback-up ontbreekt.')
            );
        }

        $path = $backupPath.'/'.self::FILENAME;

        $this->fileService->ensurePathHasNoSymlinks($path);
        $this->fileService->ensureSecureFilePermissions($path);
        $this->fileService->validateFileMetadata($metadata);
        $this->fileService->verifyFileIntegrity($path, $metadata);

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException(
                __('De geselecteerde timestampback-up kan niet worden geopend.')
            );
        }

        $seenIdentities = [];
        $lineNumber = 0;
        $byteCount = 0;
        $hashContext = hash_init('sha256');

        try {
            while (($line = fgets($handle)) !== false) {
                $lineNumber++;
                $byteCount += strlen($line);

                hash_update($hashContext, $line);

                if (trim($line) === '') {
                    throw new RuntimeException(
                        __('Lege back-upregel op regel :line.', [
                            'line' => $lineNumber,
                        ])
                    );
                }

                $record = json_decode(
                    $line,
                    true,
                    512,
                    JSON_THROW_ON_ERROR,
                );

                if (! is_array($record)) {
                    throw new RuntimeException(
                        __('Ongeldige back-upregel op regel :line.', [
                            'line' => $lineNumber,
                        ])
                    );
                }

                $this->validateRecord(
                    $record,
                    $expectedRecords,
                    $seenIdentities,
                    $lineNumber,
                );
            }

            if (! feof($handle)) {
                throw new RuntimeException(
                    __('De timestampback-up kon niet volledig worden gelezen.')
                );
            }
        } finally {
            fclose($handle);
        }

        $actualHash = hash_final($hashContext);

        if (
            $byteCount !== $metadata['size_bytes']
            || ! hash_equals($metadata['sha256'], $actualHash)
        ) {
            throw new RuntimeException(
                __('De timestampback-up is tijdens het lezen gewijzigd.')
            );
        }

        if (count($seenIdentities) !== count($expectedRecords)) {
            throw new RuntimeException(
                __('De timestampback-up bevat niet alle vereiste correctielogs.')
            );
        }

        $this->fileService->verifyFileIntegrity($path, $metadata);

        return [
            'purpose' => $purpose,
            'verified_count' => count($seenIdentities),
            'size_bytes' => $byteCount,
            'sha256' => $actualHash,
        ];
    }
}
