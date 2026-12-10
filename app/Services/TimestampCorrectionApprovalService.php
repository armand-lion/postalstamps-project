<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampCorrectionProposal;
use App\Enums\TimestampCorrectionBatchStatus;
use App\Enums\TimestampCorrectionStatus;
use App\Models\TimestampCorrectionBatch;
use App\Models\TimestampCorrectionLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;

class TimestampCorrectionApprovalService
{
    public function __construct(
        private readonly TimestampCorrectionReportService $reportService,
        private readonly TimestampCorrectionTransactionService $transactionService,
        private readonly TimestampCorrectionValidationService $validationService,
        private readonly TimestampCorrectionApprovalDocumentService $documentService,
    ) {}

    /**
     * @param  array<array-key, mixed>  $approvedIdentityHashes
     * @return array<string, mixed>
     */
    public function approve(
        string $connectionName,
        string $batchUuid,
        string $operator,
        array $approvedIdentityHashes,
        ?string $notes = null,
    ): array {
        $operator = trim($operator);
        $notes = $notes === null ? null : trim($notes);

        if (! Str::isUuid($batchUuid)) {
            throw new RuntimeException(
                __('De correctiebatch heeft een ongeldige UUID.')
            );
        }

        if ($operator === '' || mb_strlen($operator) > 255) {
            throw new RuntimeException(
                __('Een geldige verantwoordelijke voor de goedkeuring is verplicht.')
            );
        }

        $selection = $this->validateSelection(
            $approvedIdentityHashes,
        );

        $result = $this->transactionService->execute(
            $connectionName,
            function (string $temporaryName, array $schema) use (
                $connectionName,
                $batchUuid,
                $operator,
                $selection,
                $notes,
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

                $summary = $this->reportService->validatePublishedReport(
                    $batch->report_identifier,
                    $batch->report_sha256,
                );

                $this->validationService->validateReportDatabase(
                    $summary,
                    $connectionName,
                    $schema,
                );

                $this->validationService->validateBatchReport($batch, $summary);

                $logs = $batch->logs()
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('identity_hash');

                if ($logs->count() !== $batch->selected_count) {
                    throw new RuntimeException(
                        __('Het aantal correctielogs komt niet overeen met de geregistreerde selectie.')
                    );
                }

                foreach ($selection as $identityHash => $selected) {
                    if (! $logs->has($identityHash)) {
                        throw new RuntimeException(
                            __('De goedkeuringsselectie bevat een onbekend correctielog.')
                        );
                    }
                }

                foreach ($logs as $log) {
                    $this->validatePendingLog($log);
                }

                $verified = [];

                $this->reportService->readPublishedInventory(
                    $batch->report_identifier,
                    $batch->report_sha256,
                    function (
                        array $record,
                        TimestampCorrectionProposal $proposal,
                    ) use (
                        $logs,
                        $selection,
                        $connectionName,
                        $temporaryName,
                        $schema,
                        &$verified,
                    ): void {
                        $identityHash = $record['identity_hash'];

                        if (! $logs->has($identityHash)) {
                            return;
                        }

                        if (isset($verified[$identityHash])) {
                            throw new RuntimeException(
                                __('Het rapport bevat een dubbele geregistreerde identiteit.')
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
                            $schema,
                        );

                        if (isset($selection[$identityHash])) {
                            $this->validationService->verifyHistoricalEvidence(
                                $proposal,
                            );

                            $this->validationService->verifyOriginalValue(
                                $temporaryName,
                                $proposal,
                            );
                        }

                        $verified[$identityHash] = true;
                    },
                );

                if (count($verified) !== $logs->count()) {
                    throw new RuntimeException(
                        __('Niet alle geregistreerde correctielogs zijn teruggevonden in het rapport.')
                    );
                }

                $approvedAt = CarbonImmutable::now('UTC');

                $approvedCount = 0;
                $skippedCount = 0;

                foreach ($logs as $identityHash => $log) {
                    if (isset($selection[$identityHash])) {
                        $this->approveLog(
                            $log,
                            $approvedAt,
                            $notes,
                        );

                        $approvedCount++;
                    } else {
                        $this->skipLog(
                            $log,
                            $approvedAt,
                        );

                        $skippedCount++;
                    }
                }

                $this->approveBatch(
                    $batch,
                    $operator,
                    $approvedAt,
                    $approvedCount,
                    $skippedCount,
                    $notes,
                );

                $batch->refresh();

                $logs = $batch->logs()
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $documents = $this->documentService->prepareDocuments(
                    $batch,
                    $logs,
                );

                $batch->approval_sha256 = $documents['approval_sha256'];

                if (! $batch->save()) {
                    throw new RuntimeException(
                        __('De integriteitshash van de goedkeuring kon niet worden opgeslagen.')
                    );
                }

                return [
                    'batch_id' => $batch->getKey(),
                    'batch_uuid' => $batch->uuid,
                    'approved_count' => $approvedCount,
                    'skipped_count' => $skippedCount,
                    'approval_sha256' => $batch->approval_sha256,
                    'status' => TimestampCorrectionBatchStatus::Approved->value,
                ];
            },
        );

        try {
            $result['approval_path'] = $this->documentService->publishDocuments(
                $result['batch_uuid'],
                $result['approval_sha256'],
            );
        } catch (\Throwable $exception) {
            throw new RuntimeException(
                __('De databasegoedkeuring is opgeslagen, maar de definitieve publicatie van de goedkeuringsdocumenten is mislukt. Herstel is noodzakelijk voor correctiebatch :uuid.', [
                    'uuid' => $result['batch_uuid'],
                ]),
                0,
                $exception,
            );
        }

        return $result;
    }

    /**
     * @param  array<array-key, mixed>  $hashes
     * @return array<array-key, bool>
     */
    private function validateSelection(array $hashes): array
    {
        if ($hashes === []) {
            throw new RuntimeException(
                __('Minimaal één correctievoorstel moet worden goedgekeurd.')
            );
        }

        $selection = [];

        foreach ($hashes as $hash) {
            if (
                ! is_string($hash)
                || preg_match('/\A[a-f0-9]{64}\z/', $hash) !== 1
            ) {
                throw new RuntimeException(
                    __('De goedkeuringsselectie bevat een ongeldige identiteitshash.')
                );
            }

            if (isset($selection[$hash])) {
                throw new RuntimeException(
                    __('De goedkeuringsselectie bevat een dubbele identiteitshash.')
                );
            }

            $selection[$hash] = true;
        }

        return $selection;
    }

    private function findBatch(
        string $temporaryName,
        string $batchUuid,
    ): TimestampCorrectionBatch {
        $batch = (new TimestampCorrectionBatch)
            ->setConnection($temporaryName)
            ->newQuery()
            ->where('uuid', $batchUuid)
            ->lockForUpdate()
            ->first();

        if ($batch === null) {
            throw new RuntimeException(
                __('De opgegeven correctiebatch bestaat niet.')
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
        if (
            $batch->status !== TimestampCorrectionBatchStatus::Pending
            || ! $batch->status->canTransitionTo(
                TimestampCorrectionBatchStatus::Approved,
            )
        ) {
            throw new RuntimeException(
                __('Uitsluitend een wachtende correctiebatch kan worden goedgekeurd')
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
                __('De correctiebatch behoort tot een andere databaseomgeving.')
            );
        }

        if (
            $batch->selected_count < 1
            || $batch->selected_count > $batch->inventory_count
            || $batch->approved_count !== 0
            || $batch->skipped_count !== 0
            || $batch->applied_count !== 0
            || $batch->reverted_count !== 0
            || $batch->approved_at !== null
            || $batch->approved_by !== null
            || $batch->approval_sha256 !== null
            || $batch->execution_started_at !== null
            || $batch->execution_completed_at !== null
            || $batch->failed_at !== null
            || $batch->reverted_at !== null
            || $batch->cancelled_at !== null
        ) {
            throw new RuntimeException(
                __('De correctiebatch bevat inconsistente registratiegegevens.')
            );
        }
    }

    private function validatePendingLog(
        TimestampCorrectionLog $log,
    ): void {
        if (
            $log->status !== TimestampCorrectionStatus::Pending
            || $log->approved_at !== null
            || $log->skipped_at !== null
            || $log->applied_at !== null
            || $log->failed_at !== null
            || $log->reverted_at !== null
            || $log->applied_utc !== null
            || $log->applied_unix_timestamp !== null
            || $log->reverted_utc !== null
            || $log->reverted_unix_timestamp !== null
        ) {
            throw new RuntimeException(
                __('Een correctielog bevat een ongeldige status of uitvoeringsgegevens.')
            );
        }
    }

    private function approveLog(
        TimestampCorrectionLog $log,
        CarbonImmutable $approvedAt,
        ?string $notes,
    ): void {
        $log->fill([
            'status' => TimestampCorrectionStatus::Approved,
            'approved_at' => $approvedAt,
            'approval_notes' => $notes,
        ]);

        if (! $log->save()) {
            throw new RuntimeException(
                __('Het correctielog kon niet worden goedgekeurd.')
            );
        }
    }

    private function skipLog(
        TimestampCorrectionLog $log,
        CarbonImmutable $skippedAt,
    ): void {
        $log->fill([
            'status' => TimestampCorrectionStatus::Skipped,
            'skipped_at' => $skippedAt,
            'skip_reason' => 'Niet geselecteerd voor goedkeuring.',
        ]);

        if (! $log->save()) {
            throw new RuntimeException(
                __('Het overgeslagen correctielog kon niet worden opgeslagen.')
            );
        }
    }

    private function approveBatch(
        TimestampCorrectionBatch $batch,
        string $operator,
        CarbonImmutable $approvedAt,
        int $approvedCount,
        int $skippedCount,
        ?string $notes,
    ): void {
        if (
            $approvedCount < 1
            || $approvedCount + $skippedCount !== $batch->selected_count
        ) {
            throw new RuntimeException(
                __('De goedkeuringsaantallen zijn inconsistent.')
            );
        }

        $batch->fill([
            'status' => TimestampCorrectionBatchStatus::Approved,
            'approved_count' => $approvedCount,
            'skipped_count' => $skippedCount,
            'approved_by' => $operator,
            'approved_at' => $approvedAt,
            'approval_notes' => $notes,
        ]);

        if (! $batch->save()) {
            throw new RuntimeException(
                __('De correctiebatch kon niet worden goedgekeurd.')
            );
        }
    }
}
