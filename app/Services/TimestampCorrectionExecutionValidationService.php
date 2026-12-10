<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampCorrectionProposal;
use App\Enums\TimestampCorrectionBatchStatus;
use App\Enums\TimestampCorrectionStatus;
use App\Models\TimestampCorrectionBatch;
use App\Models\TimestampCorrectionLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class TimestampCorrectionExecutionValidationService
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
                __('De uitvoeringsvalidatie vereist een actieve UTC-transactie.')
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
     * @param  array<string, mixed>|null  $executionStart
     */
    private function validateBatch(
        TimestampCorrectionBatch $batch,
        string $connectionName,
        array $schema,
        ?array $executionStart = null,
    ): void {
        $expectedStatus = $executionStart === null
            ? TimestampCorrectionBatchStatus::Approved
            : TimestampCorrectionBatchStatus::Executing;

        if ($batch->status !== $expectedStatus) {
            throw new RuntimeException(
                $executionStart === null
                    ? __('Alleen goedgekeurde correctiebatches mogen worden uitgevoerd.')
                    : __('De gestarte correctiebatch heeft een ongeldige status.')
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
            || $batch->applied_count !== 0
            || $batch->reverted_count !== 0
        ) {
            throw new RuntimeException(
                __('De correctiebatch bevat inconsistente aantallen.')
            );
        }

        if (
            $batch->approved_at === null
            || ! is_string($batch->approved_by)
            || trim($batch->approved_by) === ''
            || $batch->approval_sha256 === null
            || $batch->execution_completed_at !== null
            || $batch->failed_at !== null
            || $batch->failure_reason !== null
            || $batch->cancelled_at !== null
            || $batch->reverted_at !== null
        ) {
            throw new RuntimeException(
                __('De correctiebatch bevat ongeldige uitvoeringsgegevens.')
            );
        }

        if ($executionStart === null) {
            if (
                $batch->execution_started_at !== null
                || $batch->executed_by !== null
                || $batch->backup_identifier !== null
                || $batch->backup_sha256 !== null
            ) {
                throw new RuntimeException(
                    __('De correctiebatch bevat ongeldige uitvoeringsgegevens.')
                );
            }
        } else {
            if (
                $batch->execution_started_at === null
                || blank($batch->executed_by)
                || (string) $batch->id !==
                    (string) ($executionStart['batch_id'] ?? '')
                || $batch->uuid !==
                    ($executionStart['batch_uuid'] ?? null)
                || $batch->approved_count !==
                    ($executionStart['approved_count'] ?? null)
                || $batch->backup_identifier !==
                    ($executionStart['backup_identifier'] ?? null)
                || $batch->backup_sha256 !==
                    ($executionStart['backup_sha256'] ?? null)
            ) {
                throw new RuntimeException(
                    __('De correctiebatch komt niet overeen met de startregistratie.')
                );
            }
        }

        if ($batch->reversionAttempts()->exists()) {
            throw new RuntimeException(
                __('De correctiebatch bevat eerdere herstelpogingen.')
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

        $approvedCount = 0;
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
                        __('Een goedgekeurd correctielog is inconsistent.')
                    );
                }

                $approvedCount++;

                continue;
            }

            if ($log->status === TimestampCorrectionStatus::Skipped) {
                if (
                    $log->skipped_at === null
                    || $log->approved_at !== null
                    || ! is_string($log->skip_reason)
                    || trim($log->skip_reason) === ''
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
            $approvedCount !== $batch->approved_count
            || $skippedCount !== $batch->skipped_count
        ) {
            throw new RuntimeException(
                __('De logstatussen komen niet overeen met de batchaantallen.')
            );
        }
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
        $approvedProposals = [];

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
                &$approvedProposals,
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

                if ($log->status !== TimestampCorrectionStatus::Approved) {
                    return;
                }

                $this->validationService->verifyHistoricalEvidence(
                    $proposal,
                );

                $this->validationService->ensureNoConflictingRegistration(
                    $temporaryName,
                    $proposal,
                    (string) $batch->id,
                );

                $this->validationService->verifyOriginalValue(
                    $temporaryName,
                    $proposal,
                );

                $approvedProposals[$identity] = $proposal;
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
            || count($approvedProposals) !== $batch->approved_count
        ) {
            throw new RuntimeException(
                __('Niet alle geregistreerde correctievoorstellen zijn teruggevonden.')
            );
        }

        return $approvedProposals;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>|null  $executionStart
     * @return array{
     *     batch: TimestampCorrectionBatch,
     *     logs: Collection<int, TimestampCorrectionLog>,
     *     approved_proposals: array<array-key, TimestampCorrectionProposal>,
     *     approval_document: array<string, mixed>,
     *     backup: array<string, mixed>,
     *     restore_verification: array<array-key, mixed>,
     *     selected_backup_verification: array<string, mixed>
     * }
     */
    public function validateExecution(
        string $connectionName,
        string $temporaryName,
        array $schema,
        string $batchUuid,
        string $backupUuid,
        string $backupHash,
        ?array $executionStart = null,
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
            $executionStart,
        );

        if (
            $executionStart !== null
            && (
                $batch->backup_identifier !== $backupUuid
                || $batch->backup_sha256 !== $backupHash
            )
        ) {
            throw new RuntimeException(
                __('De uitvoeringsback-up komt niet overeen met de startregistratie.')
            );
        }

        $logs = TimestampCorrectionLog::on($temporaryName)
            ->where('timestamp_correction_batch_id', $batch->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $this->validateLogs($batch, $logs);

        $approvalDocument = $this->approvalDocumentService
            ->validateApprovedBatch($batch, $logs);

        $validatedBackup = $this->backupService->validateBackup(
            $batch,
            $backupUuid,
            $backupHash,
            'execution',
        );

        $restoreVerification = $this->restoreVerificationService
            ->validateRestoreVerification(
                $validatedBackup,
                $batch->approved_count,
            );

        $selectedBackupVerification = $this->selectedBackupService
            ->validateSelectedBackup(
                $validatedBackup,
                $logs,
                'execution',
            );

        $approvedProposals = $this->validateRegisteredProposals(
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
            'approved_proposals' => $approvedProposals,
            'approval_document' => $approvalDocument,
            'backup' => $validatedBackup,
            'restore_verification' => $restoreVerification,
            'selected_backup_verification' => $selectedBackupVerification,
        ];
    }
}
