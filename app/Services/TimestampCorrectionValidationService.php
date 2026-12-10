<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampCorrectionProposal;
use App\Data\TimestampCorrection\TimestampHistoricalEvidence;
use App\Enums\TimestampCorrectionBatchStatus;
use App\Enums\TimestampCorrectionClassification;
use App\Enums\TimestampCorrectionStatus;
use App\Models\TimestampCorrectionBatch;
use App\Models\TimestampCorrectionLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TimestampCorrectionValidationService
{
    public function __construct(
        private readonly TimestampClassificationService $classificationService,
        private readonly TimestampInventoryService $inventoryService,
    ) {}

    /**
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $schema
     */
    public function validateReportDatabase(
        array $summary,
        string $connectionName,
        array $schema,
    ): void {
        $database = $summary['database'] ?? [];

        if (
            ($database['connection_name'] ?? null) !== $connectionName
            || ($database['database_name'] ?? null) !== $schema['database']
            || ($database['database_version'] ?? null) !== $schema['version']
            || ($database['database_session_timezone'] ?? null) !== '+00:00'
            || ($summary['application']['application_timezone'] ?? null) !== 'UTC'
            || ($summary['application']['php_timezone'] ?? null) !== 'UTC'
        ) {
            throw new RuntimeException(
                __('De databaseomgeving komt niet overeen met het rapport.')
            );
        }

        if (
            ($database['tables'] ?? null) !== $schema['tables']
            || ($database['table_count'] ?? null) !== $schema['table_count']
        ) {
            throw new RuntimeException(
                __('De databasestructuur is gewijzigd sinds de inventarisatie.')
            );
        }

        if (
            ! is_int($summary['inventory_count'] ?? null)
            || $summary['inventory_count'] < 0
        ) {
            throw new RuntimeException(
                __('Het rapport bevat een ongeldig inventarisatieaantal.')
            );
        }
    }

    public function validateRegistrationTables(
        string $temporaryName,
    ): void {
        $connection = DB::connection($temporaryName);

        $requiredTables = [
            'timestamp_correction_batches',
            'timestamp_correction_logs',
            'timestamp_correction_reversion_attempts',
        ];

        $tables = $connection
            ->table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', $connection->getDatabaseName())
            ->whereIn('TABLE_NAME', $requiredTables)
            ->pluck('ENGINE', 'TABLE_NAME');

        foreach ($requiredTables as $table) {
            if ($tables->get($table) !== 'InnoDB') {
                throw new RuntimeException(
                    __('Registratietabel :table ontbreekt of gebruikt geen InnoDB.', [
                        'table' => $table,
                    ])
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    public function validateProposal(
        TimestampCorrectionProposal $proposal,
        string $connectionName,
        array $schema,
    ): void {
        $item = $proposal->inventoryItem;

        if (
            $proposal->classification
                !== TimestampCorrectionClassification::CorrectionRequired
            || $proposal->isAmbiguous
        ) {
            throw new RuntimeException(
                __('Alleen bewezen noodzakelijke correcties mogen worden geregistreerd.')
            );
        }

        if (
            $item->connectionName !== $connectionName
            || $item->databaseName !== $schema['database']
        ) {
            throw new RuntimeException(
                __('Het correctievoorstel behoort tot een andere database.')
            );
        }

        $table = $schema['tables'][$item->tableName] ?? null;

        if (
            $table === null
            || ! in_array(
                $item->columnName,
                $table['timestamp_columns'],
                true,
            )
        ) {
            throw new RuntimeException(
                __('De tabel of kolom is niet toegestaan voor historische correcties.')
            );
        }

        if (array_keys($item->recordKey) !== ['id']) {
            throw new RuntimeException(
                __('Het correctievoorstel bevat een ongeldige primaire sleutel.')
            );
        }

        $canonicalKey = $this->inventoryService->extractRecordKey(
            $item->tableName,
            (object) $item->recordKey,
        );

        if ($canonicalKey !== $item->recordKey) {
            throw new RuntimeException(
                __('De primaire sleutel heeft geen canonieke representatie.')
            );
        }
    }

    public function verifyHistoricalEvidence(
        TimestampCorrectionProposal $proposal,
    ): void {
        $evidence = $proposal->evidence;

        if (
            ($evidence['schema_version'] ?? null) !== 1
            || ($evidence['assessment']['independently_verified'] ?? null) !== true
        ) {
            throw new RuntimeException(
                __('Het voorstel bevat geen onafhankelijk geverifieerde bewijsvoering.')
            );
        }

        $historicalEvidence = new TimestampHistoricalEvidence(
            inventoryItem: $proposal->inventoryItem,
            verifiedUtc: $proposal->proposedUtc,
            verifiedUnixTimestamp: $proposal->proposedUnixTimestamp,
            sources: $evidence['sources'],
            identityChecks: $evidence['identity_checks'],
            chronologyChecks: $evidence['chronology_checks'],
            contradictions: $evidence['contradictions'],
            limitations: $evidence['limitations'],
        );

        $verifiedProposal = $this->classificationService->classify(
            $proposal->inventoryItem,
            $proposal->sourceTimezone,
            $historicalEvidence,
        );

        if (
            $verifiedProposal->classification
                !== TimestampCorrectionClassification::CorrectionRequired
            || $verifiedProposal->proposedUtc !== $proposal->proposedUtc
            || $verifiedProposal->proposedUnixTimestamp
                !== $proposal->proposedUnixTimestamp
            || $verifiedProposal->differenceSeconds
                !== $proposal->differenceSeconds
            || $verifiedProposal->sourceTimezone
                !== $proposal->sourceTimezone
            || $verifiedProposal->historicalLocalTime
                !== $proposal->historicalLocalTime
            || $verifiedProposal->historicalOffsetSeconds
                !== $proposal->historicalOffsetSeconds
            || $verifiedProposal->isAmbiguous
                !== $proposal->isAmbiguous
            || $verifiedProposal->reason
                !== $proposal->reason
            || $verifiedProposal->evidence
                !== $proposal->evidence
        ) {
            throw new RuntimeException(
                __('De historische bewijsvoering kon niet opnieuw worden geverifieerd.')
            );
        }
    }

    public function verifyOriginalValue(
        string $temporaryName,
        TimestampCorrectionProposal $proposal,
    ): void {
        $item = $proposal->inventoryItem;

        $connection = DB::connection($temporaryName);

        if (
            $connection->transactionLevel() !== 1
            || ! $connection->getPdo()->inTransaction()
            || $this->inventoryService->getSessionTimezone($temporaryName)
                !== '+00:00'
        ) {
            throw new RuntimeException(
                __('De timestampcontrole vereist een actieve UTC-transactie.')
            );
        }

        $expression = match ($item->columnName) {
            'created_at' => 'UNIX_TIMESTAMP(`created_at`) AS original_unix_timestamp',
            'updated_at' => 'UNIX_TIMESTAMP(`updated_at`) AS original_unix_timestamp',
            default => throw new RuntimeException(
                __('Niet-ondersteunde timestampkolom.')
            ),
        };

        $record = $connection
            ->table($item->tableName)
            ->where('id', $item->recordKey['id'])
            ->select($item->columnName)
            ->selectRaw($expression)
            ->lockForUpdate()
            ->first();

        if ($record === null) {
            throw new RuntimeException(
                __('Het oorspronkelijke databaserecord bestaat niet meer.')
            );
        }

        if (
            $record->{$item->columnName} !== $item->originalUtc
            || (string) $record->original_unix_timestamp
                !== (string) $item->originalUnixTimestamp
        ) {
            throw new RuntimeException(
                __('De oorspronkelijke timestamp is gewijzigd sinds de inventarisatie.')
            );
        }
    }

    public function verifyAppliedValue(
        string $temporaryName,
        TimestampCorrectionProposal $proposal,
    ): void {
        $item = $proposal->inventoryItem;

        if (
            $proposal->classification
                !== TimestampCorrectionClassification::CorrectionRequired
            || $proposal->isAmbiguous
            || $proposal->proposedUtc === null
            || $proposal->proposedUnixTimestamp === null
        ) {
            throw new RuntimeException(
                __('Het herstelvoorstel bevat geen geldige gecorrigeerde timestamp.')
            );
        }

        $connection = DB::connection($temporaryName);

        if (
            $connection->transactionLevel() !== 1
            || ! $connection->getPdo()->inTransaction()
            || $this->inventoryService->getSessionTimezone($temporaryName)
                !== '+00:00'
        ) {
            throw new RuntimeException(
                __('De timestampcontrole vereist een actieve UTC-transactie.')
            );
        }

        $expression = match ($item->columnName) {
            'created_at' => 'UNIX_TIMESTAMP(`created_at`) AS applied_unix_timestamp',
            'updated_at' => 'UNIX_TIMESTAMP(`updated_at`) AS applied_unix_timestamp',
            default => throw new RuntimeException(
                __('Niet-ondersteunde timestampkolom.')
            ),
        };

        $record = $connection
            ->table($item->tableName)
            ->where('id', $item->recordKey['id'])
            ->select($item->columnName)
            ->selectRaw($expression)
            ->lockForUpdate()
            ->first();

        if ($record === null) {
            throw new RuntimeException(
                __('Het gecorrigeerde databaserecord bestaat niet meer.')
            );
        }

        if (
            $record->{$item->columnName} !== $proposal->proposedUtc
            || (string) $record->applied_unix_timestamp
                !== (string) $proposal->proposedUnixTimestamp
        ) {
            throw new RuntimeException(
                __('De gecorrigeerde timestamp is gewijzigd sinds de uitvoering.')
            );
        }
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    public function validateBatchReport(
        TimestampCorrectionBatch $batch,
        array $summary,
    ): void {
        if (
            $batch->report_identifier !== $summary['report_uuid']
            || $batch->schema_version !== $summary['schema_version']
            || $batch->inventory_count !== $summary['inventory_count']
            || $batch->source_timezone !== $summary['source_timezone']
            || $batch->git_commit !== $summary['git_commit']
            || $batch->inventory_at->format('Y-m-d H:i:s')
                !== CarbonImmutable::parse(
                    $summary['timing']['completed_at'],
                )->utc()->format('Y-m-d H:i:s')
        ) {
            throw new RuntimeException(
                __('De geregistreerde batchgegevens komen niet overeen met het rapport.')
            );
        }
    }

    /**
     * @param  array<string, mixed>  $record
     */
    public function validateLogAgainstReport(
        TimestampCorrectionLog $log,
        array $record,
    ): void {
        $registered = [
            'table_name' => $log->table_name,
            'record_key' => $log->record_key,
            'column_name' => $log->column_name,
            'identity_hash' => $log->identity_hash,
            'original_utc' => $log->original_utc->format('Y-m-d H:i:s'),
            'original_unix_timestamp' => $log->original_unix_timestamp,
            'proposed_utc' => $log->proposed_utc->format('Y-m-d H:i:s'),
            'proposed_unix_timestamp' => $log->proposed_unix_timestamp,
            'difference_seconds' => $log->difference_seconds,
            'source_timezone' => $log->source_timezone,
            'historical_local_time' => $log->historical_local_time,
            'historical_offset_seconds' => $log->historical_offset_seconds,
            'classification' => $log->classification->value,
            'reason' => $log->reason,
            'evidence' => $log->evidence,
            'proposal_sha256' => $log->proposal_sha256,
        ];

        foreach ($registered as $field => $value) {
            if (
                ! array_key_exists($field, $record)
                || $record[$field] !== $value
            ) {
                throw new RuntimeException(
                    __('Het geregistreerde correctielog wijkt af van het rapport: :field.', [
                        'field' => $field,
                    ])
                );
            }
        }
    }

    public function ensureNoConflictingRegistration(
        string $temporaryName,
        TimestampCorrectionProposal $proposal,
        ?string $excludedBatchId = null,
    ): void {
        $item = $proposal->inventoryItem;

        $query = DB::connection($temporaryName)
            ->table('timestamp_correction_logs as logs')
            ->join(
                'timestamp_correction_batches as batches',
                'batches.id',
                '=',
                'logs.timestamp_correction_batch_id',
            )
            ->where('batches.database_name', $item->databaseName)
            ->where(
                'batches.status',
                '!=',
                TimestampCorrectionBatchStatus::Cancelled->value,
            )
            ->where('logs.table_name', $item->tableName)
            ->where('logs.column_name', $item->columnName)
            ->whereRaw(
                "JSON_UNQUOTE(JSON_EXTRACT(logs.record_key, '$.id')) = ?",
                [$item->recordKey['id']],
            )
            ->whereNotIn('logs.status', [
                TimestampCorrectionStatus::Skipped->value,
                TimestampCorrectionStatus::Reverted->value,
            ]);

        if ($excludedBatchId !== null) {
            $query->where(
                'batches.id',
                '!=',
                $excludedBatchId,
            );
        }

        if ($query->exists()) {
            throw new RuntimeException(
                __('Voor deze timestamp bestaat al een actieve of niet-afgehandelde correctieregistratie.')
            );
        }
    }
}
