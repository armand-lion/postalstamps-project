<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampInventoryItem;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use RuntimeException;

class TimestampInventoryService
{
    /**
     * Haal de gevalideerde chunkgrootte voor de inventarisatie op.
     */
    private function getChunkSize(): int
    {
        $chunkSize = config('timestamp-correction.chunk_size');

        if (
            ! is_int($chunkSize)
            || $chunkSize < 1
            || $chunkSize > 10000
        ) {
            throw new RuntimeException(
                __('De chunkgrootte moet een geheel getal tussen 1 en 10000 zijn.')
            );
        }

        return $chunkSize;
    }

    /**
     * Bouw de lees-query voor een gevalideerde tabel op.
     *
     * @param  array<int, string>  $timestampColumns
     */
    private function buildInventoryQuery(
        string $connectionName,
        string $tableName,
        array $timestampColumns
    ): Builder {
        $connection = DB::connection($connectionName);

        $query = $connection->table($tableName)
            ->select('id');

        foreach ($timestampColumns as $column) {
            $expression = match ($column) {
                'created_at' => 'UNIX_TIMESTAMP(`created_at`) AS `created_at_unix`',
                'updated_at' => 'UNIX_TIMESTAMP(`updated_at`) AS `updated_at_unix`',
                default => throw new RuntimeException(
                    __('Niet-ondersteunde timestampkolom: :column', ['column' => $column])
                ),
            };

            $query->addSelect($column);
            $query->selectRaw($expression);
        }

        return $query;
    }

    /**
     * Maak een inventarisatie-item van een timestampkolom.
     *
     * @param  array<string, string>  $recordKey
     */
    private function createInventoryItem(
        string $connectionName,
        string $databaseName,
        string $tableName,
        array $recordKey,
        string $columnName,
        object $record
    ): TimestampInventoryItem {
        $originalUtc = $record->{$columnName};
        $originalUnixTimestamp = $record->{$columnName.'_unix'};

        if (
            $originalUnixTimestamp !== null
            && filter_var(
                $originalUnixTimestamp,
                FILTER_VALIDATE_INT
            ) === false
        ) {
            throw new RuntimeException(
                __('Ongeldige Unix-timestamp: :table.:column', [
                    'table' => $tableName,
                    'column' => $columnName,
                ])
            );
        }

        return new TimestampInventoryItem(
            connectionName: $connectionName,
            databaseName: $databaseName,
            tableName: $tableName,
            recordKey: $recordKey,
            columnName: $columnName,
            originalUtc: $originalUtc,
            originalUnixTimestamp: $originalUnixTimestamp === null
                ? null
                : (int) $originalUnixTimestamp,
        );
    }

    /**
     * Lees de timestampwaarden van een gevalideerde tabel uit.
     *
     * @param  array<int, string>  $timestampColumns
     * @return LazyCollection<int, TimestampInventoryItem>
     */
    private function inventoryTable(
        string $connectionName,
        string $temporaryName,
        string $databaseName,
        string $tableName,
        array $timestampColumns,
        int $chunkSize
    ): LazyCollection {
        return LazyCollection::make(function () use (
            $connectionName,
            $temporaryName,
            $databaseName,
            $tableName,
            $timestampColumns,
            $chunkSize
        ) {
            $records = $this->buildInventoryQuery(
                $temporaryName,
                $tableName,
                $timestampColumns
            )->lazyById($chunkSize, 'id');

            foreach ($records as $record) {
                $recordKey = $this->extractRecordKey(
                    $tableName,
                    $record
                );

                foreach ($timestampColumns as $columnName) {
                    yield $this->createInventoryItem(
                        $connectionName,
                        $databaseName,
                        $tableName,
                        $recordKey,
                        $columnName,
                        $record
                    );
                }
            }
        });
    }

    /**
     * Inventariseer alle toegestane timestampwaarden binnen één UTC-sessie.
     *
     * De callback verwerkt ieder inventarisatie-item onmiddellijk.
     */
    public function inventory(
        string $connectionName,
        Closure $processItem,
        ?Closure $processMetadata = null
    ): int {
        $chunkSize = $this->getChunkSize();

        return $this->withUtcSession(
            $connectionName,
            function (string $temporaryName) use (
                $connectionName,
                $processItem,
                $processMetadata,
                $chunkSize
            ): int {
                $schema = $this->validateSchema($temporaryName);

                if ($processMetadata !== null) {
                    $processMetadata([
                        'connection_name' => $connectionName,
                        'database_name' => $schema['database'],
                        'database_version' => $schema['version'],
                        'database_session_timezone' => $this->getSessionTimezone($temporaryName),
                        'table_count' => $schema['table_count'],
                        'tables' => $schema['tables'],
                    ]);
                }

                $count = 0;

                foreach ($schema['tables'] as $tableName => $table) {
                    $items = $this->inventoryTable(
                        $connectionName,
                        $temporaryName,
                        $schema['database'],
                        $tableName,
                        $table['timestamp_columns'],
                        $chunkSize
                    );

                    foreach ($items as $item) {
                        $processItem($item);

                        $count++;
                    }
                }

                return $count;
            }
        );
    }

    /**
     * Controleer de databasestructuur van alle toegestane tabellen.
     *
     * @return array<string, mixed>
     */
    public function validateSchema(string $connectionName): array
    {
        $connection = DB::connection($connectionName);

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new RuntimeException(
                __('Alleen MariaDB via de MySQL- of MariaDB-driver wordt ondersteund.')
            );
        }

        $database = $connection->getDatabaseName();

        $activeDatabase = $connection->selectOne(
            'SELECT DATABASE() AS database_name'
        )->database_name;

        if ($activeDatabase !== $database) {
            throw new RuntimeException(
                __('De actieve database komt niet overeen met de geconfigureerde database.')
            );
        }

        $version = $connection->selectOne(
            'SELECT VERSION() AS version'
        )->version;

        if (! str_contains(strtolower($version), 'mariadb')) {
            throw new RuntimeException(
                __('De database is geen MariaDB-installatie.')
            );
        }

        /** @var array<string, list<string>> $allowedTableGroups */
        $allowedTableGroups = config('timestamp-correction.allowed_tables');

        $tables = collect($allowedTableGroups)
            ->map(fn (array $group) => collect($group)->sort()->values()->all())
            ->flatten()
            ->values()
            ->all();

        if ($tables === []) {
            throw new RuntimeException(
                __('De lijst met toegestane tabellen is leeg.')
            );
        }

        if (count($tables) !== count(array_unique($tables))) {
            throw new RuntimeException(
                __('De lijst met toegestane tabellen bevat dubbele tabelnamen.')
            );
        }

        $allowedColumns = config(
            'timestamp-correction.allowed_columns',
            []
        );

        if (
            $allowedColumns === []
            || count($allowedColumns) !== count(array_unique($allowedColumns))
        ) {
            throw new RuntimeException(
                __('De lijst met toegestane kolommen is leeg of bevat dubbele kolomnamen.')
            );
        }

        $excludedTables = config(
            'timestamp-correction.excluded_tables',
            []
        );

        $excludedColumns = config(
            'timestamp-correction.excluded_columns',
            []
        );

        $validatedTables = [];
        $errors = [];

        foreach ($tables as $table) {
            if (in_array($table, $excludedTables, true)) {
                $errors[] = __('Tegenstrijdige tabelconfiguratie: :table', [
                    'table' => $table,
                ]);

                continue;
            }

            $tableInfo = $connection->selectOne(
                'SELECT ENGINE
                 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = ?
                 AND TABLE_NAME = ?',
                [$database, $table]
            );

            if ($tableInfo === null) {
                $errors[] = __('Tabel ontbreekt: :table', [
                    'table' => $table,
                ]);

                continue;
            }

            if (strtoupper($tableInfo->ENGINE) !== 'INNODB') {
                $errors[] = __('Tabel gebruikt geen InnoDB: :table', [
                    'table' => $table,
                ]);
            }

            $columns = $connection->select(
                'SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, EXTRA
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = ?
                AND TABLE_NAME = ?',
                [$database, $table]
            );

            $primaryKeys = $connection->select(
                'SELECT COLUMN_NAME
                 FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = ?
                 AND TABLE_NAME = ?
                 AND CONSTRAINT_NAME = ?',
                [$database, $table, 'PRIMARY']
            );

            if (
                count($primaryKeys) !== 1
                || $primaryKeys[0]->COLUMN_NAME !== 'id'
            ) {
                $errors[] = __('Ongeldige primaire sleutelstructuur: :table', [
                    'table' => $table,
                ]);
            }

            $columnMap = collect($columns)
                ->keyBy('COLUMN_NAME');

            $idColumn = $columnMap->get('id');

            if (
                $idColumn === null
                || strtolower($idColumn->DATA_TYPE) !== 'bigint'
                || ! str_contains(strtolower($idColumn->COLUMN_TYPE), 'unsigned')
                || ! str_contains(strtolower($idColumn->EXTRA), 'auto_increment')
            ) {
                $errors[] = __('Ongeldig datatype of AUTO_INCREMENT ontbreekt: :table.id', [
                    'table' => $table,
                ]);
            }

            $timestampColumns = [];

            foreach ($allowedColumns as $column) {
                if (in_array(
                    $column,
                    $excludedColumns[$table] ?? [],
                    true
                )) {
                    $errors[] = __('Tegenstrijdige kolomconfiguratie: :table.:column', [
                        'table' => $table,
                        'column' => $column,
                    ]);

                    continue;
                }

                if (! $columnMap->has($column)) {
                    $errors[] = __('Verplichte kolom ontbreekt: :table.:column', [
                        'table' => $table,
                        'column' => $column,
                    ]);

                    continue;
                }

                $columnInfo = $columnMap->get($column);

                if (strtolower($columnInfo->DATA_TYPE) !== 'timestamp') {
                    $errors[] = __('Kolom :table.:column is geen TIMESTAMP.', [
                        'table' => $table,
                        'column' => $column,
                    ]);

                    continue;
                }

                if (
                    strtolower($columnInfo->COLUMN_TYPE) !== 'timestamp'
                    || trim($columnInfo->EXTRA) !== ''
                ) {
                    $$errors[] = __('Niet-ondersteunde timestampstructuur: :table.:column', [
                        'table' => $table,
                        'column' => $column,
                    ]);

                    continue;
                }

                $timestampColumns[] = $column;
            }

            $validatedTables[$table] = [
                'primary_keys' => array_map(
                    fn ($key) => $key->COLUMN_NAME,
                    $primaryKeys
                ),
                'timestamp_columns' => $timestampColumns,
            ];
        }

        if ($errors !== []) {
            throw new RuntimeException(
                __('Databaseschemavalidatie mislukt:')
                ."\n"
                .implode("\n", $errors)
            );
        }

        return [
            'connection' => $connectionName,
            'database' => $database,
            'version' => $version,
            'table_count' => count($validatedTables),
            'tables' => $validatedTables,
        ];
    }

    /**
     * Haal de primaire sleutelwaarden uit een database-record.
     *
     * @return array<string, string>
     */
    public function extractRecordKey(
        string $tableName,
        object $record
    ): array {
        $primaryKeys = ['id'];

        $recordKey = [];

        foreach ($primaryKeys as $column) {
            $value = $record->{$column} ?? null;

            if (
                ! is_int($value)
                && ! is_string($value)
            ) {
                throw new RuntimeException(
                    __('Ongeldige primaire sleutelwaarde: :table.:column', [
                        'table' => $tableName,
                        'column' => $column,
                    ])
                );
            }

            $value = (string) $value;

            if (preg_match('/\A[0-9]+\z/', $value) !== 1) {
                throw new RuntimeException(
                    __('Ongeldige primaire sleutelwaarde: :table.:column', [
                        'table' => $tableName,
                        'column' => $column,
                    ])
                );
            }

            $value = ltrim($value, '0');

            $maximum = '18446744073709551615';

            if (
                $value === ''
                || strlen($value) > strlen($maximum)
                || (
                    strlen($value) === strlen($maximum)
                    && strcmp($value, $maximum) > 0
                )
            ) {
                throw new RuntimeException(
                    __('Primaire sleutelwaarde buiten bereik: :table.:column', [
                        'table' => $tableName,
                        'column' => $column,
                    ])
                );
            }

            $recordKey[$column] = $value;
        }

        return $recordKey;
    }

    /**
     * Stel de databaseverbinding expliciet in op UTC.
     */
    public function setUtcSession(string $connectionName): void
    {
        $connection = DB::connection($connectionName);

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new RuntimeException(
                __('UTC-sessie vereist een MySQL/MariaDB-verbinding.')
            );
        }

        $connection->statement(
            "SET SESSION time_zone = '+00:00'"
        );

        $timezone = $this->getSessionTimezone($connectionName);

        if ($timezone !== '+00:00') {
            throw new RuntimeException(
                __('De databaseverbinding kon niet op UTC worden ingesteld.')
            );
        }
    }

    /**
     * Haal de huidige tijdzone van de databasesessie op.
     */
    public function getSessionTimezone(string $connectionName): string
    {
        $connection = DB::connection($connectionName);

        $result = $connection->selectOne(
            'SELECT @@session.time_zone AS timezone',
            [],
            false
        );

        if (
            $result === null
            || ! is_string($result->timezone)
            || $result->timezone === ''
        ) {
            throw new RuntimeException(
                __('De huidige sessie tijdzone kon niet worden vastgesteld.')
            );
        }

        return $result->timezone;
    }

    /**
     * Herstel de oorspronkelijke tijdzone van de databasesessie.
     */
    public function restoreSessionTimezone(
        string $connectionName,
        string $originalTimezone
    ): void {
        $connection = DB::connection($connectionName);

        $connection->statement(
            'SET SESSION time_zone = ?',
            [$originalTimezone]
        );

        if (
            $this->getSessionTimezone($connectionName)
            !== $originalTimezone
        ) {
            throw new RuntimeException(
                __('De oorspronkelijke sessie tijdzone kon niet worden hersteld.')
            );
        }
    }

    /**
     * Voer een bewerking uit binnen een tijdelijke UTC-sessie.
     */
    public function withUtcSession(
        string $connectionName,
        Closure $callback
    ): mixed {
        if (
            config('app.timezone') !== 'UTC'
            || date_default_timezone_get() !== 'UTC'
        ) {
            throw new RuntimeException(
                __('De applicatietijdzone moet UTC zijn tijdens de inventarisatie.')
            );
        }

        $originalConnection = DB::connection($connectionName);

        if ($originalConnection->transactionLevel() !== 0) {
            throw new RuntimeException(
                __('De UTC-inventarisatie mag niet binnen een bestaande transactie worden uitgevoerd.')
            );
        }

        $temporaryName = $this->createInventoryConnection($connectionName);

        try {
            $connection = DB::connection($temporaryName);

            $this->setUtcSession($temporaryName);

            $originalPdo = $connection->getPdo();

            $connection->statement(
                'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY'
            );

            $connection->beginTransaction();

            $result = $callback($temporaryName);

            if (
                $connection->getPdo() !== $originalPdo
                || $connection->transactionLevel() !== 1
                || ! $originalPdo->inTransaction()
            ) {
                throw new RuntimeException(
                    __('De oorspronkelijke inventarisatiesessie is niet meer beschikbaar.')
                );
            }

            if ($this->getSessionTimezone($temporaryName) !== '+00:00') {
                throw new RuntimeException(
                    __('De tijdzone van de inventarisatiesessie is gewijzigd.')
                );
            }

            $connection->rollBack();

            return $result;
        } catch (\Throwable $exception) {
            try {
                if (
                    isset($originalPdo)
                    && $originalPdo->inTransaction()
                ) {
                    $originalPdo->rollBack();
                }
            } catch (\Throwable) {
                // Behoud de oorspronkelijke uitzondering.
            }

            throw $exception;
        } finally {
            $this->purgeInventoryConnection($temporaryName);
        }
    }

    /**
     * Maak een onafhankelijke verbinding voor de inventarisatie.
     */
    private function createInventoryConnection(
        string $connectionName
    ): string {
        $config = DB::connection($connectionName)->getConfig();

        $temporaryName = 'timestamp_inventory_'.bin2hex(random_bytes(16));

        $config['name'] = $temporaryName;

        $config['options'][\PDO::ATTR_PERSISTENT] = false;

        $originalConfig = config("database.connections.{$connectionName}", []);

        if (
            isset($originalConfig['read'])
            || isset($originalConfig['write'])
            || isset($config['read'])
            || isset($config['write'])
            || str_contains($connectionName, '::')
        ) {
            throw new RuntimeException(
                __('Afzonderlijke read/write-verbindingen worden niet ondersteund tijdens de inventarisatie.')
            );
        }

        $connection = DB::connectUsing($temporaryName, $config);

        if (! $connection instanceof Connection) {
            DB::purge($temporaryName);

            throw new RuntimeException(
                __('De tijdelijke inventarisatieverbinding heeft een niet-ondersteund verbindingstype.')
            );
        }

        $connection->setReconnector(function () {
            throw new RuntimeException(
                __('Automatisch opnieuw verbinden tijdens de inventarisatie is niet toegestaan.')
            );
        });

        return $temporaryName;
    }

    /**
     * Verbreek en verwijder de tijdelijke inventarisatieverbinding.
     */
    private function purgeInventoryConnection(
        string $temporaryName
    ): void {
        if (! str_starts_with($temporaryName, 'timestamp_inventory_')) {
            throw new RuntimeException(
                __('Alleen tijdelijke inventarisatieverbindingen mogen worden verwijderd.')
            );
        }

        DB::purge($temporaryName);
    }
}
