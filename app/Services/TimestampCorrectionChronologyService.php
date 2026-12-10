<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampCorrectionExecutionContext;
use App\Data\TimestampCorrection\TimestampCorrectionProposal;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TimestampCorrectionChronologyService
{
    private const HISTORY_RELATIONS = [
        'catalog_change_logs' => [
            'batch_table' => 'catalog_change_batches',
            'foreign_key' => 'catalog_change_batch_id',
        ],
        'stamp_change_logs' => [
            'batch_table' => 'stamp_change_batches',
            'foreign_key' => 'stamp_change_batch_id',
        ],
        'personal_collection_change_logs' => [
            'batch_table' => 'personal_collection_change_batches',
            'foreign_key' => 'personal_collection_change_batch_id',
        ],
    ];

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
                __('Chronologiecontrole vereist een actieve UTC-transactie.')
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

    private function validateTable(
        TimestampCorrectionExecutionContext $context,
        string $table,
    ): void {
        $definition = $context->schema['tables'][$table] ?? null;

        if (
            ! is_array($definition)
            || ! in_array(
                'created_at',
                $definition['timestamp_columns'] ?? [],
                true,
            )
            || ! in_array(
                'updated_at',
                $definition['timestamp_columns'] ?? [],
                true,
            )
        ) {
            throw new RuntimeException(
                __('De tabel :table is niet geschikt voor chronologiecontrole.', [
                    'table' => $table,
                ])
            );
        }
    }

    private function recordKey(
        string $table,
        string $id,
    ): string {
        return $table.':'.$id;
    }

    /**
     * @return array<string, mixed>
     */
    private function readRecord(
        TimestampCorrectionExecutionContext $context,
        string $table,
        string $id,
    ): array {
        $this->validateTable($context, $table);

        $query = DB::connection($context->connectionName)
            ->table($table)
            ->where('id', $id)
            ->select('id')
            ->selectRaw(
                'UNIX_TIMESTAMP(created_at) AS created_at_unix'
            )
            ->selectRaw(
                'UNIX_TIMESTAMP(updated_at) AS updated_at_unix'
            );

        if (isset(self::HISTORY_RELATIONS[$table])) {
            $query->addSelect(
                self::HISTORY_RELATIONS[$table]['foreign_key']
            );
        }

        $record = $query->lockForUpdate()->first();

        if ($record === null) {
            throw new RuntimeException(
                __('Het record :table, record :id, ontbreekt bij de chronologiecontrole.', [
                    'table' => $table,
                    'id' => $id,
                ])
            );
        }

        $result = [
            'table_name' => $table,
            'record_id' => (string) $record->id,
            'created_at' => $record->created_at_unix === null
                ? null
                : (int) $record->created_at_unix,
            'updated_at' => $record->updated_at_unix === null
                ? null
                : (int) $record->updated_at_unix,
            'batch_id' => null,
        ];

        if (isset(self::HISTORY_RELATIONS[$table])) {
            $foreignKey = self::HISTORY_RELATIONS[$table]['foreign_key'];

            if ($record->{$foreignKey} === null) {
                throw new RuntimeException(
                    __('Een geschiedenislog heeft geen bijbehorende batch.')
                );
            }

            $result['batch_id'] = (string) $record->{$foreignKey};
        }

        return $result;
    }

    /**
     * @param  array<string, array<string, mixed>>  $records
     */
    private function addRecord(
        TimestampCorrectionExecutionContext $context,
        array &$records,
        string $table,
        string $id,
    ): void {
        $key = $this->recordKey($table, $id);

        if (! isset($records[$key])) {
            $records[$key] = $this->readRecord(
                $context,
                $table,
                $id,
            );
        }
    }

    /**
     * @param  array<array-key, mixed>  $proposals
     * @return array<string, array<string, mixed>>
     */
    private function collectRecords(
        TimestampCorrectionExecutionContext $context,
        array $proposals,
    ): array {
        if ($proposals === []) {
            throw new RuntimeException(
                __('De chronologiecontrole bevat geen correctievoorstellen.')
            );
        }

        $records = [];

        foreach ($proposals as $proposal) {
            if (! $proposal instanceof TimestampCorrectionProposal) {
                throw new RuntimeException(
                    __('De chronologiecontrole bevat een ongeldig correctievoorstel.')
                );
            }

            $item = $proposal->inventoryItem;

            $this->addRecord(
                $context,
                $records,
                $item->tableName,
                $item->recordKey['id'],
            );
        }

        $selectedRecords = $records;

        foreach ($selectedRecords as $record) {
            $table = $record['table_name'];

            // Bij een geselecteerde geschiedenislog:
            // voeg de bijbehorende batch toe.
            if (isset(self::HISTORY_RELATIONS[$table])) {
                $relation = self::HISTORY_RELATIONS[$table];

                $this->addRecord(
                    $context,
                    $records,
                    $relation['batch_table'],
                    $record['batch_id'],
                );
            }

            // Bij een geselecteerde geschiedenisbatch:
            // voeg alle bijbehorende logs toe.
            foreach (self::HISTORY_RELATIONS as $logTable => $relation) {
                if ($relation['batch_table'] !== $table) {
                    continue;
                }

                $this->validateTable($context, $logTable);

                $ids = DB::connection($context->connectionName)
                    ->table($logTable)
                    ->where(
                        $relation['foreign_key'],
                        $record['record_id'],
                    )
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->pluck('id');

                foreach ($ids as $id) {
                    $this->addRecord(
                        $context,
                        $records,
                        $logTable,
                        (string) $id,
                    );
                }
            }
        }

        ksort($records, SORT_STRING);

        return $records;
    }

    /**
     * @param  array<string, array<string, mixed>>  $originalRecords
     * @param  array<array-key, mixed>  $proposals
     * @return array<string, array<string, mixed>>
     */
    private function buildProposedRecords(
        array $originalRecords,
        array $proposals,
        bool $reversion = false,
    ): array {
        $records = $originalRecords;
        $processed = [];

        foreach ($proposals as $proposal) {
            $item = $proposal->inventoryItem;

            $key = $this->recordKey(
                $item->tableName,
                $item->recordKey['id'],
            );

            $column = $item->columnName;
            $timestampKey = $key.':'.$column;

            if (
                ! isset($records[$key])
                || ! in_array(
                    $column,
                    ['created_at', 'updated_at'],
                    true,
                )
                || $proposal->proposedUnixTimestamp === null
                || $item->originalUnixTimestamp === null
            ) {
                throw new RuntimeException(
                    __('Een correctievoorstel is ongeschikt voor chronologiecontrole.')
                );
            }

            if (isset($processed[$timestampKey])) {
                throw new RuntimeException(
                    __('De chronologiecontrole bevat een dubbele timestamp.')
                );
            }

            $expectedTimestamp = $reversion
                ? $proposal->proposedUnixTimestamp
                : $item->originalUnixTimestamp;

            $targetTimestamp = $reversion
                ? $item->originalUnixTimestamp
                : $proposal->proposedUnixTimestamp;

            if ($originalRecords[$key][$column] !== $expectedTimestamp) {
                throw new RuntimeException(
                    $reversion
                        ? __('De toegepaste timestamp wijkt af van het herstelvoorstel.')
                        : __('De oorspronkelijke timestamp wijkt af van het correctievoorstel.')
                );
            }

            $records[$key][$column] = $targetTimestamp;

            $processed[$timestampKey] = true;
        }

        return $records;
    }

    private function calculateViolation(
        ?int $earlier,
        ?int $later,
    ): ?int {
        if ($earlier === null || $later === null) {
            return null;
        }

        return max(0, $earlier - $later);
    }

    /**
     * @param  array<string, array<string, mixed>>  $records
     * @return array<string, array<string, mixed>>
     */
    private function buildChecks(array $records): array
    {
        $checks = [];

        foreach ($records as $key => $record) {
            $checks['record:'.$key] = [
                'rule' => 'record_chronology',
                'table_name' => $record['table_name'],
                'record_id' => $record['record_id'],
                'violation_seconds' => $this->calculateViolation(
                    $record['created_at'],
                    $record['updated_at'],
                ),
            ];

            $relation = self::HISTORY_RELATIONS[
                $record['table_name']
            ] ?? null;

            if ($relation === null) {
                continue;
            }

            $batchKey = $this->recordKey(
                $relation['batch_table'],
                $record['batch_id'],
            );

            if (! isset($records[$batchKey])) {
                throw new RuntimeException(
                    __('De bijbehorende geschiedenisbatch ontbreekt.')
                );
            }

            $checks['history:'.$key] = [
                'rule' => 'history_chronology',
                'table_name' => $record['table_name'],
                'record_id' => $record['record_id'],
                'batch_table' => $relation['batch_table'],
                'batch_id' => $record['batch_id'],
                'violation_seconds' => $this->calculateViolation(
                    $records[$batchKey]['created_at'],
                    $record['created_at'],
                ),
            ];
        }

        ksort($checks, SORT_STRING);

        return $checks;
    }

    /**
     * @param  array<string, array<string, mixed>>  $originalChecks
     * @param  array<string, array<string, mixed>>  $proposedChecks
     * @return array<string, array<string, mixed>>
     */
    private function compareChecks(
        array $originalChecks,
        array $proposedChecks,
    ): array {
        if (
            array_keys($originalChecks)
            !== array_keys($proposedChecks)
        ) {
            throw new RuntimeException(
                __('De chronologiecontroles komen niet overeen.')
            );
        }

        $results = [];

        foreach ($originalChecks as $key => $original) {
            $proposed = $proposedChecks[$key];

            $before = $original['violation_seconds'];
            $after = $proposed['violation_seconds'];

            $status = match (true) {
                $before === null && $after === null => 'not_applicable',
                $before === null || $after === null => 'inconsistent',
                $before === 0 && $after > 0 => 'new_violation',
                $after > $before => 'worsened_violation',
                $before > 0 && $after === 0 => 'resolved_violation',
                $before > $after => 'improved_violation',
                $before > 0 => 'existing_violation',
                default => 'valid',
            };

            unset($original['violation_seconds']);

            $results[$key] = [
                ...$original,
                'original_violation_seconds' => $before,
                'proposed_violation_seconds' => $after,
                'status' => $status,
            ];
        }

        return $results;
    }

    /**
     * @param  array<string, array<string, mixed>>  $results
     */
    private function ensureNoBlockingViolations(
        array $results,
    ): void {
        foreach ($results as $result) {
            if (in_array(
                $result['status'],
                [
                    'new_violation',
                    'worsened_violation',
                    'inconsistent',
                ],
                true,
            )) {
                throw new RuntimeException(
                    __('De timestampcorrectie veroorzaakt een ontoelaatbare chronologische afwijking voor :table, record :id.', [
                        'table' => $result['table_name'],
                        'id' => $result['record_id'],
                    ])
                );
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $proposals
     * @return array<string, mixed>
     */
    public function validateBeforeCorrection(
        TimestampCorrectionExecutionContext $context,
        array $proposals,
    ): array {
        $this->validateContext($context);

        $originalRecords = $this->collectRecords(
            $context,
            $proposals,
        );

        $proposedRecords = $this->buildProposedRecords(
            $originalRecords,
            $proposals,
        );

        $results = $this->compareChecks(
            $this->buildChecks($originalRecords),
            $this->buildChecks($proposedRecords),
        );

        $this->ensureNoBlockingViolations($results);

        $this->validateContext($context);

        return [
            'original_records' => $originalRecords,
            'proposed_records' => $proposedRecords,
            'checks' => $results,
            'checked_record_count' => count($originalRecords),
            'check_count' => count($results),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $proposals
     * @param  array<string, mixed>  $beforeCorrection
     * @return array<string, mixed>
     */
    public function validateAfterCorrection(
        TimestampCorrectionExecutionContext $context,
        array $proposals,
        array $beforeCorrection,
    ): array {
        $this->validateContext($context);

        $actualRecords = $this->collectRecords(
            $context,
            $proposals,
        );

        if (
            $actualRecords
            !== $beforeCorrection['proposed_records']
        ) {
            throw new RuntimeException(
                __('De opgeslagen situatie wijkt af van de vooraf gecontroleerde chronologische situatie.')
            );
        }

        $results = $this->compareChecks(
            $this->buildChecks(
                $beforeCorrection['original_records']
            ),
            $this->buildChecks($actualRecords),
        );

        $this->ensureNoBlockingViolations($results);

        $this->validateContext($context);

        return [
            'checked_record_count' => count($actualRecords),
            'check_count' => count($results),
            'checks' => $results,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $proposals
     * @return array<string, mixed>
     */
    public function validateBeforeReversion(
        TimestampCorrectionExecutionContext $context,
        array $proposals,
    ): array {
        $this->validateContext($context);

        $originalRecords = $this->collectRecords(
            $context,
            $proposals,
        );

        $proposedRecords = $this->buildProposedRecords(
            $originalRecords,
            $proposals,
            reversion: true,
        );

        $results = $this->compareChecks(
            $this->buildChecks($originalRecords),
            $this->buildChecks($proposedRecords),
        );

        $this->ensureNoBlockingViolations($results);

        $this->validateContext($context);

        return [
            'original_records' => $originalRecords,
            'proposed_records' => $proposedRecords,
            'checks' => $results,
            'checked_record_count' => count($originalRecords),
            'check_count' => count($results),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $proposals
     * @param  array<string, mixed>  $beforeReversion
     * @return array<string, mixed>
     */
    public function validateAfterReversion(
        TimestampCorrectionExecutionContext $context,
        array $proposals,
        array $beforeReversion,
    ): array {
        return $this->validateAfterCorrection(
            $context,
            $proposals,
            $beforeReversion,
        );
    }
}
