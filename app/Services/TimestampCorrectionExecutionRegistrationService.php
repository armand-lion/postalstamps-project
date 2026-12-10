<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampCorrectionExecutionContext;
use App\Enums\TimestampCorrectionBatchStatus;
use App\Enums\TimestampCorrectionStatus;
use App\Models\TimestampCorrectionBatch;
use App\Models\TimestampCorrectionLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class TimestampCorrectionExecutionRegistrationService
{
    private function validateExecutionContext(
        TimestampCorrectionExecutionContext $context,
    ): void {
        $context->ensureUsable();

        $connection = DB::connection(
            $context->connectionName,
        );

        if (
            config('app.timezone') !== 'UTC'
            || date_default_timezone_get() !== 'UTC'
            || $connection->getPdo() !== $context->pdo
            || $connection->transactionLevel() !== 1
            || ! $context->pdo->inTransaction()
        ) {
            throw new RuntimeException(
                __('Uitvoeringsregistratie vereist een actieve UTC-transactie.')
            );
        }

        $session = $connection->selectOne(
            'SELECT @@session.time_zone AS timezone',
            [],
            false,
        );

        if ($session->timezone !== '+00:00') {
            throw new RuntimeException(
                __('De databasesessie gebruikt geen UTC.')
            );
        }

        $lock = $connection->selectOne(
            'SELECT IS_USED_LOCK(?) = CONNECTION_ID() AS owned',
            [$context->lockName],
            false,
        );

        if (! in_array($lock->owned, [1, '1'], true)) {
            throw new RuntimeException(
                __('De exclusieve databasevergrendeling ontbreekt.')
            );
        }
    }

    private function findBatch(
        TimestampCorrectionExecutionContext $context,
        string $batchUuid,
    ): TimestampCorrectionBatch {
        if (! Str::isUuid($batchUuid)) {
            throw new RuntimeException(
                __('De correctiebatch heeft een ongeldige UUID.')
            );
        }

        $batch = TimestampCorrectionBatch::on(
            $context->connectionName,
        )
            ->where('uuid', $batchUuid)
            ->lockForUpdate()
            ->first();

        if ($batch === null) {
            throw new RuntimeException(
                __('De correctiebatch bestaat niet.')
            );
        }

        return $batch;
    }

    private function validateBatchEnvironment(
        TimestampCorrectionExecutionContext $context,
        TimestampCorrectionBatch $batch,
        string $connectionName,
    ): void {
        if (
            $batch->connection_name !== $connectionName
            || $batch->database_name !== $context->schema['database']
            || $batch->database_version !== $context->schema['version']
            || $batch->application_timezone !== 'UTC'
            || $batch->database_session_timezone !== '+00:00'
        ) {
            throw new RuntimeException(
                __('De correctiebatch behoort niet tot de actieve uitvoeringsomgeving.')
            );
        }
    }

    private function validateBatchCounts(
        TimestampCorrectionBatch $batch,
    ): void {
        if (
            $batch->approved_count < 1
            || $batch->skipped_count < 0
            || $batch->selected_count !==
                $batch->approved_count + $batch->skipped_count
            || $batch->inventory_count < $batch->selected_count
            || $batch->applied_count !== 0
            || $batch->reverted_count !== 0
        ) {
            throw new RuntimeException(
                __('De correctiebatch bevat ongeldige uitvoeringsaantallen.')
            );
        }
    }

    private function validateApprovalMetadata(
        TimestampCorrectionBatch $batch,
    ): void {
        if (
            $batch->approved_at === null
            || blank($batch->approved_by)
            || ! is_string($batch->approval_sha256)
            || preg_match(
                '/^[a-f0-9]{64}$/D',
                $batch->approval_sha256,
            ) !== 1
        ) {
            throw new RuntimeException(
                __('De goedkeuringsregistratie is onvolledig.')
            );
        }
    }

    private function validateUnfinishedBatch(
        TimestampCorrectionBatch $batch,
    ): void {
        if (
            $batch->execution_completed_at !== null
            || $batch->failed_at !== null
            || $batch->failure_reason !== null
            || $batch->cancelled_at !== null
            || $batch->reverted_at !== null
            || $batch->reversionAttempts()->exists()
        ) {
            throw new RuntimeException(
                __('De correctiebatch bevat tegenstrijdige uitvoeringsgegevens.')
            );
        }
    }

    /**
     * @return Collection<int, TimestampCorrectionLog>
     */
    private function getApprovedLogs(
        TimestampCorrectionBatch $batch,
    ): Collection {
        $logs = $batch->logs()
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($logs->count() !== $batch->selected_count) {
            throw new RuntimeException(
                __('Het aantal correctielogs komt niet overeen met de batch.')
            );
        }

        $approvedLogs = collect();
        $skippedCount = 0;

        foreach ($logs as $log) {
            if (
                $log->applied_at !== null
                || $log->applied_utc !== null
                || $log->applied_unix_timestamp !== null
                || $log->failed_at !== null
                || $log->failure_reason !== null
                || $log->reverted_at !== null
                || $log->reverted_utc !== null
                || $log->reverted_unix_timestamp !== null
            ) {
                throw new RuntimeException(
                    __('Een correctielog bevat eerdere uitvoeringsgegevens.')
                );
            }

            if ($log->status === TimestampCorrectionStatus::Approved) {
                if (
                    $log->approved_at === null
                    || $log->skipped_at !== null
                    || $log->skip_reason !== null
                ) {
                    throw new RuntimeException(
                        __('Een goedgekeurde correctielog is inconsistent.')
                    );
                }

                $approvedLogs->push($log);

                continue;
            }

            if ($log->status === TimestampCorrectionStatus::Skipped) {
                if (
                    $log->skipped_at === null
                    || $log->approved_at !== null
                    || blank($log->skip_reason)
                ) {
                    throw new RuntimeException(
                        __('Een overgeslagen correctielog is inconsistent.')
                    );
                }

                $skippedCount++;

                continue;
            }

            throw new RuntimeException(
                __('Een correctielog heeft een ongeldige uitvoeringsstatus.')
            );
        }

        if (
            $approvedLogs->count() !== $batch->approved_count
            || $skippedCount !== $batch->skipped_count
        ) {
            throw new RuntimeException(
                __('De statussen van de correctielogs komen niet overeen met de batch.')
            );
        }

        return $approvedLogs;
    }

    /**
     * @return array<string, mixed>
     */
    public function registerExecutionStart(
        TimestampCorrectionExecutionContext $context,
        string $connectionName,
        string $batchUuid,
        string $operator,
        string $backupUuid,
        string $backupHash,
        ?string $notes = null,
    ): array {
        $this->validateExecutionContext($context);

        $operator = trim($operator);
        $notes = $notes === null ? null : trim($notes);

        if ($operator === '' || mb_strlen($operator) > 255) {
            throw new RuntimeException(
                __('De uitvoerende operator is ongeldig.')
            );
        }

        if ($notes !== null && mb_strlen($notes) > 10000) {
            throw new RuntimeException(
                __('De uitvoeringsopmerkingen zijn te lang.')
            );
        }

        if (
            ! Str::isUuid($backupUuid)
            || preg_match('/^[a-f0-9]{64}$/D', $backupHash) !== 1
        ) {
            throw new RuntimeException(
                __('De identificatie van de uitvoeringsback-up is ongeldig.')
            );
        }

        $batch = $this->findBatch($context, $batchUuid);

        $this->validateBatchEnvironment(
            $context,
            $batch,
            $connectionName,
        );

        $this->validateBatchCounts($batch);
        $this->validateApprovalMetadata($batch);
        $this->validateUnfinishedBatch($batch);

        if (
            ! $batch->status->canTransitionTo(
                TimestampCorrectionBatchStatus::Executing,
            )
            || $batch->execution_started_at !== null
            || $batch->executed_by !== null
            || $batch->backup_identifier !== null
            || $batch->backup_sha256 !== null
        ) {
            throw new RuntimeException(
                __('De correctiebatch kan niet worden gestart.')
            );
        }

        $this->getApprovedLogs($batch);

        $batch->fill([
            'status' => TimestampCorrectionBatchStatus::Executing,
            'executed_by' => $operator,
            'execution_started_at' => now('UTC'),
            'execution_notes' => $notes,
            'backup_identifier' => $backupUuid,
            'backup_sha256' => $backupHash,
        ]);

        if (! $batch->save()) {
            throw new RuntimeException(
                __('De startregistratie kon niet worden opgeslagen.')
            );
        }

        $this->validateExecutionContext($context);

        return [
            'batch_id' => $batch->id,
            'batch_uuid' => $batch->uuid,
            'status' => $batch->status->value,
            'approved_count' => $batch->approved_count,
            'backup_identifier' => $batch->backup_identifier,
            'backup_sha256' => $batch->backup_sha256,
        ];
    }

    private function validateExecutingBatch(
        TimestampCorrectionExecutionContext $context,
        TimestampCorrectionBatch $batch,
        string $connectionName,
    ): void {
        $this->validateBatchEnvironment(
            $context,
            $batch,
            $connectionName,
        );

        $this->validateBatchCounts($batch);
        $this->validateApprovalMetadata($batch);
        $this->validateUnfinishedBatch($batch);

        if (
            $batch->status !== TimestampCorrectionBatchStatus::Executing
            || $batch->execution_started_at === null
            || blank($batch->executed_by)
            || ! is_string($batch->backup_identifier)
            || ! Str::isUuid($batch->backup_identifier)
            || ! is_string($batch->backup_sha256)
            || preg_match(
                '/^[a-f0-9]{64}$/D',
                $batch->backup_sha256,
            ) !== 1
        ) {
            throw new RuntimeException(
                __('De actieve uitvoeringsregistratie is ongeldig.')
            );
        }
    }

    /**
     * @param  array<array-key, mixed>  $recordKey
     */
    private function buildTimestampKey(
        string $table,
        array $recordKey,
        string $column,
    ): string {
        if (
            array_keys($recordKey) !== ['id']
            || ! is_string($recordKey['id'])
            || preg_match('/^[1-9][0-9]*$/D', $recordKey['id']) !== 1
            || preg_match('/^[a-zA-Z0-9_]+$/D', $table) !== 1
            || preg_match('/^[a-zA-Z0-9_]+$/D', $column) !== 1
        ) {
            throw new RuntimeException(
                __('Een timestamp heeft een ongeldige recordidentificatie.')
            );
        }

        return $table.':'.$recordKey['id'].':'.$column;
    }

    /**
     * @param  Collection<int, TimestampCorrectionLog>  $approvedLogs
     * @param  array<array-key, mixed>  $verifiedTimestamps
     * @return array<string, array{log: TimestampCorrectionLog, timestamp: array<array-key, mixed>}>
     */
    private function matchVerifiedTimestamps(
        Collection $approvedLogs,
        array $verifiedTimestamps,
    ): array {
        if ($approvedLogs->count() !== count($verifiedTimestamps)) {
            throw new RuntimeException(
                __('Het aantal geverifieerde timestamps komt niet overeen met de goedgekeurde correctielogs.')
            );
        }

        $expectedLogs = [];

        foreach ($approvedLogs as $log) {
            $key = $this->buildTimestampKey(
                $log->table_name,
                $log->record_key,
                $log->column_name,
            );

            if (isset($expectedLogs[$key])) {
                throw new RuntimeException(
                    __('De goedgekeurde correctielogs bevatten een dubbele timestamp.')
                );
            }

            $expectedLogs[$key] = $log;
        }

        $matched = [];

        foreach ($verifiedTimestamps as $timestamp) {
            if (
                ! is_array($timestamp)
                || count($timestamp) !== 5
                || ! is_string($timestamp['table_name'] ?? null)
                || ! is_array($timestamp['record_key'] ?? null)
                || ! is_string($timestamp['column_name'] ?? null)
                || ! is_string($timestamp['applied_utc'] ?? null)
                || ! is_int($timestamp['applied_unix_timestamp'] ?? null)
            ) {
                throw new RuntimeException(
                    __('Een geverifieerde timestamp heeft een ongeldige structuur.')
                );
            }

            $key = $this->buildTimestampKey(
                $timestamp['table_name'],
                $timestamp['record_key'],
                $timestamp['column_name'],
            );

            if (! isset($expectedLogs[$key])) {
                throw new RuntimeException(
                    __('Een geverifieerde timestamp heeft geen bijbehorende goedgekeurde correctielog.')
                );
            }

            if (isset($matched[$key])) {
                throw new RuntimeException(
                    __('Een geverifieerde timestamp is dubbel aangeleverd.')
                );
            }

            $log = $expectedLogs[$key];

            if (
                $log->getAttribute('proposed_utc') === null
                || $log->getAttribute('proposed_unix_timestamp') === null
                                || $timestamp['applied_utc'] !==
                                    $log->proposed_utc->utc()->format('Y-m-d H:i:s')
                                || $timestamp['applied_unix_timestamp'] !==
                                    $log->proposed_unix_timestamp
            ) {
                throw new RuntimeException(
                    __('Een geverifieerde timestamp wijkt af van de goedgekeurde correctielog.')
                );
            }

            $matched[$key] = [
                'log' => $log,
                'timestamp' => $timestamp,
            ];
        }

        return $matched;
    }

    /**
     * @param  array<array-key, mixed>  $verifiedTimestamps
     * @return array<string, mixed>
     */
    public function registerExecutionSuccess(
        TimestampCorrectionExecutionContext $context,
        string $connectionName,
        string $batchUuid,
        array $verifiedTimestamps,
    ): array {
        $this->validateExecutionContext($context);

        $batch = $this->findBatch($context, $batchUuid);

        $this->validateExecutingBatch(
            $context,
            $batch,
            $connectionName,
        );

        $approvedLogs = $this->getApprovedLogs($batch);

        $matched = $this->matchVerifiedTimestamps(
            $approvedLogs,
            $verifiedTimestamps,
        );

        $completedAt = now('UTC');

        foreach ($matched as $match) {
            $log = $match['log'];
            $timestamp = $match['timestamp'];

            $log->fill([
                'status' => TimestampCorrectionStatus::Applied,
                'applied_utc' => $timestamp['applied_utc'],
                'applied_unix_timestamp' => $timestamp['applied_unix_timestamp'],
                'applied_at' => $completedAt,
            ]);

            if (! $log->save()) {
                throw new RuntimeException(
                    __('Een correctielog kon niet worden bijgewerkt.')
                );
            }
        }

        $batch->fill([
            'status' => TimestampCorrectionBatchStatus::Applied,
            'applied_count' => count($matched),
            'execution_completed_at' => $completedAt,
        ]);

        if (! $batch->save()) {
            throw new RuntimeException(
                __('De succesvolle uitvoeringsregistratie kon niet worden opgeslagen.')
            );
        }

        $this->validateExecutionContext($context);

        return [
            'batch_id' => $batch->id,
            'batch_uuid' => $batch->uuid,
            'status' => $batch->status->value,
            'applied_count' => $batch->applied_count,
            'skipped_count' => $batch->skipped_count,
            'execution_completed_at' => $batch->execution_completed_at->utc()->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param  array<string, mixed>  $executionStart
     * @return array<string, mixed>
     */
    public function registerExecutionFailure(
        TimestampCorrectionExecutionContext $context,
        string $connectionName,
        string $batchUuid,
        array $executionStart,
        string $failureReason,
    ): array {
        $this->validateExecutionContext($context);

        $failureReason = trim($failureReason);

        if ($failureReason === '') {
            throw new RuntimeException(
                __('De reden van de mislukte uitvoering ontbreekt.')
            );
        }

        $failureReason = mb_substr($failureReason, 0, 10000);

        $batch = $this->findBatch($context, $batchUuid);

        $this->validateExecutingBatch(
            $context,
            $batch,
            $connectionName,
        );

        if (
            ($executionStart['batch_id'] ?? null) !== $batch->id
            || ($executionStart['batch_uuid'] ?? null) !== $batch->uuid
            || ($executionStart['status'] ?? null) !==
                TimestampCorrectionBatchStatus::Executing->value
            || ($executionStart['approved_count'] ?? null) !==
                $batch->approved_count
            || ($executionStart['backup_identifier'] ?? null) !==
                $batch->backup_identifier
            || ($executionStart['backup_sha256'] ?? null) !==
                $batch->backup_sha256
        ) {
            throw new RuntimeException(
                __('De foutregistratie komt niet overeen met de oorspronkelijke startregistratie.')
            );
        }

        if (! $batch->status->canTransitionTo(
            TimestampCorrectionBatchStatus::Failed,
        )) {
            throw new RuntimeException(
                __('De correctiebatch kan niet als mislukt worden geregistreerd.')
            );
        }

        $approvedLogs = $this->getApprovedLogs($batch);

        $failedAt = now('UTC');

        foreach ($approvedLogs as $log) {
            $log->fill([
                'status' => TimestampCorrectionStatus::Failed,
                'failed_at' => $failedAt,
                'failure_reason' => $failureReason,
            ]);

            if (! $log->save()) {
                throw new RuntimeException(
                    __('Een mislukte correctielog kon niet worden geregistreerd.')
                );
            }
        }

        $batch->fill([
            'status' => TimestampCorrectionBatchStatus::Failed,
            'failed_at' => $failedAt,
            'failure_reason' => $failureReason,
        ]);

        if (! $batch->save()) {
            throw new RuntimeException(
                __('De mislukte uitvoering kon niet worden geregistreerd.')
            );
        }

        $this->validateExecutionContext($context);

        return [
            'batch_id' => $batch->id,
            'batch_uuid' => $batch->uuid,
            'status' => $batch->status->value,
            'failed_count' => $approvedLogs->count(),
            'applied_count' => $batch->applied_count,
            'skipped_count' => $batch->skipped_count,
            'failed_at' => $batch->failed_at
                ->utc()
                ->format('Y-m-d H:i:s'),
            'failure_reason' => $batch->failure_reason,
        ];
    }
}
