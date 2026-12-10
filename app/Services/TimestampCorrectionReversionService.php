<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampCorrectionExecutionContext;
use App\Data\TimestampCorrection\TimestampCorrectionProposal;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TimestampCorrectionReversionService
{
    public function __construct(
        private readonly TimestampCorrectionValidationService $validationService,
        private readonly TimestampInventoryService $inventoryService,
        private readonly TimestampCorrectionTransactionService $transactionService,
        private readonly TimestampCorrectionReversionValidationService $reversionValidationService,
        private readonly TimestampCorrectionReversionRegistrationService $registrationService,
        private readonly TimestampCorrectionChronologyService $chronologyService,
        private readonly TimestampCorrectionReversionDocumentService $documentService,
    ) {}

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
                __('Timestampherstel vereist een actieve vergrendelde UTC-transactie.')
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
                __('Er zijn geen herstelvoorstellen beschikbaar.')
            );
        }

        $groups = [];

        foreach ($proposals as $proposal) {
            if (! $proposal instanceof TimestampCorrectionProposal) {
                throw new RuntimeException(
                    __('De herstelselectie bevat een ongeldig voorstel.')
                );
            }

            $this->validationService->validateProposal(
                $proposal,
                $connectionName,
                $schema,
            );

            $item = $proposal->inventoryItem;

            $table = $item->tableName;
            $recordId = 'id:'.$item->recordKey['id'];
            $column = $item->columnName;

            if (isset($groups[$table][$recordId][$column])) {
                throw new RuntimeException(
                    __('De herstelselectie bevat een dubbele timestamp.')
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
    private function verifyAppliedValues(
        TimestampCorrectionExecutionContext $context,
        array $groups,
    ): void {
        foreach ($groups as $records) {
            foreach ($records as $proposals) {
                foreach ($proposals as $proposal) {
                    $this->validationService->verifyAppliedValue(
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
                $proposal->proposedUtc,
            );

            $updates[$column] = $proposal->inventoryItem->originalUtc;
        }

        $affectedRows = $query->update($updates);

        if ($affectedRows !== 1) {
            throw new RuntimeException(
                __('Het timestampherstel voor :table, record :record, heeft niet exact één record gewijzigd.', [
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
    private function verifyRevertedValues(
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
                            __('Ongeldige timestampkolom voor herstelverificatie.')
                        ),
                    });
                }

                $record = $query->lockForUpdate()->first();

                if ($record === null) {
                    throw new RuntimeException(
                        __('Het herstelde record :table, record :record, bestaat niet meer.', [
                            'table' => $table,
                            'record' => $recordId,
                        ])
                    );
                }

                foreach ($proposals as $column => $proposal) {
                    $storedUtc = $record->{$column};
                    $storedUnix = $record->{$column.'_unix'};

                    if (
                        $storedUtc !== $proposal->inventoryItem->originalUtc
                        || $storedUnix === null
                        || (string) $storedUnix
                            !== (string) $proposal->inventoryItem->originalUnixTimestamp
                    ) {
                        throw new RuntimeException(
                            __('De herstelde timestamp voor :table, record :record, kolom :column, wijkt af van de oorspronkelijke waarde.', [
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
                        'reverted_utc' => $storedUtc,
                        'reverted_unix_timestamp' => (int) $storedUnix,
                    ];
                }
            }
        }

        $this->validateExecutionContext($context);

        return $verifiedTimestamps;
    }

    /**
     * @param  array<array-key, mixed>  $appliedProposals
     * @return array<string, mixed>
     */
    private function applyReversions(
        TimestampCorrectionExecutionContext $context,
        string $connectionName,
        array $appliedProposals,
    ): array {
        $this->validateExecutionContext($context);

        $groups = $this->groupProposals(
            $connectionName,
            $context->schema,
            $appliedProposals,
        );

        $this->verifyAppliedValues(
            $context,
            $groups,
        );

        $revertedRecordCount = 0;
        $revertedTimestampCount = 0;

        foreach ($groups as $table => $records) {
            foreach ($records as $proposals) {
                $this->validateExecutionContext($context);

                $revertedTimestampCount += $this->updateRecord(
                    $context,
                    $table,
                    $proposals,
                );

                $revertedRecordCount++;
            }
        }

        if ($revertedTimestampCount !== count($appliedProposals)) {
            throw new RuntimeException(
                __('Het aantal herstelde timestamps komt niet overeen met de herstelselectie.')
            );
        }

        $verifiedTimestamps = $this->verifyRevertedValues(
            $context,
            $groups,
        );

        if (count($verifiedTimestamps) !== $revertedTimestampCount) {
            throw new RuntimeException(
                __('Het aantal geverifieerde timestamps komt niet overeen met het aantal teruggezette timestamps.')
            );
        }

        $this->validateExecutionContext($context);

        return [
            'reverted_table_count' => count($groups),
            'reverted_record_count' => $revertedRecordCount,
            'reverted_timestamp_count' => $revertedTimestampCount,
            'verified_timestamp_count' => count($verifiedTimestamps),
            'verified_timestamps' => $verifiedTimestamps,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function revert(
        string $connectionName,
        string $batchUuid,
        string $operator,
        string $backupUuid,
        string $backupHash,
        ?string $notes = null,
    ): array {
        $operator = trim($operator);
        $notes = $notes === null ? null : trim($notes);

        if ($operator === '' || mb_strlen($operator) > 255) {
            throw new RuntimeException(
                __('De uitvoerder van de herstelprocedure is ongeldig.')
            );
        }

        if ($notes !== null && mb_strlen($notes) > 10000) {
            throw new RuntimeException(
                __('De herstelopmerkingen zijn te lang.')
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
                $backupUuid,
                $backupHash,
                $notes,
            ): array {
                $reversionStart = $this->transactionService
                    ->executeTransaction(
                        $context,
                        function () use (
                            $context,
                            $connectionName,
                            $batchUuid,
                            $operator,
                            $backupUuid,
                            $backupHash,
                        ): array {
                            $this->validateExecutionContext($context);

                            return $this->registrationService
                                ->registerReversionStart(
                                    $context,
                                    $connectionName,
                                    $batchUuid,
                                    $operator,
                                    $backupUuid,
                                    $backupHash,
                                );
                        },
                    );

                try {
                    $result = $this->transactionService
                        ->executeTransaction(
                            $context,
                            function () use (
                                $context,
                                $connectionName,
                                $batchUuid,
                                $backupUuid,
                                $backupHash,
                                $reversionStart,
                                $notes,
                            ): array {
                                $this->validateExecutionContext($context);

                                $validation = $this->reversionValidationService
                                    ->validateReversion(
                                        $connectionName,
                                        $context->connectionName,
                                        $context->schema,
                                        $batchUuid,
                                        $backupUuid,
                                        $backupHash,
                                        $reversionStart,
                                    );

                                $appliedProposals =
                                    $validation['applied_proposals'];

                                $beforeReversion = $this->chronologyService
                                    ->validateBeforeReversion(
                                        $context,
                                        $appliedProposals,
                                    );

                                $reversions = $this->applyReversions(
                                    $context,
                                    $connectionName,
                                    $appliedProposals,
                                );

                                $chronology = $this->chronologyService
                                    ->validateAfterReversion(
                                        $context,
                                        $appliedProposals,
                                        $beforeReversion,
                                    );

                                $documents = $this->documentService
                                    ->prepareDocuments(
                                        $validation['batch'],
                                        $reversionStart,
                                        $reversions,
                                        $chronology,
                                        $notes,
                                    );

                                $registration = $this->registrationService
                                    ->registerReversionSuccess(
                                        $context,
                                        $connectionName,
                                        $batchUuid,
                                        $reversionStart,
                                        $reversions['verified_timestamps'],
                                        $documents['report_sha256'],
                                        $notes,
                                    );

                                $this->validateExecutionContext($context);

                                return [
                                    ...$registration,
                                    ...$reversions,
                                    'chronology' => $chronology,
                                ];
                            },
                        );
                } catch (\Throwable $exception) {
                    if (! $context->isUsable()) {
                        throw $exception;
                    }

                    try {
                        $this->transactionService->executeTransaction(
                            $context,
                            function () use (
                                $context,
                                $connectionName,
                                $batchUuid,
                                $reversionStart,
                            ): array {
                                return $this->registrationService
                                    ->registerReversionFailure(
                                        $context,
                                        $connectionName,
                                        $batchUuid,
                                        $reversionStart,
                                        __('Het herstel is mislukt en de hersteltransactie is volledig teruggedraaid.'),
                                    );
                            },
                        );
                    } catch (\Throwable $registrationException) {
                        report($registrationException);

                        throw new RuntimeException(
                            __('Het herstel is teruggedraaid, maar de foutregistratie kon niet worden bevestigd. Herstelcontrole is noodzakelijk.'),
                            0,
                            $exception,
                        );
                    }

                    throw $exception;
                }

                try {
                    $reportPath = $this->documentService
                        ->publishDocuments(
                            $batchUuid,
                            $result['attempt_uuid'],
                            $result['report_sha256'],
                        );
                } catch (\Throwable $exception) {
                    throw new RuntimeException(
                        __('Het timestampherstel is succesvol opgeslagen, maar de rapportpublicatie kon niet worden bevestigd. Voer het herstel niet opnieuw uit. Herstelcontrole is noodzakelijk.'),
                        0,
                        $exception,
                    );
                }

                return [
                    ...$result,
                    'report_path' => $reportPath,
                ];
            },
        );
    }
}
