<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampCorrectionExecutionContext;
use App\Data\TimestampCorrection\TimestampCorrectionProposal;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class TimestampCorrectionExecutionService
{
    public function __construct(
        private readonly TimestampCorrectionValidationService $validationService,
        private readonly TimestampInventoryService $inventoryService,
        private readonly TimestampCorrectionTransactionService $transactionService,
        private readonly TimestampCorrectionExecutionValidationService $executionValidationService,
        private readonly TimestampCorrectionExecutionRegistrationService $registrationService,
        private readonly TimestampCorrectionChronologyService $chronologyService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(
        string $connectionName,
        string $batchUuid,
        string $operator,
        string $backupUuid,
        string $backupHash,
        ?string $notes = null,
    ): array {
        return $this->transactionService->withExclusiveLock(
            $connectionName,
            function (
                TimestampCorrectionExecutionContext $context,
            ) use (
                $connectionName,
                $batchUuid,
                $operator,
                $backupUuid,
                $backupHash,
                $notes,
            ): array {
                // Transactie 1: validatie en duurzame startregistratie.
                $executionStart = $this->transactionService
                    ->executeTransaction(
                        $context,
                        function (
                            string $temporaryName,
                            array $schema,
                        ) use (
                            $context,
                            $connectionName,
                            $batchUuid,
                            $operator,
                            $backupUuid,
                            $backupHash,
                            $notes,
                        ): array {
                            $this->validateExecutionContext($context);

                            $this->executionValidationService
                                ->validateExecution(
                                    $connectionName,
                                    $temporaryName,
                                    $schema,
                                    $batchUuid,
                                    $backupUuid,
                                    $backupHash,
                                );

                            return $this->registrationService
                                ->registerExecutionStart(
                                    $context,
                                    $connectionName,
                                    $batchUuid,
                                    $operator,
                                    $backupUuid,
                                    $backupHash,
                                    $notes,
                                );
                        },
                    );

                // Transactie 2: hervalidatie, correcties en registratie.
                try {
                    return $this->transactionService
                        ->executeTransaction(
                            $context,
                            function (
                                string $temporaryName,
                                array $schema,
                            ) use (
                                $context,
                                $connectionName,
                                $batchUuid,
                                $backupUuid,
                                $backupHash,
                                $executionStart,
                            ): array {
                                $this->validateExecutionContext($context);

                                $validated = $this->executionValidationService
                                    ->validateExecution(
                                        $connectionName,
                                        $temporaryName,
                                        $schema,
                                        $batchUuid,
                                        $backupUuid,
                                        $backupHash,
                                        $executionStart,
                                    );

                                $beforeCorrection = $this->chronologyService
                                    ->validateBeforeCorrection(
                                        $context,
                                        $validated['approved_proposals'],
                                    );

                                $corrections = $this->applyCorrections(
                                    $context,
                                    $connectionName,
                                    $validated['approved_proposals'],
                                );

                                $chronology = $this->chronologyService
                                    ->validateAfterCorrection(
                                        $context,
                                        $validated['approved_proposals'],
                                        $beforeCorrection,
                                    );

                                $registration = $this->registrationService
                                    ->registerExecutionSuccess(
                                        $context,
                                        $connectionName,
                                        $batchUuid,
                                        $corrections['verified_timestamps'],
                                    );

                                $this->validateExecutionContext($context);

                                return [
                                    ...$registration,
                                    ...$corrections,
                                    'chronology' => $chronology,
                                ];
                            },
                        );
                } catch (Throwable $exception) {
                    if (! $context->isUsable()) {
                        throw $exception;
                    }

                    try {
                        $this->transactionService
                            ->executeTransaction(
                                $context,
                                function () use (
                                    $context,
                                    $connectionName,
                                    $batchUuid,
                                    $executionStart,
                                ): array {
                                    return $this->registrationService
                                        ->registerExecutionFailure(
                                            $context,
                                            $connectionName,
                                            $batchUuid,
                                            $executionStart,
                                            __('De uitvoering is mislukt en de correctietransactie is volledig teruggedraaid.'),
                                        );
                                },
                            );
                    } catch (Throwable $registrationException) {
                        report($registrationException);

                        throw new RuntimeException(
                            __('De correctie is teruggedraaid, maar de foutregistratie kon niet worden bevestigd. Herstelcontrole is noodzakelijk.'),
                            0,
                            $exception,
                        );
                    }

                    throw $exception;
                }
            },
        );
    }

    private function validateExecutionContext(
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
            || $this->inventoryService->getSessionTimezone(
                $context->connectionName,
            ) !== '+00:00'
        ) {
            throw new RuntimeException(
                __('Timestampcorrecties vereisen een actieve vergrendelde UTC-transactie.')
            );
        }

        $lock = $connection->selectOne(
            'SELECT IS_USED_LOCK(?) = CONNECTION_ID() AS owned',
            [$context->lockName],
            false,
        );

        if (
            $lock === null
            || ! in_array($lock->owned, [1, '1'], true)
        ) {
            throw new RuntimeException(
                __('De exclusieve databasevergrendeling ontbreekt.')
            );
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<array-key, mixed>  $proposals
     * @return array<string, array<string, non-empty-array<string, TimestampCorrectionProposal>>>
     */
    private function groupProposals(
        string $connectionName,
        array $schema,
        array $proposals,
    ): array {
        if ($proposals === []) {
            throw new RuntimeException(
                __('Er zijn geen correctievoorstellen beschikbaar.')
            );
        }

        $groups = [];

        foreach ($proposals as $proposal) {
            if (! $proposal instanceof TimestampCorrectionProposal) {
                throw new RuntimeException(
                    __('De correctieselectie bevat een ongeldig voorstel.')
                );
            }

            $this->validationService->validateProposal(
                $proposal,
                $connectionName,
                $schema,
            );

            $this->validationService->verifyHistoricalEvidence(
                $proposal,
            );

            $item = $proposal->inventoryItem;

            $table = $item->tableName;
            $recordId = 'id:'.$item->recordKey['id'];
            $column = $item->columnName;

            if (isset($groups[$table][$recordId][$column])) {
                throw new RuntimeException(
                    __('De correctieselectie bevat een dubbele timestamp.')
                );
            }

            $groups[$table][$recordId][$column] = $proposal;
        }

        ksort($groups, SORT_STRING);

        foreach ($groups as &$records) {
            ksort($records, SORT_STRING);

            foreach ($records as &$columns) {
                ksort($columns, SORT_STRING);
            }

            unset($columns);
        }

        unset($records);

        return $groups;
    }

    /**
     * @param  array<string, array<string, non-empty-array<string, TimestampCorrectionProposal>>>  $groups
     */
    private function verifyOriginalValues(
        TimestampCorrectionExecutionContext $context,
        array $groups,
    ): void {
        foreach ($groups as $records) {
            foreach ($records as $proposals) {
                foreach ($proposals as $proposal) {
                    $this->validationService->verifyOriginalValue(
                        $context->connectionName,
                        $proposal,
                    );
                }
            }
        }
    }

    /**
     * @param  non-empty-array<string, TimestampCorrectionProposal>  $proposals
     */
    private function updateRecord(
        TimestampCorrectionExecutionContext $context,
        string $table,
        array $proposals,
    ): int {
        $connection = DB::connection(
            $context->connectionName,
        );

        $firstProposal = reset($proposals);

        $recordId = $firstProposal->inventoryItem
            ->recordKey['id'];

        $query = $connection
            ->table($table)
            ->where('id', $recordId);

        $updates = [];

        foreach ($proposals as $column => $proposal) {
            $query->where(
                $column,
                $proposal->inventoryItem->originalUtc,
            );

            $updates[$column] = $proposal->proposedUtc;
        }

        $affectedRows = $query->update($updates);

        if ($affectedRows !== 1) {
            throw new RuntimeException(
                __('De timestampcorrectie voor :table, record :record, heeft niet exact één record gewijzigd.', [
                    'table' => $table,
                    'record' => $recordId,
                ])
            );
        }

        return count($updates);
    }

    /**
     * @param  array<string, array<string, non-empty-array<string, TimestampCorrectionProposal>>>  $groups
     * @return list<array<string, mixed>>
     */
    private function verifyCorrectedValues(
        TimestampCorrectionExecutionContext $context,
        array $groups,
    ): array {
        $this->validateExecutionContext($context);

        $connection = DB::connection(
            $context->connectionName,
        );

        $verifiedTimestamps = [];

        foreach ($groups as $table => $records) {
            foreach ($records as $proposals) {
                $firstProposal = reset($proposals);

                $recordId = $firstProposal->inventoryItem
                    ->recordKey['id'];

                $query = $connection
                    ->table($table)
                    ->where('id', $recordId)
                    ->select(array_keys($proposals));

                foreach (array_keys($proposals) as $column) {
                    $query->selectRaw(match ($column) {
                        'created_at' => 'UNIX_TIMESTAMP(`created_at`) AS `created_at_unix`',
                        'updated_at' => 'UNIX_TIMESTAMP(`updated_at`) AS `updated_at_unix`',
                        default => throw new RuntimeException(
                            __('Ongeldige timestampkolom voor uitvoeringsverificatie.')
                        ),
                    });
                }

                $record = $query->lockForUpdate()->first();

                if ($record === null) {
                    throw new RuntimeException(
                        __('Het gecorrigeerde record :table, record :record, bestaat niet meer.', [
                            'table' => $table,
                            'record' => $recordId,
                        ])
                    );
                }

                foreach ($proposals as $column => $proposal) {
                    $storedUtc = $record->{$column};
                    $storedUnix = $record->{$column.'_unix'};

                    if (
                        $storedUtc !== $proposal->proposedUtc
                        || $storedUnix === null
                        || (string) $storedUnix
                            !== (string) $proposal->proposedUnixTimestamp
                    ) {
                        throw new RuntimeException(
                            __('De gecorrigeerde timestamp voor :table, record :record, kolom :column, wijkt af van het correctievoorstel.', [
                                'table' => $table,
                                'record' => $recordId,
                                'column' => $column,
                            ])
                        );
                    }

                    $verifiedTimestamps[] = [
                        'table_name' => $table,
                        'record_key' => ['id' => $recordId],
                        'column_name' => $column,
                        'applied_utc' => $storedUtc,
                        'applied_unix_timestamp' => (int) $storedUnix,
                    ];
                }
            }
        }

        $this->validateExecutionContext($context);

        return $verifiedTimestamps;
    }

    /**
     * @param  array<array-key, mixed>  $approvedProposals
     * @return array<string, mixed>
     */
    private function applyCorrections(
        TimestampCorrectionExecutionContext $context,
        string $connectionName,
        array $approvedProposals,
    ): array {
        $this->validateExecutionContext($context);

        $groups = $this->groupProposals(
            $connectionName,
            $context->schema,
            $approvedProposals,
        );

        $this->verifyOriginalValues(
            $context,
            $groups,
        );

        $correctedRecordCount = 0;
        $correctedTimestampCount = 0;

        foreach ($groups as $table => $records) {
            foreach ($records as $proposals) {
                $this->validateExecutionContext($context);

                $correctedTimestampCount += $this->updateRecord(
                    $context,
                    $table,
                    $proposals,
                );

                $correctedRecordCount++;
            }
        }

        if ($correctedTimestampCount !== count($approvedProposals)) {
            throw new RuntimeException(
                __('Het aantal gecorrigeerde timestamps komt niet overeen met de correctieselectie.')
            );
        }

        $verifiedTimestamps = $this->verifyCorrectedValues(
            $context,
            $groups,
        );

        if (count($verifiedTimestamps) !== $correctedTimestampCount) {
            throw new RuntimeException(
                __('Het aantal geverifieerde timestamps komt niet overeen met het aantal uitgevoerde correcties.')
            );
        }

        $this->validateExecutionContext($context);

        return [
            'corrected_table_count' => count($groups),
            'corrected_record_count' => $correctedRecordCount,
            'corrected_timestamp_count' => $correctedTimestampCount,
            'verified_timestamp_count' => count($verifiedTimestamps),
            'verified_timestamps' => $verifiedTimestamps,
        ];
    }
}
