<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampCorrectionExecutionContext;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

class TimestampCorrectionTransactionService
{
    public function __construct(
        private readonly TimestampInventoryService $inventoryService,
    ) {}

    public function execute(
        string $connectionName,
        Closure $callback,
    ): mixed {
        return $this->withExclusiveLock(
            $connectionName,
            fn (TimestampCorrectionExecutionContext $context) => $this->executeTransaction($context, $callback),
        );
    }

    public function withExclusiveLock(
        string $connectionName,
        Closure $callback,
    ): mixed {
        if (
            config('app.timezone') !== 'UTC'
            || date_default_timezone_get() !== 'UTC'
        ) {
            throw new RuntimeException(
                __('De applicatietijdzone moet UTC zijn.')
            );
        }

        $originalConnection = DB::connection($connectionName);

        if (
            $originalConnection->transactionLevel() !== 0
            || $originalConnection->getPdo()->inTransaction()
        ) {
            throw new RuntimeException(
                __('Een correctietransactie mag niet binnen een bestaande transactie worden uitgevoerd.')
            );
        }

        $temporaryName = $this->createConnection($connectionName);

        try {
            $connection = DB::connection($temporaryName);

            $this->inventoryService->setUtcSession($temporaryName);

            $originalPdo = $connection->getPdo();

            $schema = $this->inventoryService->validateSchema(
                $temporaryName,
            );

            $lockName = $this->buildLockName(
                $schema['database'],
            );

            $this->acquireLock($temporaryName, $lockName);

            $lockAcquired = true;

            $context = new TimestampCorrectionExecutionContext(
                connectionName: $temporaryName,
                schema: $schema,
                pdo: $originalPdo,
                lockName: $lockName,
            );

            $this->ensureContextIsValid($context, 0);

            $result = $callback($context);

            $this->ensureContextIsValid($context, 0);

            return $result;
        } catch (Throwable $exception) {
            $executionException = $exception;

            throw $exception;
        } finally {
            if (isset($context)) {
                $context->invalidate(
                    __('De exclusieve correctiesessie is beëindigd.')
                );
            }

            try {
                if (
                    isset($originalPdo)
                    && $originalPdo->inTransaction()
                ) {
                    $originalPdo->rollBack();
                }
            } catch (Throwable) {
                // Behoud de oorspronkelijke uitzondering.
            } finally {
                try {
                    if (
                        ($lockAcquired ?? false)
                        && isset($originalPdo, $lockName)
                        && ! $originalPdo->inTransaction()
                    ) {
                        $statement = $originalPdo->prepare(
                            'SELECT RELEASE_LOCK(?)'
                        );

                        $statement->execute([$lockName]);
                        $statement->closeCursor();
                    }
                } catch (Throwable $cleanupException) {
                    if (! isset($executionException)) {
                        throw new RuntimeException(
                            __('De databasevergrendeling kon niet veilig worden vrijgegeven.'),
                            0,
                            $cleanupException,
                        );
                    }
                } finally {
                    DB::purge($temporaryName);
                }
            }
        }
    }

    private function ensureContextIsValid(
        TimestampCorrectionExecutionContext $context,
        int $expectedTransactionLevel,
    ): void {
        $context->ensureUsable();

        try {
            $connection = DB::connection(
                $context->connectionName,
            );

            if (
                $connection->getPdo() !== $context->pdo
                || $connection->transactionLevel() !== $expectedTransactionLevel
                || $context->pdo->inTransaction() !== ($expectedTransactionLevel > 0)
            ) {
                throw new RuntimeException(
                    __('De oorspronkelijke correctiesessie is niet meer beschikbaar.')
                );
            }

            if (
                $this->inventoryService->getSessionTimezone(
                    $context->connectionName,
                ) !== '+00:00'
            ) {
                throw new RuntimeException(
                    __('De tijdzone van de correctiesessie is gewijzigd.')
                );
            }

            $this->ensureLockIsOwned(
                $context->connectionName,
                $context->lockName,
            );
        } catch (Throwable $exception) {
            $context->invalidate($exception->getMessage());

            throw $exception;
        }
    }

    public function executeTransaction(
        TimestampCorrectionExecutionContext $context,
        Closure $callback,
    ): mixed {
        $this->ensureContextIsValid($context, 0);

        $connection = DB::connection(
            $context->connectionName,
        );

        try {
            $connection->statement(
                'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ WRITE'
            );

            $connection->beginTransaction();

            $this->ensureContextIsValid($context, 1);
        } catch (Throwable $exception) {
            $context->invalidate(
                __('De correctietransactie kon niet veilig worden gestart.')
            );

            throw $exception;
        }

        try {
            $result = $callback(
                $context->connectionName,
                $context->schema,
            );

            $this->ensureContextIsValid($context, 1);
        } catch (Throwable $exception) {
            $this->rollbackTransaction($context);

            if (! $context->isUsable()) {
                throw new RuntimeException(
                    __('De correctiesessie is niet meer veilig bruikbaar. Herstelcontrole is noodzakelijk.'),
                    0,
                    $exception,
                );
            }

            throw $exception;
        }

        try {
            $connection->commit();

            $this->ensureContextIsValid($context, 0);
        } catch (Throwable $exception) {
            $context->invalidate(
                __('De uitkomst van de commit kan niet worden bevestigd.')
            );

            throw new RuntimeException(
                __('De uitkomst van de correctietransactie is onzeker. Herstelcontrole is noodzakelijk.'),
                0,
                $exception,
            );
        }

        return $result;
    }

    private function rollbackTransaction(
        TimestampCorrectionExecutionContext $context,
    ): void {
        try {
            $connection = DB::connection(
                $context->connectionName,
            );

            if (
                $connection->getPdo() !== $context->pdo
                || $connection->transactionLevel() !== 1
                || ! $context->pdo->inTransaction()
            ) {
                throw new RuntimeException(
                    __('De oorspronkelijke transactie is niet meer beschikbaar.')
                );
            }

            $connection->rollBack();

            $this->ensureContextIsValid($context, 0);
        } catch (Throwable $exception) {
            $context->invalidate(
                __('Een veilige rollback kon niet worden bevestigd: ')
                .$exception->getMessage()
            );
        }
    }

    private function createConnection(
        string $connectionName,
    ): string {
        $config = DB::connection($connectionName)->getConfig();

        $originalConfig = config(
            "database.connections.{$connectionName}",
            [],
        );

        if (
            isset($originalConfig['read'])
            || isset($originalConfig['write'])
            || isset($config['read'])
            || isset($config['write'])
            || str_contains($connectionName, '::')
        ) {
            throw new RuntimeException(
                __('Afzonderlijke read/write-verbindingen worden niet ondersteund.')
            );
        }

        $temporaryName = 'timestamp_correction_'
            .bin2hex(random_bytes(16));

        $config['name'] = $temporaryName;
        $config['options'][PDO::ATTR_PERSISTENT] = false;

        $connection = DB::connectUsing(
            $temporaryName,
            $config,
        );

        if (! $connection instanceof Connection) {
            DB::purge($temporaryName);

            throw new RuntimeException(
                __('De tijdelijke correctieverbinding heeft een niet-ondersteund verbindingstype.')
            );
        }

        $connection->setReconnector(function () {
            throw new RuntimeException(
                __('Automatisch opnieuw verbinden tijdens een correctietransactie is niet toegestaan.')
            );
        });

        return $temporaryName;
    }

    private function buildLockName(
        string $databaseName,
    ): string {
        return 'timestamp_correction_'
            .substr(hash('sha256', $databaseName), 0, 40);
    }

    private function acquireLock(
        string $connectionName,
        string $lockName,
    ): void {
        $result = DB::connection($connectionName)->selectOne(
            'SELECT GET_LOCK(?, 0) AS acquired',
            [$lockName],
            false,
        );

        if (
            $result === null
            || ! in_array($result->acquired, [1, '1'], true)
        ) {
            throw new RuntimeException(
                __('Er is al een correctiebewerking actief of de databasevergrendeling kon niet worden verkregen.')
            );
        }
    }

    private function ensureLockIsOwned(
        string $connectionName,
        string $lockName,
    ): void {
        $result = DB::connection($connectionName)->selectOne(
            'SELECT IS_USED_LOCK(?) = CONNECTION_ID() AS owned',
            [$lockName],
            false,
        );

        if (
            $result === null
            || ! in_array($result->owned, [1, '1'], true)
        ) {
            throw new RuntimeException(
                __('De correctiesessie bezit de databasevergrendeling niet meer.')
            );
        }
    }
}
