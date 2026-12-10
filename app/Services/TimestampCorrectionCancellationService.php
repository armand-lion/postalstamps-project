<?php

namespace App\Services;

use App\Enums\TimestampCorrectionBatchStatus;
use App\Enums\TimestampCorrectionStatus;
use App\Models\TimestampCorrectionBatch;
use App\Models\TimestampCorrectionLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class TimestampCorrectionCancellationService
{
    public function __construct(
        private readonly TimestampCorrectionTransactionService $transactionService,
        private readonly TimestampCorrectionValidationService $validationService,
        private readonly TimestampCorrectionCancellationDocumentService $documentService,
    ) {}

    private function validateInput(
        string $batchUuid,
        string $operator,
        string $reason,
    ): void {
        if (! Str::isUuid($batchUuid)) {
            throw new RuntimeException(
                __('Ongeldige UUID voor de correctiebatch.')
            );
        }

        if ($operator === '' || mb_strlen($operator) > 255) {
            throw new RuntimeException(
                __('Een geldige verantwoordelijke voor de annulering is verplicht.')
            );
        }

        if ($reason === '' || mb_strlen($reason) > 10000) {
            throw new RuntimeException(
                __('Een geldige annuleringsreden is verplicht.')
            );
        }
    }

    private function findBatch(
        string $temporaryName,
        string $batchUuid,
    ): TimestampCorrectionBatch {
        $batch = TimestampCorrectionBatch::on($temporaryName)
            ->where('uuid', $batchUuid)
            ->lockForUpdate()
            ->first();

        if ($batch === null) {
            throw new RuntimeException(
                __('De te annuleren correctiebatch bestaat niet.')
            );
        }

        return $batch;
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function validateBatch(
        TimestampCorrectionBatch $batch,
        string $connectionName,
        array $schema,
    ): void {
        if (! $batch->status->canTransitionTo(
            TimestampCorrectionBatchStatus::Cancelled
        )) {
            throw new RuntimeException(
                __('De huidige batchstatus staat annulering niet toe.')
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
            $batch->selected_count < 1
            || $batch->selected_count > $batch->inventory_count
            || $batch->applied_count !== 0
            || $batch->reverted_count !== 0
            || $batch->execution_started_at !== null
            || $batch->execution_completed_at !== null
            || $batch->failed_at !== null
            || $batch->reverted_at !== null
            || $batch->executed_by !== null
            || $batch->reverted_by !== null
            || $batch->cancelled_at !== null
            || $batch->cancelled_by !== null
            || $batch->cancellation_reason !== null
            || $batch->cancellation_sha256 !== null
        ) {
            throw new RuntimeException(
                __('De correctiebatch bevat inconsistente registratiegegevens.')
            );
        }

        if ($batch->reversionAttempts()->exists()) {
            throw new RuntimeException(
                __('Een batch met herstelpogingen kan niet worden geannuleerd.')
            );
        }
    }

    /**
     * @param  iterable<array-key, TimestampCorrectionLog>  $logs
     */
    private function validateLogs(
        TimestampCorrectionBatch $batch,
        iterable $logs,
    ): void {
        $pendingCount = 0;
        $approvedCount = 0;
        $skippedCount = 0;

        foreach ($logs as $log) {
            if (
                $log->applied_at !== null
                || $log->reverted_at !== null
                || $log->failed_at !== null
                || $log->applied_utc !== null
                || $log->applied_unix_timestamp !== null
                || $log->reverted_utc !== null
                || $log->reverted_unix_timestamp !== null
            ) {
                throw new RuntimeException(
                    __('Een correctielog bevat onverwachte uitvoeringsgegevens.')
                );
            }

            switch ($log->status) {
                case TimestampCorrectionStatus::Pending:
                    if (
                        $log->approved_at !== null
                        || $log->skipped_at !== null
                    ) {
                        throw new RuntimeException(
                            __('Een geregistreerd correctielog bevat onverwachte goedkeuringsgegevens.')
                        );
                    }

                    $pendingCount++;

                    break;

                case TimestampCorrectionStatus::Approved:
                    if (
                        $log->approved_at === null
                        || $log->skipped_at !== null
                    ) {
                        throw new RuntimeException(
                            __('Een goedgekeurd correctielog bevat inconsistente gegevens.')
                        );
                    }

                    $approvedCount++;

                    break;

                case TimestampCorrectionStatus::Skipped:
                    if (
                        $log->skipped_at === null
                        || $log->approved_at !== null
                    ) {
                        throw new RuntimeException(
                            __('Een overgeslagen correctielog bevat inconsistente gegevens.')
                        );
                    }

                    $skippedCount++;

                    break;

                default:
                    throw new RuntimeException(
                        __('Een correctielog heeft een status die annulering verhindert.')
                    );
            }
        }

        if (
            $pendingCount + $approvedCount + $skippedCount
            !== $batch->selected_count
        ) {
            throw new RuntimeException(
                __('Het aantal correctielogs komt niet overeen met de batchregistratie.')
            );
        }

        if (
            $batch->status === TimestampCorrectionBatchStatus::Pending
            && (
                $pendingCount !== $batch->selected_count
                || $batch->approved_count !== 0
                || $batch->skipped_count !== 0
            )
        ) {
            throw new RuntimeException(
                __('De geregistreerde correctiebatch bevat inconsistente logstatussen.')
            );
        }

        if (
            $batch->status === TimestampCorrectionBatchStatus::Approved
            && (
                $pendingCount !== 0
                || $approvedCount < 1
                || $approvedCount !== $batch->approved_count
                || $skippedCount !== $batch->skipped_count
            )
        ) {
            throw new RuntimeException(
                __('De goedgekeurde correctiebatch bevat inconsistente logstatussen.')
            );
        }
    }

    private function cancelBatch(
        TimestampCorrectionBatch $batch,
        string $operator,
        string $reason,
    ): void {
        $batch->fill([
            'status' => TimestampCorrectionBatchStatus::Cancelled,
            'cancelled_by' => $operator,
            'cancelled_at' => CarbonImmutable::now('UTC'),
            'cancellation_reason' => $reason,
        ]);

        if (! $batch->save()) {
            throw new RuntimeException(
                __('De annulering van de correctiebatch kon niet worden opgeslagen.')
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function cancel(
        string $connectionName,
        string $batchUuid,
        string $operator,
        string $reason,
    ): array {
        $operator = trim($operator);
        $reason = trim($reason);

        $this->validateInput(
            $batchUuid,
            $operator,
            $reason,
        );

        $result = $this->transactionService->execute(
            $connectionName,
            function (
                string $temporaryName,
                array $schema,
            ) use (
                $connectionName,
                $batchUuid,
                $operator,
                $reason,
            ): array {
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
                );

                $logs = $batch->logs()
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $this->validateLogs(
                    $batch,
                    $logs,
                );

                $previousStatus = $batch->status;

                $this->cancelBatch(
                    $batch,
                    $operator,
                    $reason,
                );

                $batch->refresh();

                $documents = $this->documentService->prepareDocuments(
                    $batch,
                    $previousStatus,
                );

                $batch->cancellation_sha256 =
                    $documents['cancellation_sha256'];

                if (! $batch->save()) {
                    throw new RuntimeException(
                        __('De integriteitshash van de annulering kon niet worden opgeslagen.')
                    );
                }

                return [
                    'batch_id' => $batch->getKey(),
                    'batch_uuid' => $batch->uuid,
                    'previous_status' => $previousStatus->value,
                    'status' => TimestampCorrectionBatchStatus::Cancelled->value,
                    'cancelled_by' => $batch->cancelled_by,
                    'cancelled_at' => $batch->cancelled_at->format('Y-m-d H:i:s'),
                    'cancellation_sha256' => $batch->cancellation_sha256,
                ];
            },
        );

        try {
            $result['cancellation_path'] =
                $this->documentService->publishDocuments(
                    $result['batch_uuid'],
                    $result['cancellation_sha256'],
                );
        } catch (Throwable $exception) {
            throw new RuntimeException(
                __('De databaseannulering is opgeslagen, maar de definitieve publicatie van de annuleringsdocumenten is mislukt. Herstel is noodzakelijk voor correctiebatch :uuid.', [
                    'uuid' => $result['batch_uuid'],
                ]),
                0,
                $exception,
            );
        }

        return $result;
    }
}
