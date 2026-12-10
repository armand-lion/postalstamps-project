<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampCorrectionExecutionContext;
use App\Enums\TimestampCorrectionBatchStatus;
use App\Enums\TimestampCorrectionReversionAttemptStatus;
use App\Enums\TimestampCorrectionStatus;
use App\Models\TimestampCorrectionBatch;
use Illuminate\Support\Str;
use RuntimeException;

class TimestampCorrectionRecoveryService
{
    public function __construct(
        private readonly TimestampCorrectionTransactionService $transactionService,
        private readonly TimestampCorrectionValidationService $validationService,
        private readonly TimestampCorrectionReportService $reportService,
        private readonly TimestampCorrectionApprovalDocumentService $approvalDocumentService,
        private readonly TimestampCorrectionExecutionRegistrationService $executionRegistrationService,
        private readonly TimestampCorrectionReversionRegistrationService $reversionRegistrationService,
        private readonly TimestampCorrectionFileService $fileService,
        private readonly TimestampCorrectionCancellationDocumentService $cancellationDocumentService,
        private readonly TimestampCorrectionReversionDocumentService $reversionDocumentService,
    ) {}

    private function findBatch(
        TimestampCorrectionExecutionContext $context,
        string $connectionName,
        string $batchUuid,
    ): TimestampCorrectionBatch {
        $this->validationService->validateRegistrationTables(
            $context->connectionName,
        );

        $batch = TimestampCorrectionBatch::on(
            $context->connectionName,
        )
            ->where('uuid', $batchUuid)
            ->lockForUpdate()
            ->firstOrFail();

        if (
            $batch->connection_name !== $connectionName
            || $batch->database_name !== $context->schema['database']
            || $batch->database_version !== $context->schema['version']
            || $batch->application_timezone !== 'UTC'
            || $batch->database_session_timezone !== '+00:00'
        ) {
            throw new RuntimeException(
                __('De correctiebatch behoort niet tot de actieve databaseomgeving.')
            );
        }

        return $batch;
    }

    private function verifyRegisteredProposals(
        TimestampCorrectionExecutionContext $context,
        string $connectionName,
        TimestampCorrectionBatch $batch,
        bool $applied,
    ): int {
        $logs = $batch->logs()
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('identity_hash');

        if ($logs->count() !== $batch->selected_count) {
            throw new RuntimeException(
                __('Het aantal geregistreerde correctielogs is inconsistent.')
            );
        }

        if ($applied) {
            $this->approvalDocumentService->validateAppliedBatch(
                $batch,
                $logs,
            );
        } else {
            $this->approvalDocumentService->validateApprovedBatch(
                $batch,
                $logs,
            );
        }

        $summary = $this->reportService->validatePublishedReport(
            $batch->report_identifier,
            $batch->report_sha256,
        );

        $this->validationService->validateReportDatabase(
            $summary,
            $connectionName,
            $context->schema,
        );

        $this->validationService->validateBatchReport(
            $batch,
            $summary,
        );

        $verified = [];
        $verifiedCount = 0;

        $this->reportService->readPublishedInventory(
            $batch->report_identifier,
            $batch->report_sha256,
            function (array $record, $proposal) use (
                $context,
                $connectionName,
                $batch,
                $logs,
                $applied,
                &$verified,
                &$verifiedCount,
            ): void {
                $identityHash = $record['identity_hash'];

                if (! $logs->has($identityHash)) {
                    return;
                }

                if (isset($verified[$identityHash])) {
                    throw new RuntimeException(
                        __('Een geregistreerde correctie-identiteit komt dubbel voor.')
                    );
                }

                $log = $logs->get($identityHash);

                $this->validationService->validateLogAgainstReport(
                    $log,
                    $record,
                );

                $this->validationService->validateProposal(
                    $proposal,
                    $connectionName,
                    $context->schema,
                );

                if ($log->status !== TimestampCorrectionStatus::Skipped) {
                    $expectedStatus = $applied
                        ? TimestampCorrectionStatus::Applied
                        : TimestampCorrectionStatus::Approved;

                    if ($log->status !== $expectedStatus) {
                        throw new RuntimeException(
                            __('Een correctielog heeft een onverwachte status.')
                        );
                    }

                    $this->validationService
                        ->ensureNoConflictingRegistration(
                            $context->connectionName,
                            $proposal,
                            (string) $batch->id,
                        );

                    if ($applied) {
                        $this->validationService->verifyAppliedValue(
                            $context->connectionName,
                            $proposal,
                        );
                    } else {
                        $this->validationService->verifyOriginalValue(
                            $context->connectionName,
                            $proposal,
                        );
                    }

                    $verifiedCount++;
                }

                $verified[$identityHash] = true;
            },
        );

        $expectedCount = $applied
            ? $batch->applied_count
            : $batch->approved_count;

        if (
            count($verified) !== $logs->count()
            || $verifiedCount !== $expectedCount
            || $verifiedCount < 1
        ) {
            throw new RuntimeException(
                __('Niet alle geregistreerde timestamps konden worden geverifieerd.')
            );
        }

        return $verifiedCount;
    }

    /**
     * @return array<string, mixed>
     */
    private function recoverExecution(
        TimestampCorrectionExecutionContext $context,
        string $connectionName,
        TimestampCorrectionBatch $batch,
        string $operator,
        string $notes,
    ): array {
        if ($batch->reversionAttempts()->exists()) {
            throw new RuntimeException(
                __('Een actieve uitvoeringsbatch bevat onverwachte herstelpogingen.')
            );
        }

        $verifiedCount = $this->verifyRegisteredProposals(
            $context,
            $connectionName,
            $batch,
            false,
        );

        $executionStart = [
            'batch_id' => $batch->id,
            'batch_uuid' => $batch->uuid,
            'status' => $batch->status->value,
            'approved_count' => $batch->approved_count,
            'backup_identifier' => $batch->backup_identifier,
            'backup_sha256' => $batch->backup_sha256,
        ];

        $result = $this->executionRegistrationService
            ->registerExecutionFailure(
                $context,
                $connectionName,
                $batch->uuid,
                $executionStart,
                $this->buildRecoveryReason(
                    __('Alle oorspronkelijke timestamps zijn geverifieerd.'),
                    $operator,
                    $notes,
                ),
            );

        return [
            ...$result,
            'recovery_action' => 'execution_failure_registered',
            'verified_timestamp_count' => $verifiedCount,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function recoverReversion(
        TimestampCorrectionExecutionContext $context,
        string $connectionName,
        TimestampCorrectionBatch $batch,
        string $operator,
        string $notes,
    ): array {
        $attempts = $batch->reversionAttempts()
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter(
                fn ($attempt) => $attempt->status
                    === TimestampCorrectionReversionAttemptStatus::Executing,
            );

        if ($attempts->count() !== 1) {
            throw new RuntimeException(
                __('Er is geen unieke actieve herstelpoging gevonden.')
            );
        }

        $attempt = $attempts->first();

        if ($attempt->started_at === null) {
            throw new RuntimeException(
                __('De startdatum van de herstelpoging ontbreekt.')
            );
        }

        $verifiedCount = $this->verifyRegisteredProposals(
            $context,
            $connectionName,
            $batch,
            true,
        );

        $reversionStart = [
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

        $result = $this->reversionRegistrationService
            ->registerReversionFailure(
                $context,
                $connectionName,
                $batch->uuid,
                $reversionStart,
                $this->buildRecoveryReason(
                    __('Alle gecorrigeerde timestamps zijn geverifieerd.'),
                    $operator,
                    $notes,
                ),
            );

        return [
            ...$result,
            'recovery_action' => 'reversion_failure_registered',
            'verified_timestamp_count' => $verifiedCount,
        ];
    }

    private function requiresDocumentPublication(
        string $directory,
        string $uuid,
    ): bool {
        if (! Str::isUuid($uuid)) {
            throw new RuntimeException(
                __('De documentidentificatie is ongeldig.')
            );
        }

        $finalPath = $this->fileService->getStoragePath()
            .'/'.$directory.'/'.$uuid;

        $temporaryPath = $finalPath.'.partial';

        $this->fileService->ensurePathHasNoSymlinks($finalPath);
        $this->fileService->ensurePathHasNoSymlinks($temporaryPath);

        clearstatcache(true, $finalPath);
        clearstatcache(true, $temporaryPath);

        $finalExists = file_exists($finalPath);
        $temporaryExists = file_exists($temporaryPath);

        if ($finalExists && $temporaryExists) {
            throw new RuntimeException(
                __('Zowel de tijdelijke als de definitieve documentmap bestaat. Handmatige controle is noodzakelijk.')
            );
        }

        if ($finalExists) {
            return false;
        }

        if (! $temporaryExists) {
            throw new RuntimeException(
                __('De tijdelijke en definitieve documenten ontbreken.')
            );
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function recoverApprovalDocuments(
        TimestampCorrectionBatch $batch,
    ): array {
        $logs = $batch->logs()
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $requiresPublication = $this->requiresDocumentPublication(
            'approvals',
            $batch->uuid,
        );

        if ($requiresPublication) {
            $this->approvalDocumentService
                ->validatePartialApprovedBatch($batch, $logs);
        } else {
            $this->approvalDocumentService
                ->validateApprovedBatch($batch, $logs);
        }

        return [
            'batch_uuid' => $batch->uuid,
            'status' => $batch->status->value,
            'recovery_action' => $requiresPublication
                ? 'approval_publication_required'
                : 'approval_documents_already_valid',
            'document_sha256' => $batch->approval_sha256,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function recoverCancellationDocuments(
        TimestampCorrectionBatch $batch,
    ): array {
        $requiresPublication = $this->requiresDocumentPublication(
            'cancellations',
            $batch->uuid,
        );

        $this->cancellationDocumentService->validateCancelledBatch(
            $batch,
            $requiresPublication,
        );

        return [
            'batch_uuid' => $batch->uuid,
            'status' => $batch->status->value,
            'recovery_action' => $requiresPublication
                ? 'cancellation_publication_required'
                : 'cancellation_documents_already_valid',
            'document_sha256' => $batch->cancellation_sha256,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function recoverReversionDocuments(
        TimestampCorrectionBatch $batch,
    ): array {
        $attempts = $batch->reversionAttempts()
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $completedAttempts = $attempts->filter(
            fn ($attempt) => $attempt->status
                === TimestampCorrectionReversionAttemptStatus::Completed,
        );

        if (
            $completedAttempts->count() !== 1
            || $attempts->contains(
                fn ($attempt) => ! in_array(
                    $attempt->status,
                    [
                        TimestampCorrectionReversionAttemptStatus::Completed,
                        TimestampCorrectionReversionAttemptStatus::Failed,
                    ],
                    true,
                ),
            )
        ) {
            throw new RuntimeException(
                __('De voltooide herstelpogingen zijn inconsistent.')
            );
        }

        $attempt = $completedAttempts->first();

        $logs = $batch->logs()
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $requiresPublication = $this->requiresDocumentPublication(
            'reversions',
            $attempt->uuid,
        );

        $this->reversionDocumentService->validateRevertedBatch(
            $batch,
            $attempt,
            $logs,
            $requiresPublication,
        );

        return [
            'batch_uuid' => $batch->uuid,
            'status' => $batch->status->value,
            'attempt_uuid' => $attempt->uuid,
            'recovery_action' => $requiresPublication
                ? 'reversion_publication_required'
                : 'reversion_documents_already_valid',
            'document_sha256' => $attempt->report_sha256,
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function publishRecoveredDocuments(array $result): array
    {
        $path = match ($result['recovery_action']) {
            'approval_publication_required' => $this->approvalDocumentService->publishDocuments(
                $result['batch_uuid'],
                $result['document_sha256'],
            ),
            'cancellation_publication_required' => $this->cancellationDocumentService->publishDocuments(
                $result['batch_uuid'],
                $result['document_sha256'],
            ),
            'reversion_publication_required' => $this->reversionDocumentService->publishDocuments(
                $result['batch_uuid'],
                $result['attempt_uuid'],
                $result['document_sha256'],
            ),
            default => null,
        };

        if ($path === null) {
            return $result;
        }

        $result['recovery_action'] = str_replace(
            '_publication_required',
            '_documents_published',
            $result['recovery_action'],
        );

        $result['document_path'] = $path;

        return $result;
    }

    private function buildRecoveryReason(
        string $finding,
        string $operator,
        string $notes,
    ): string {
        return __(
            'Herstelcontrole: :finding
            Verantwoordelijke: :operator
            Toelichting: :notes',
            [
                'finding' => $finding,
                'operator' => $operator,
                'notes' => $notes,
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function recover(
        string $connectionName,
        string $batchUuid,
        string $operator,
        string $notes,
    ): array {
        $operator = trim($operator);
        $notes = trim($notes);

        if (
            ! Str::isUuid($batchUuid)
            || $operator === ''
            || mb_strlen($operator) > 255
            || $notes === ''
            || mb_strlen($notes) > 9500
        ) {
            throw new RuntimeException(
                __('De gegevens voor de herstelcontrole zijn ongeldig.')
            );
        }

        return $this->transactionService->withExclusiveLock(
            $connectionName,
            function (
                TimestampCorrectionExecutionContext $context,
            ) use (
                $connectionName,
                $batchUuid,
                $operator,
                $notes,
            ): array {
                $result = $this->transactionService->executeTransaction(
                    $context,
                    function () use (
                        $context,
                        $connectionName,
                        $batchUuid,
                        $operator,
                        $notes,
                    ): array {
                        $batch = $this->findBatch(
                            $context,
                            $connectionName,
                            $batchUuid,
                        );

                        return match ($batch->status) {
                            TimestampCorrectionBatchStatus::Executing => $this->recoverExecution(
                                $context,
                                $connectionName,
                                $batch,
                                $operator,
                                $notes,
                            ),
                            TimestampCorrectionBatchStatus::Reverting => $this->recoverReversion(
                                $context,
                                $connectionName,
                                $batch,
                                $operator,
                                $notes,
                            ),
                            TimestampCorrectionBatchStatus::Approved => $this->recoverApprovalDocuments($batch),
                            TimestampCorrectionBatchStatus::Cancelled => $this->recoverCancellationDocuments($batch),
                            TimestampCorrectionBatchStatus::Reverted => $this->recoverReversionDocuments($batch),
                            default => throw new RuntimeException(
                                __('Voor deze batchstatus is geen herstelprocedure beschikbaar.')
                            ),
                        };
                    },
                );

                $result = $this->publishRecoveredDocuments($result);

                return [
                    ...$result,
                    'recovery_operator' => $operator,
                    'recovery_notes' => $notes,
                ];
            },
        );
    }
}
