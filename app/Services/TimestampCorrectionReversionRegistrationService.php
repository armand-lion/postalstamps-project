<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampCorrectionExecutionContext;
use App\Enums\TimestampCorrectionBatchStatus;
use App\Enums\TimestampCorrectionReversionAttemptStatus;
use App\Enums\TimestampCorrectionStatus;
use App\Models\TimestampCorrectionBatch;
use App\Models\TimestampCorrectionLog;
use App\Models\TimestampCorrectionReversionAttempt;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class TimestampCorrectionReversionRegistrationService
{
    public function __construct(
        private readonly TimestampCorrectionReversionValidationService $validationService,
    ) {}

    private function validateContext(
        TimestampCorrectionExecutionContext $context,
    ): void {
        $context->ensureUsable();

        $connection = DB::connection($context->connectionName);

        if (
            config('app.timezone') !== 'UTC'
            || date_default_timezone_get() !== 'UTC'
            || $connection->getPdo() !== $context->pdo
            || $connection->transactionLevel() !== 1
            || ! $context->pdo->inTransaction()
        ) {
            throw new RuntimeException(
                __('Herstelregistratie vereist een actieve UTC-transactie.')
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

    private function saveModel(
        TimestampCorrectionBatch|TimestampCorrectionLog|TimestampCorrectionReversionAttempt $model,
    ): void {
        if (! $model->save()) {
            throw new RuntimeException(
                __('De herstelregistratie kon niet worden opgeslagen.')
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildStartRegistration(
        TimestampCorrectionBatch $batch,
        TimestampCorrectionReversionAttempt $attempt,
    ): array {
        return [
            'batch_id' => $batch->id,
            'batch_uuid' => $batch->uuid,
            'status' => $batch->status->value,
            'attempt_id' => $attempt->id,
            'attempt_uuid' => $attempt->uuid,
            'attempt_status' => $attempt->status->value,
            'applied_count' => $batch->applied_count,
            'backup_identifier' => $attempt->backup_identifier,
            'backup_sha256' => $attempt->backup_sha256,
            'executed_by' => $attempt->executed_by,
            'started_at' => $attempt->started_at
                ->utc()
                ->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param  array<string, mixed>  $reversionStart
     * @return array{
     *     batch: TimestampCorrectionBatch,
     *     attempt: TimestampCorrectionReversionAttempt,
     *     applied_logs: Collection<int, TimestampCorrectionLog>
     * }
     */
    private function findActiveRegistration(
        TimestampCorrectionExecutionContext $context,
        string $connectionName,
        string $batchUuid,
        array $reversionStart,
    ): array {
        $this->validateContext($context);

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
            ->firstOrFail();

        if (
            $batch->status !== TimestampCorrectionBatchStatus::Reverting
            || $batch->connection_name !== $connectionName
            || $batch->database_name !== $context->schema['database']
            || $batch->database_version !== $context->schema['version']
            || $batch->application_timezone !== 'UTC'
            || $batch->database_session_timezone !== '+00:00'
            || $batch->applied_count < 1
            || $batch->applied_count !== $batch->approved_count
            || $batch->selected_count !==
                $batch->applied_count + $batch->skipped_count
            || $batch->reverted_count !== 0
            || $batch->execution_completed_at === null
            || $batch->reverted_at !== null
            || $batch->reverted_by !== null
            || $batch->reversion_notes !== null
            || $batch->reversion_sha256 !== null
            || $batch->failed_at !== null
            || $batch->failure_reason !== null
            || $batch->cancelled_at !== null
        ) {
            throw new RuntimeException(
                __('De actieve herstelbatch is inconsistent.')
            );
        }

        $attempts = $batch->reversionAttempts()
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $activeAttempt = null;

        foreach ($attempts as $attempt) {
            if (
                $attempt->status
                    === TimestampCorrectionReversionAttemptStatus::Failed
            ) {
                if (
                    $attempt->started_at === null
                    || $attempt->failed_at === null
                    || $attempt->failed_at->lt($attempt->started_at)
                    || blank($attempt->failure_reason)
                    || $attempt->completed_at !== null
                ) {
                    throw new RuntimeException(
                        __('Een eerdere herstelpoging is inconsistent.')
                    );
                }

                continue;
            }

            if (
                $activeAttempt !== null
                || $attempt->status
                    !== TimestampCorrectionReversionAttemptStatus::Executing
                || $attempt->started_at === null
                || $attempt->started_at->lt(
                    $batch->execution_completed_at,
                )
                || $attempt->completed_at !== null
                || $attempt->failed_at !== null
                || $attempt->failure_reason !== null
                || $attempt->report_sha256 !== null
            ) {
                throw new RuntimeException(
                    __('De actieve herstelpoging is inconsistent.')
                );
            }

            $activeAttempt = $attempt;
        }

        if (
            $activeAttempt === null
            || $this->buildStartRegistration(
                $batch,
                $activeAttempt,
            ) !== $reversionStart
        ) {
            throw new RuntimeException(
                __('De herstelpoging komt niet overeen met de oorspronkelijke startregistratie.')
            );
        }

        return [
            'batch' => $batch,
            'attempt' => $activeAttempt,
            'applied_logs' => $this->getAppliedLogs($batch),
        ];
    }

    /**
     * @return Collection<int, TimestampCorrectionLog>
     */
    private function getAppliedLogs(
        TimestampCorrectionBatch $batch,
    ): Collection {
        $logs = $batch->logs()
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $appliedLogs = collect();
        $skippedCount = 0;

        foreach ($logs as $log) {
            if (
                $log->reverted_at !== null
                || $log->reverted_utc !== null
                || $log->reverted_unix_timestamp !== null
                || $log->reversion_notes !== null
                || $log->failed_at !== null
                || $log->failure_reason !== null
            ) {
                throw new RuntimeException(
                    __('Een correctielog bevat tegenstrijdige herstelgegevens.')
                );
            }

            if ($log->status === TimestampCorrectionStatus::Applied) {
                if (
                    $log->approved_at === null
                    || $log->applied_at === null
                    || $log->getAttribute('original_utc') === null
                    || $log->getAttribute('original_unix_timestamp') === null
                    || $log->applied_utc === null
                    || $log->applied_unix_timestamp === null
                    || $log->applied_utc->format('Y-m-d H:i:s')
                        !== $log->getAttribute('proposed_utc')?->format('Y-m-d H:i:s')
                    || $log->applied_unix_timestamp
                        !== $log->proposed_unix_timestamp
                    || $log->original_utc->getTimestamp()
                        !== $log->original_unix_timestamp
                    || $log->applied_utc->getTimestamp()
                        !== $log->applied_unix_timestamp
                    || $log->skipped_at !== null
                    || $log->skip_reason !== null
                ) {
                    throw new RuntimeException(
                        __('Een uitgevoerd correctielog is inconsistent.')
                    );
                }

                $appliedLogs->push($log);

                continue;
            }

            if ($log->status === TimestampCorrectionStatus::Skipped) {
                if (
                    $log->skipped_at === null
                    || blank($log->skip_reason)
                    || $log->approved_at !== null
                    || $log->applied_at !== null
                    || $log->applied_utc !== null
                    || $log->applied_unix_timestamp !== null
                ) {
                    throw new RuntimeException(
                        __('Een overgeslagen correctielog is inconsistent.')
                    );
                }

                $skippedCount++;

                continue;
            }

            throw new RuntimeException(
                __('Een correctielog heeft een ongeldige herstelstatus.')
            );
        }

        if (
            $logs->count() !== $batch->selected_count
            || $appliedLogs->count() !== $batch->applied_count
            || $skippedCount !== $batch->skipped_count
        ) {
            throw new RuntimeException(
                __('De correctielogs komen niet overeen met de herstelbatch.')
            );
        }

        return $appliedLogs;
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
            || strlen($recordKey['id']) > 20
            || (
                strlen($recordKey['id']) === 20
                && strcmp(
                    $recordKey['id'],
                    '18446744073709551615',
                ) > 0
            )
            || preg_match('/^[a-zA-Z0-9_]+$/D', $table) !== 1
            || preg_match('/^[a-zA-Z0-9_]+$/D', $column) !== 1
        ) {
            throw new RuntimeException(
                __('Een herstelde timestamp heeft een ongeldige recordidentificatie.')
            );
        }

        return $table.':'.$recordKey['id'].':'.$column;
    }

    /**
     * @param  Collection<int, TimestampCorrectionLog>  $appliedLogs
     * @param  array<array-key, mixed>  $verifiedTimestamps
     * @return array<string, array{log: TimestampCorrectionLog, timestamp: array<array-key, mixed>}>
     */
    private function matchVerifiedTimestamps(
        Collection $appliedLogs,
        array $verifiedTimestamps,
    ): array {
        if ($appliedLogs->count() !== count($verifiedTimestamps)) {
            throw new RuntimeException(
                __('Het aantal geverifieerde herstelde timestamps is ongeldig.')
            );
        }

        $expectedLogs = [];

        foreach ($appliedLogs as $log) {
            $key = $this->buildTimestampKey(
                $log->table_name,
                $log->record_key,
                $log->column_name,
            );

            if (isset($expectedLogs[$key])) {
                throw new RuntimeException(
                    __('De correctielogs bevatten een dubbele timestamp.')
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
                || ! is_string($timestamp['reverted_utc'] ?? null)
                || ! is_int($timestamp['reverted_unix_timestamp'] ?? null)
            ) {
                throw new RuntimeException(
                    __('Een geverifieerde herstelde timestamp heeft een ongeldige structuur.')
                );
            }

            $key = $this->buildTimestampKey(
                $timestamp['table_name'],
                $timestamp['record_key'],
                $timestamp['column_name'],
            );

            if (
                ! isset($expectedLogs[$key])
                || isset($matched[$key])
            ) {
                throw new RuntimeException(
                    __('Een geverifieerde herstelde timestamp is onbekend of dubbel aangeleverd.')
                );
            }

            $log = $expectedLogs[$key];

            if (
                $timestamp['reverted_utc']
                    !== $log->original_utc->utc()->format('Y-m-d H:i:s')
                || $timestamp['reverted_unix_timestamp']
                    !== $log->original_unix_timestamp
            ) {
                throw new RuntimeException(
                    __('Een herstelde timestamp wijkt af van de oorspronkelijke waarde.')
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
     * @param  Collection<int, TimestampCorrectionLog>  $logs
     */
    private function verifyDatabaseValues(
        TimestampCorrectionExecutionContext $context,
        Collection $logs,
        bool $reverted,
    ): void {
        $connection = DB::connection($context->connectionName);

        foreach ($logs as $log) {
            $table = $log->table_name;
            $column = $log->column_name;

            $this->buildTimestampKey(
                $table,
                $log->record_key,
                $column,
            );

            if (
                ! isset($context->schema['tables'][$table])
                || ! in_array(
                    $column,
                    $context->schema['tables'][$table]['timestamp_columns'],
                    true,
                )
            ) {
                throw new RuntimeException(
                    __('De timestamp behoort niet tot het toegestane databaseschema.')
                );
            }

            $record = $connection
                ->table($table)
                ->where('id', $log->record_key['id'])
                ->select($column)
                ->selectRaw(match ($column) {
                    'created_at' => 'UNIX_TIMESTAMP(`created_at`) AS verified_unix_timestamp',
                    'updated_at' => 'UNIX_TIMESTAMP(`updated_at`) AS verified_unix_timestamp',
                    default => throw new RuntimeException(
                        __('Ongeldige timestampkolom voor herstelregistratie.')
                    ),
                })
                ->lockForUpdate()
                ->first();

            $expectedUtc = $reverted
                ? $log->original_utc
                : $log->applied_utc;

            $expectedUnix = $reverted
                ? $log->original_unix_timestamp
                : $log->applied_unix_timestamp;

            if (
                $record === null
                || $record->{$column}
                    !== $expectedUtc->utc()->format('Y-m-d H:i:s')
                || (string) $record->verified_unix_timestamp
                    !== (string) $expectedUnix
            ) {
                throw new RuntimeException(
                    __('De actuele databasewaarde komt niet overeen met de verwachte herstelwaarde.')
                );
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function registerReversionStart(
        TimestampCorrectionExecutionContext $context,
        string $connectionName,
        string $batchUuid,
        string $operator,
        string $backupUuid,
        string $backupHash,
    ): array {
        $this->validateContext($context);

        $operator = trim($operator);

        if ($operator === '' || mb_strlen($operator) > 255) {
            throw new RuntimeException(
                __('De uitvoerende hersteloperator is ongeldig.')
            );
        }

        $validated = $this->validationService->validateReversion(
            $connectionName,
            $context->connectionName,
            $context->schema,
            $batchUuid,
            $backupUuid,
            $backupHash,
        );

        $batch = $validated['batch'];

        if (! $batch->status->canTransitionTo(
            TimestampCorrectionBatchStatus::Reverting,
        )) {
            throw new RuntimeException(
                __('De correctiebatch kan niet worden hersteld.')
            );
        }

        $attempt = new TimestampCorrectionReversionAttempt;

        $attempt->setConnection($context->connectionName);

        $attempt->fill([
            'uuid' => (string) Str::uuid(),
            'timestamp_correction_batch_id' => $batch->id,
            'status' => TimestampCorrectionReversionAttemptStatus::Executing,
            'executed_by' => $operator,
            'backup_identifier' => $backupUuid,
            'backup_sha256' => $backupHash,
            'started_at' => now('UTC'),
        ]);

        $this->saveModel($attempt);

        $batch->status = TimestampCorrectionBatchStatus::Reverting;

        $this->saveModel($batch);

        $attempt->refresh();
        $batch->refresh();

        $this->validateContext($context);

        return $this->buildStartRegistration(
            $batch,
            $attempt,
        );
    }

    /**
     * @param  array<string, mixed>  $reversionStart
     * @param  array<array-key, mixed>  $verifiedTimestamps
     * @return array<string, mixed>
     */
    public function registerReversionSuccess(
        TimestampCorrectionExecutionContext $context,
        string $connectionName,
        string $batchUuid,
        array $reversionStart,
        array $verifiedTimestamps,
        string $reportHash,
        ?string $notes = null,
    ): array {
        $notes = $notes === null ? null : trim($notes);

        if (
            ($notes !== null && mb_strlen($notes) > 10000)
            || preg_match('/^[a-f0-9]{64}$/D', $reportHash) !== 1
        ) {
            throw new RuntimeException(
                __('De herstelopmerkingen of rapporthash zijn ongeldig.')
            );
        }

        $registration = $this->findActiveRegistration(
            $context,
            $connectionName,
            $batchUuid,
            $reversionStart,
        );

        $batch = $registration['batch'];
        $attempt = $registration['attempt'];
        $appliedLogs = $registration['applied_logs'];

        if (
            ! $batch->status->canTransitionTo(
                TimestampCorrectionBatchStatus::Reverted,
            )
            || ! $attempt->status->canTransitionTo(
                TimestampCorrectionReversionAttemptStatus::Completed,
            )
        ) {
            throw new RuntimeException(
                __('De herstelpoging kan niet worden voltooid.')
            );
        }

        $matched = $this->matchVerifiedTimestamps(
            $appliedLogs,
            $verifiedTimestamps,
        );

        $this->verifyDatabaseValues(
            $context,
            $appliedLogs,
            true,
        );

        $completedAt = now('UTC');

        foreach ($matched as $match) {
            $log = $match['log'];
            $timestamp = $match['timestamp'];

            $log->fill([
                'status' => TimestampCorrectionStatus::Reverted,
                'reverted_utc' => $timestamp['reverted_utc'],
                'reverted_unix_timestamp' => $timestamp['reverted_unix_timestamp'],
                'reverted_at' => $completedAt,
                'reversion_notes' => $notes,
            ]);

            $this->saveModel($log);
        }

        $attempt->fill([
            'status' => TimestampCorrectionReversionAttemptStatus::Completed,
            'completed_at' => $completedAt,
            'report_sha256' => $reportHash,
        ]);

        $this->saveModel($attempt);

        $batch->fill([
            'status' => TimestampCorrectionBatchStatus::Reverted,
            'reverted_count' => count($matched),
            'reverted_by' => $attempt->executed_by,
            'reverted_at' => $completedAt,
            'reversion_notes' => $notes,
            'reversion_sha256' => $reportHash,
        ]);

        $this->saveModel($batch);

        $this->validateContext($context);

        return [
            'batch_id' => $batch->id,
            'batch_uuid' => $batch->uuid,
            'status' => $batch->status->value,
            'attempt_id' => $attempt->id,
            'attempt_uuid' => $attempt->uuid,
            'attempt_status' => $attempt->status->value,
            'applied_count' => $batch->applied_count,
            'reverted_count' => $batch->reverted_count,
            'skipped_count' => $batch->skipped_count,
            'reverted_at' => $completedAt->format('Y-m-d H:i:s'),
            'report_sha256' => $reportHash,
        ];
    }

    /**
     * @param  array<string, mixed>  $reversionStart
     * @return array<string, mixed>
     */
    public function registerReversionFailure(
        TimestampCorrectionExecutionContext $context,
        string $connectionName,
        string $batchUuid,
        array $reversionStart,
        string $failureReason,
    ): array {
        $failureReason = trim($failureReason);

        if ($failureReason === '') {
            throw new RuntimeException(
                __('De reden van de mislukte herstelpoging ontbreekt.')
            );
        }

        $failureReason = mb_substr($failureReason, 0, 10000);

        $registration = $this->findActiveRegistration(
            $context,
            $connectionName,
            $batchUuid,
            $reversionStart,
        );

        $batch = $registration['batch'];
        $attempt = $registration['attempt'];

        if (
            ! $batch->status->canTransitionTo(
                TimestampCorrectionBatchStatus::Applied,
            )
            || ! $attempt->status->canTransitionTo(
                TimestampCorrectionReversionAttemptStatus::Failed,
            )
        ) {
            throw new RuntimeException(
                __('De mislukte herstelpoging kan niet worden geregistreerd.')
            );
        }

        $this->verifyDatabaseValues(
            $context,
            $registration['applied_logs'],
            false,
        );

        $failedAt = now('UTC');

        $attempt->fill([
            'status' => TimestampCorrectionReversionAttemptStatus::Failed,
            'failed_at' => $failedAt,
            'failure_reason' => $failureReason,
        ]);

        $this->saveModel($attempt);

        $batch->status = TimestampCorrectionBatchStatus::Applied;

        $this->saveModel($batch);

        $this->validateContext($context);

        return [
            'batch_id' => $batch->id,
            'batch_uuid' => $batch->uuid,
            'status' => $batch->status->value,
            'attempt_id' => $attempt->id,
            'attempt_uuid' => $attempt->uuid,
            'attempt_status' => $attempt->status->value,
            'applied_count' => $batch->applied_count,
            'reverted_count' => $batch->reverted_count,
            'skipped_count' => $batch->skipped_count,
            'failed_at' => $failedAt->format('Y-m-d H:i:s'),
            'failure_reason' => $failureReason,
        ];
    }
}
