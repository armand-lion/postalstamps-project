<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampCorrectionProposal;
use App\Enums\TimestampCorrectionBatchStatus;
use App\Enums\TimestampCorrectionClassification;
use App\Enums\TimestampCorrectionStatus;
use App\Models\TimestampCorrectionBatch;
use Illuminate\Support\Str;
use RuntimeException;

class TimestampCorrectionRegistrationService
{
    public function __construct(
        private readonly TimestampCorrectionReportService $reportService,
        private readonly TimestampCorrectionTransactionService $transactionService,
        private readonly TimestampCorrectionValidationService $validationService,
    ) {}

    /**
     * @param  array<array-key, mixed>  $selectedIdentityHashes
     * @return array<string, mixed>
     */
    public function register(
        string $connectionName,
        string $reportIdentifier,
        string $reportHash,
        string $operator,
        array $selectedIdentityHashes,
    ): array {
        $operator = trim($operator);

        if ($operator === '' || mb_strlen($operator) > 255) {
            throw new RuntimeException(
                __('Er is geen geldige verantwoordelijke opgegeven.')
            );
        }

        $selection = $this->validateSelection(
            $selectedIdentityHashes,
        );

        $summary = $this->reportService->validatePublishedReport(
            $reportIdentifier,
            $reportHash,
        );

        return $this->transactionService->execute(
            $connectionName,
            function (string $temporaryName, array $schema) use (
                $connectionName,
                $reportIdentifier,
                $reportHash,
                $operator,
                $selection,
                $summary,
            ): array {
                $this->validationService->validateReportDatabase(
                    $summary,
                    $connectionName,
                    $schema,
                );

                $this->validationService->validateRegistrationTables($temporaryName);

                $batch = $this->createBatch(
                    $temporaryName,
                    $summary,
                    $reportIdentifier,
                    $reportHash,
                    $operator,
                    count($selection),
                );

                $registered = [];

                $this->reportService->readPublishedInventory(
                    $reportIdentifier,
                    $reportHash,
                    function (
                        array $record,
                        TimestampCorrectionProposal $proposal,
                    ) use (
                        $temporaryName,
                        $connectionName,
                        $schema,
                        $selection,
                        $batch,
                        &$registered,
                    ): void {
                        $identityHash = $record['identity_hash'];

                        if (! isset($selection[$identityHash])) {
                            return;
                        }

                        if (isset($registered[$identityHash])) {
                            throw new RuntimeException(
                                __('Het rapport bevat een dubbele geselecteerde identiteit.')
                            );
                        }

                        $this->validationService->validateProposal(
                            $proposal,
                            $connectionName,
                            $schema,
                        );

                        $this->validationService->verifyHistoricalEvidence($proposal);

                        $this->validationService->ensureNoConflictingRegistration(
                            $temporaryName,
                            $proposal,
                        );

                        $this->validationService->verifyOriginalValue(
                            $temporaryName,
                            $proposal,
                        );

                        $this->createLog(
                            $batch,
                            $record,
                        );

                        $registered[$identityHash] = true;
                    },
                );

                if (count($registered) !== count($selection)) {
                    throw new RuntimeException(
                        __('Niet alle geselecteerde correctievoorstellen zijn gevonden.')
                    );
                }

                return [
                    'batch_id' => $batch->getKey(),
                    'batch_uuid' => $batch->uuid,
                    'registered_count' => count($registered),
                    'status' => TimestampCorrectionBatchStatus::Pending->value,
                ];
            },
        );
    }

    /**
     * @param  array<array-key, mixed>  $hashes
     * @return array<array-key, bool>
     */
    private function validateSelection(array $hashes): array
    {
        if ($hashes === []) {
            throw new RuntimeException(
                __('Er zijn geen correctievoorstellen geselecteerd.')
            );
        }

        $selection = [];

        foreach ($hashes as $hash) {
            if (
                ! is_string($hash)
                || preg_match('/\A[a-f0-9]{64}\z/', $hash) !== 1
            ) {
                throw new RuntimeException(
                    __('De selectie bevat een ongeldige identiteitshash.')
                );
            }

            if (isset($selection[$hash])) {
                throw new RuntimeException(
                    __('De selectie bevat een dubbele identiteitshash.')
                );
            }

            $selection[$hash] = true;
        }

        return $selection;
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function createBatch(
        string $temporaryName,
        array $summary,
        string $reportIdentifier,
        string $reportHash,
        string $operator,
        int $selectedCount,
    ): TimestampCorrectionBatch {
        $database = $summary['database'];

        $batch = new TimestampCorrectionBatch;

        $batch->setConnection($temporaryName);

        $batch->fill([
            'uuid' => (string) Str::uuid(),
            'connection_name' => $database['connection_name'],
            'database_name' => $database['database_name'],
            'database_version' => $database['database_version'],
            'application_timezone' => $summary['application']['application_timezone'],
            'source_timezone' => $summary['source_timezone'],
            'database_session_timezone' => $database['database_session_timezone'],
            'git_commit' => $summary['git_commit'],
            'report_identifier' => $reportIdentifier,
            'report_sha256' => $reportHash,
            'schema_version' => $summary['schema_version'],
            'status' => TimestampCorrectionBatchStatus::Pending,
            'inventory_count' => $summary['inventory_count'],
            'selected_count' => $selectedCount,
            'created_by' => $operator,
            'inventory_at' => $summary['timing']['completed_at'],
        ]);

        if (! $batch->save()) {
            throw new RuntimeException(
                __('De correctiebatch kon niet worden opgeslagen.')
            );
        }

        return $batch;
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function createLog(
        TimestampCorrectionBatch $batch,
        array $record,
    ): void {
        $log = $batch->logs()->make([
            'table_name' => $record['table_name'],
            'record_key' => $record['record_key'],
            'column_name' => $record['column_name'],
            'identity_hash' => $record['identity_hash'],
            'original_utc' => $record['original_utc'],
            'original_unix_timestamp' => $record['original_unix_timestamp'],
            'proposed_utc' => $record['proposed_utc'],
            'proposed_unix_timestamp' => $record['proposed_unix_timestamp'],
            'difference_seconds' => $record['difference_seconds'],
            'source_timezone' => $record['source_timezone'],
            'historical_local_time' => $record['historical_local_time'],
            'historical_offset_seconds' => $record['historical_offset_seconds'],
            'classification' => TimestampCorrectionClassification::CorrectionRequired,
            'reason' => $record['reason'],
            'evidence' => $record['evidence'],
            'proposal_sha256' => $record['proposal_sha256'],
            'status' => TimestampCorrectionStatus::Pending,
        ]);

        if (! $log->save()) {
            throw new RuntimeException(
                __('Het correctielog kon niet worden opgeslagen.')
            );
        }
    }
}
