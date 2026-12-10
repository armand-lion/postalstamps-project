<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampCorrectionProposal;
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

class TimestampCorrectionReversionValidationService
{
    public function __construct(
        private readonly TimestampCorrectionValidationService $validationService,
        private readonly TimestampCorrectionReportService $reportService,
        private readonly TimestampCorrectionApprovalDocumentService $approvalDocumentService,
        private readonly TimestampCorrectionBackupService $backupService,
        private readonly TimestampCorrectionRestoreVerificationService $restoreVerificationService,
        private readonly TimestampCorrectionSelectedBackupService $selectedBackupService,
        private readonly TimestampInventoryService $inventoryService,
    ) {}

    private function validateTransaction(string $temporaryName): void
    {
        $connection = DB::connection($temporaryName);

        if (
            config('app.timezone') !== 'UTC'
            || date_default_timezone_get() !== 'UTC'
            || $connection->transactionLevel() !== 1
            || ! $connection->getPdo()->inTransaction()
            || $this->inventoryService->getSessionTimezone($temporaryName)
                !== '+00:00'
        ) {
            throw new RuntimeException(
                __('De herstelvalidatie vereist een actieve UTC-transactie.')
            );
        }
    }

    private function findBatch(
        string $temporaryName,
        string $batchUuid,
    ): TimestampCorrectionBatch {
        if (! Str::isUuid($batchUuid)) {
            throw new RuntimeException(
                __('De correctiebatch heeft een ongeldige UUID.')
            );
        }

        $batch = TimestampCorrectionBatch::on($temporaryName)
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

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>|null  $reversionStart
     */
    private function validateBatch(
        TimestampCorrectionBatch $batch,
        string $connectionName,
        array $schema,
        ?array $reversionStart = null,
    ): void {
        $expectedStatus = $reversionStart === null
            ? TimestampCorrectionBatchStatus::Applied
            : TimestampCorrectionBatchStatus::Reverting;

        if ($batch->status !== $expectedStatus) {
            throw new RuntimeException(
                __('De correctiebatch heeft geen geldige herstelstatus.')
            );
        }

        if (
            $batch->connection_name !== $connectionName
            || $batch->database_name !== $schema['database']
            || $batch->database_version !== $schema['version']
            || $batch->application_timezone !== 'UTC'
            || $batch->database_session_timezone !== '+00:00'
        ) {
            throw new RuntimeException(
                __('De databaseomgeving komt niet overeen met de correctiebatch.')
            );
        }

        if (
            $batch->approved_count < 1
            || $batch->skipped_count < 0
            || $batch->selected_count !==
                $batch->approved_count + $batch->skipped_count
            || $batch->inventory_count < $batch->selected_count
            || $batch->applied_count !== $batch->approved_count
            || $batch->reverted_count !== 0
        ) {
            throw new RuntimeException(
                __('De correctiebatch bevat inconsistente herstelaantallen.')
            );
        }

        if (
            $batch->approved_at === null
            || blank($batch->approved_by)
            || $batch->execution_started_at === null
            || $batch->execution_completed_at === null
            || blank($batch->executed_by)
            || ! Str::isUuid($batch->backup_identifier ?? '')
            || ! preg_match(
                '/\A[a-f0-9]{64}\z/',
                $batch->backup_sha256 ?? '',
            )
            || $batch->approved_at->gt($batch->execution_started_at)
            || $batch->execution_started_at->gt(
                $batch->execution_completed_at,
            )
            || $batch->failed_at !== null
            || $batch->failure_reason !== null
            || $batch->cancelled_at !== null
            || $batch->cancelled_by !== null
            || $batch->cancellation_reason !== null
            || $batch->cancellation_sha256 !== null
            || $batch->reverted_at !== null
            || $batch->reverted_by !== null
            || $batch->reversion_notes !== null
            || $batch->reversion_sha256 !== null
        ) {
            throw new RuntimeException(
                __('De correctiebatch bevat ongeldige uitvoerings- of herstelgegevens.')
            );
        }
    }

    /**
     * @param  Collection<int, TimestampCorrectionLog>  $logs
     */
    private function validateLogs(
        TimestampCorrectionBatch $batch,
        Collection $logs,
    ): void {
        if ($logs->count() !== $batch->selected_count) {
            throw new RuntimeException(
                __('Het aantal correctielogs komt niet overeen met de batch.')
            );
        }

        $appliedCount = 0;
        $skippedCount = 0;

        foreach ($logs as $log) {
            if (
                $log->failed_at !== null
                || $log->failure_reason !== null
                || $log->reverted_at !== null
                || $log->reverted_utc !== null
                || $log->reverted_unix_timestamp !== null
                || $log->reversion_notes !== null
            ) {
                throw new RuntimeException(
                    __('Een correctielog bevat ongeldige eerdere herstelgegevens.')
                );
            }

            if ($log->status === TimestampCorrectionStatus::Applied) {
                if (
                    $log->approved_at === null
                    || $log->applied_at === null
                    || $log->applied_utc === null
                    || $log->applied_unix_timestamp === null
                    || $log->applied_utc->format('Y-m-d H:i:s')
                        !== $log->getAttribute('proposed_utc')?->format('Y-m-d H:i:s')
                    || $log->applied_unix_timestamp
                        !== $log->proposed_unix_timestamp
                    || $log->applied_utc->getTimestamp()
                        !== $log->applied_unix_timestamp
                    || $log->approved_at->gt($log->applied_at)
                    || $log->applied_at->lt(
                        $batch->execution_started_at,
                    )
                    || $log->applied_at->gt(
                        $batch->execution_completed_at,
                    )
                    || $log->skipped_at !== null
                    || $log->skip_reason !== null
                ) {
                    throw new RuntimeException(
                        __('Een uitgevoerd correctielog is inconsistent.')
                    );
                }

                $appliedCount++;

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
            $appliedCount !== $batch->applied_count
            || $skippedCount !== $batch->skipped_count
        ) {
            throw new RuntimeException(
                __('De logstatussen komen niet overeen met de herstelaantallen.')
            );
        }
    }

    /**
     * @param  array<string, mixed>|null  $reversionStart
     */
    private function validateReversionAttempts(
        string $temporaryName,
        TimestampCorrectionBatch $batch,
        string $backupUuid,
        string $backupHash,
        ?array $reversionStart = null,
    ): ?TimestampCorrectionReversionAttempt {
        $attempts = TimestampCorrectionReversionAttempt::on($temporaryName)
            ->where('timestamp_correction_batch_id', $batch->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $activeAttempt = null;

        foreach ($attempts as $attempt) {
            if (
                ! Str::isUuid($attempt->uuid)
                || blank($attempt->executed_by)
                || ! Str::isUuid($attempt->backup_identifier)
                || ! preg_match(
                    '/\A[a-f0-9]{64}\z/',
                    $attempt->backup_sha256,
                )
                || $attempt->started_at === null
                || $attempt->started_at->lt(
                    $batch->execution_completed_at,
                )
            ) {
                throw new RuntimeException(
                    __('Een eerdere herstelpoging bevat ongeldige registratiegegevens.')
                );
            }

            if (
                $attempt->status
                    === TimestampCorrectionReversionAttemptStatus::Failed
            ) {
                if (
                    $attempt->failed_at === null
                    || $attempt->failed_at->lt($attempt->started_at)
                    || blank($attempt->failure_reason)
                    || $attempt->completed_at !== null
                ) {
                    throw new RuntimeException(
                        __('Een mislukte herstelpoging is inconsistent.')
                    );
                }

                if (
                    $attempt->backup_identifier === $backupUuid
                    || $attempt->backup_sha256 === $backupHash
                ) {
                    throw new RuntimeException(
                        __('Een nieuwe herstelpoging vereist een afzonderlijke back-up.')
                    );
                }

                continue;
            }

            if (
                $reversionStart === null
                || $activeAttempt !== null
                || $attempt->status
                    !== TimestampCorrectionReversionAttemptStatus::Executing
                || (string) $attempt->id
                    !== (string) ($reversionStart['attempt_id'] ?? '')
                || $attempt->uuid
                    !== ($reversionStart['attempt_uuid'] ?? null)
                || (string) $batch->id
                    !== (string) ($reversionStart['batch_id'] ?? '')
                || $batch->uuid
                    !== ($reversionStart['batch_uuid'] ?? null)
                || $attempt->backup_identifier !== $backupUuid
                || $attempt->backup_sha256 !== $backupHash
                || $attempt->completed_at !== null
                || $attempt->failed_at !== null
                || $attempt->failure_reason !== null
                || $attempt->report_sha256 !== null
            ) {
                throw new RuntimeException(
                    __('Een eerdere of actieve herstelpoging verhindert het herstel.')
                );
            }

            $activeAttempt = $attempt;
        }

        if ($reversionStart !== null && $activeAttempt === null) {
            throw new RuntimeException(
                __('De geregistreerde actieve herstelpoging ontbreekt.')
            );
        }

        return $activeAttempt;
    }

    /**
     * @param  Collection<int, TimestampCorrectionLog>  $logs
     * @param  array<string, mixed>  $schema
     * @return array<array-key, TimestampCorrectionProposal>
     */
    private function validateRegisteredProposals(
        TimestampCorrectionBatch $batch,
        Collection $logs,
        string $connectionName,
        string $temporaryName,
        array $schema,
    ): array {
        $registeredLogs = $logs->keyBy('identity_hash');

        if ($registeredLogs->count() !== $logs->count()) {
            throw new RuntimeException(
                __('De correctiebatch bevat dubbele identiteiten.')
            );
        }

        $found = [];
        $appliedProposals = [];

        $summary = $this->reportService->readPublishedInventory(
            $batch->report_identifier,
            $batch->report_sha256,
            function (
                array $record,
                TimestampCorrectionProposal $proposal,
            ) use (
                $batch,
                $registeredLogs,
                $connectionName,
                $temporaryName,
                $schema,
                &$found,
                &$appliedProposals,
            ): void {
                $identity = $record['identity_hash'];

                $log = $registeredLogs->get($identity);

                if ($log === null) {
                    return;
                }

                if (isset($found[$identity])) {
                    throw new RuntimeException(
                        __('Het rapport bevat een dubbele geregistreerde identiteit.')
                    );
                }

                $this->validationService->validateLogAgainstReport(
                    $log,
                    $record,
                );

                $this->validationService->validateProposal(
                    $proposal,
                    $connectionName,
                    $schema,
                );

                $found[$identity] = true;

                if ($log->status !== TimestampCorrectionStatus::Applied) {
                    return;
                }

                $this->validationService->ensureNoConflictingRegistration(
                    $temporaryName,
                    $proposal,
                    (string) $batch->id,
                );

                $this->validationService->verifyAppliedValue(
                    $temporaryName,
                    $proposal,
                );

                $appliedProposals[$identity] = $proposal;
            },
        );

        $this->validationService->validateReportDatabase(
            $summary,
            $connectionName,
            $schema,
        );

        $this->validationService->validateBatchReport(
            $batch,
            $summary,
        );

        if (
            count($found) !== $logs->count()
            || count($appliedProposals) !== $batch->applied_count
        ) {
            throw new RuntimeException(
                __('Niet alle geregistreerde herstelvoorstellen zijn teruggevonden.')
            );
        }

        return $appliedProposals;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>|null  $reversionStart
     * @return array{
     *     batch: TimestampCorrectionBatch,
     *     logs: Collection<int, TimestampCorrectionLog>,
     *     active_attempt: TimestampCorrectionReversionAttempt|null,
     *     applied_proposals: array<array-key, TimestampCorrectionProposal>,
     *     approval_document: array<string, mixed>,
     *     backup: array<string, mixed>,
     *     restore_verification: array<array-key, mixed>,
     *     selected_backup_verification: array<string, mixed>
     * }
     */
    public function validateReversion(
        string $connectionName,
        string $temporaryName,
        array $schema,
        string $batchUuid,
        string $backupUuid,
        string $backupHash,
        ?array $reversionStart = null,
    ): array {
        $this->validateTransaction($temporaryName);

        $this->validationService->validateRegistrationTables(
            $temporaryName,
        );

        $batch = $this->findBatch(
            $temporaryName,
            $batchUuid,
        );

        $this->validateBatch(
            $batch,
            $connectionName,
            $schema,
            $reversionStart,
        );

        if (
            $batch->backup_identifier === $backupUuid
            || $batch->backup_sha256 === $backupHash
        ) {
            throw new RuntimeException(
                __('De oorspronkelijke uitvoeringsback-up mag niet als herstelback-up worden gebruikt.')
            );
        }

        $activeAttempt = $this->validateReversionAttempts(
            $temporaryName,
            $batch,
            $backupUuid,
            $backupHash,
            $reversionStart,
        );

        $logs = TimestampCorrectionLog::on($temporaryName)
            ->where('timestamp_correction_batch_id', $batch->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $this->validateLogs($batch, $logs);

        $approvalDocument = $this->approvalDocumentService
            ->validateAppliedBatch($batch, $logs);

        $validatedBackup = $this->backupService->validateBackup(
            $batch,
            $backupUuid,
            $backupHash,
            'reversion',
        );

        $restoreVerification = $this->restoreVerificationService
            ->validateRestoreVerification(
                $validatedBackup,
                $batch->applied_count,
            );

        $selectedBackupVerification = $this->selectedBackupService
            ->validateSelectedBackup(
                $validatedBackup,
                $logs,
                'reversion',
            );

        $appliedProposals = $this->validateRegisteredProposals(
            $batch,
            $logs,
            $connectionName,
            $temporaryName,
            $schema,
        );

        $this->validateTransaction($temporaryName);

        return [
            'batch' => $batch,
            'logs' => $logs,
            'active_attempt' => $activeAttempt,
            'applied_proposals' => $appliedProposals,
            'approval_document' => $approvalDocument,
            'backup' => $validatedBackup,
            'restore_verification' => $restoreVerification,
            'selected_backup_verification' => $selectedBackupVerification,
        ];
    }
}
