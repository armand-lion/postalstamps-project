<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampCorrectionProposal;
use App\Data\TimestampCorrection\TimestampInventoryItem;
use App\Enums\TimestampCorrectionClassification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

class TimestampCorrectionReportService
{
    private const INVENTORY_FILENAME = 'inventory.jsonl';

    private const SUMMARY_FILENAME = 'summary.json';

    private const REPORT_FILENAME = 'report.txt';

    private const HASH_ALGORITHM = 'sha256';

    private const DIRECTORY_PERMISSIONS = 0700;

    public function __construct(
        private readonly TimestampInventoryService $inventoryService,
        private readonly TimestampClassificationService $classificationService,
        private readonly TimestampCorrectionFileService $fileService,
    ) {}

    private function getReportSchemaVersion(): int
    {
        $version = config('timestamp-correction.report_schema_version');

        if (! is_int($version) || $version !== 1) {
            throw new \RuntimeException(
                __('De geconfigureerde rapportageversie wordt niet ondersteund.')
            );
        }

        return $version;
    }

    private function generateReportIdentifier(): string
    {
        return (string) Str::uuid();
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function encodeJson(array $data, bool $prettyPrint = false): string
    {
        return $this->fileService->encodeJson($data, $prettyPrint);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function calculateDataHash(array $data): string
    {
        return $this->fileService->calculateDataHash($data);
    }

    private function calculateIdentityHash(TimestampInventoryItem $item): string
    {
        $recordKey = $item->recordKey;

        ksort($recordKey, SORT_STRING);

        return $this->calculateDataHash([
            'connection_name' => $item->connectionName,
            'database_name' => $item->databaseName,
            'table_name' => $item->tableName,
            'record_key' => $recordKey,
            'column_name' => $item->columnName,
        ]);
    }

    private function calculateProposalHash(
        TimestampCorrectionProposal $proposal,
    ): ?string {
        if ($proposal->classification !== TimestampCorrectionClassification::CorrectionRequired) {
            return null;
        }

        return $this->calculateDataHash([
            'schema_version' => $this->getReportSchemaVersion(),
            'identity_hash' => $this->calculateIdentityHash($proposal->inventoryItem),
            'original_utc' => $proposal->inventoryItem->originalUtc,
            'original_unix_timestamp' => $proposal->inventoryItem->originalUnixTimestamp,
            'classification' => $proposal->classification->value,
            'source_timezone' => $proposal->sourceTimezone,
            'historical_local_time' => $proposal->historicalLocalTime,
            'historical_offset_seconds' => $proposal->historicalOffsetSeconds,
            'proposed_utc' => $proposal->proposedUtc,
            'proposed_unix_timestamp' => $proposal->proposedUnixTimestamp,
            'difference_seconds' => $proposal->differenceSeconds,
            'is_ambiguous' => $proposal->isAmbiguous,
            'reason' => $proposal->reason,
            'evidence' => $proposal->evidence,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildInventoryRecord(
        string $reportIdentifier,
        TimestampCorrectionProposal $proposal,
    ): array {
        $item = $proposal->inventoryItem;

        return [
            'schema_version' => $this->getReportSchemaVersion(),
            'report_uuid' => $reportIdentifier,
            'connection_name' => $item->connectionName,
            'database_name' => $item->databaseName,
            'table_name' => $item->tableName,
            'record_key' => $item->recordKey,
            'column_name' => $item->columnName,
            'identity_hash' => $this->calculateIdentityHash($item),
            'original_utc' => $item->originalUtc,
            'original_unix_timestamp' => $item->originalUnixTimestamp,
            'classification' => $proposal->classification->value,
            'source_timezone' => $proposal->sourceTimezone,
            'historical_local_time' => $proposal->historicalLocalTime,
            'historical_offset_seconds' => $proposal->historicalOffsetSeconds,
            'proposed_utc' => $proposal->proposedUtc,
            'proposed_unix_timestamp' => $proposal->proposedUnixTimestamp,
            'difference_seconds' => $proposal->differenceSeconds,
            'is_ambiguous' => $proposal->isAmbiguous,
            'reason' => $proposal->reason,
            'evidence' => $proposal->evidence,
            'proposal_sha256' => $this->calculateProposalHash($proposal),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function initializeClassificationCounts(): array
    {
        $counts = [];

        foreach (TimestampCorrectionClassification::cases() as $classification) {
            $counts[$classification->value] = 0;
        }

        return $counts;
    }

    private function getClassificationLabel(
        TimestampCorrectionClassification $classification,
    ): string {
        return match ($classification) {
            TimestampCorrectionClassification::CorrectionRequired => __('Correctie vereist'),
            TimestampCorrectionClassification::AlreadyCorrect => __('Reeds correct'),
            TimestampCorrectionClassification::Uncertain => __('Onzeker'),
            TimestampCorrectionClassification::Ambiguous => __('Dubbelzinnig'),
            TimestampCorrectionClassification::Excluded => __('Uitgesloten'),
            TimestampCorrectionClassification::Empty => __('Leeg'),
        };
    }

    private function getStoragePath(): string
    {
        return $this->fileService->getStoragePath();
    }

    private function ensurePathHasNoSymlinks(string $path): void
    {
        $this->fileService->ensurePathHasNoSymlinks($path);
    }

    private function ensureSecureDirectoryPermissions(string $path): void
    {
        $this->fileService->ensureSecureDirectoryPermissions($path);
    }

    private function createSecureDirectory(string $path): void
    {
        $this->fileService->createSecureDirectory($path);
    }

    private function prepareDryRunStorage(): string
    {
        $storagePath = $this->getStoragePath();

        $this->createSecureDirectory($storagePath);

        $dryRunPath = $storagePath.'/dry-runs';

        $this->createSecureDirectory($dryRunPath);

        return $dryRunPath;
    }

    private function createTemporaryReportDirectory(
        string $reportIdentifier,
    ): string {
        if (! Str::isUuid($reportIdentifier)) {
            throw new \RuntimeException(
                __('De rapportage-identificatie is geen geldige UUID.')
            );
        }

        $dryRunPath = $this->prepareDryRunStorage();

        $finalPath = $dryRunPath.'/'.$reportIdentifier;
        $temporaryPath = $finalPath.'.partial';

        foreach ([$finalPath, $temporaryPath] as $path) {
            clearstatcache(true, $path);

            if (file_exists($path) || is_link($path)) {
                throw new \RuntimeException(
                    __('Er bestaat al een rapportagemap met deze identificatie.')
                );
            }
        }

        if (! mkdir($temporaryPath, self::DIRECTORY_PERMISSIONS)) {
            throw new \RuntimeException(
                __('De tijdelijke rapportagemap kon niet worden aangemaakt.')
            );
        }

        $this->ensurePathHasNoSymlinks($temporaryPath);
        $this->ensureSecureDirectoryPermissions($temporaryPath);

        return $temporaryPath;
    }

    private function ensureSecureFilePermissions(string $path): void
    {
        $this->fileService->ensureSecureFilePermissions($path);
    }

    /**
     * @return resource
     */
    private function openSecureFile(string $path)
    {
        return $this->fileService->openSecureFile($path);
    }

    /**
     * @param  resource  $handle
     */
    private function writeFileContent($handle, string $content): void
    {
        $this->fileService->writeFileContent($handle, $content);
    }

    /**
     * @param  resource  $handle
     */
    private function writeInventoryRecord(
        $handle,
        string $reportIdentifier,
        TimestampCorrectionProposal $proposal,
    ): void {
        $record = $this->buildInventoryRecord(
            $reportIdentifier,
            $proposal,
        );

        $this->writeFileContent(
            $handle,
            $this->encodeJson($record)."\n",
        );
    }

    /**
     * @param  resource  $handle
     */
    private function finalizeFile($handle): void
    {
        $this->fileService->finalizeFile($handle);
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function incrementClassificationCount(
        array &$counts,
        TimestampCorrectionProposal $proposal,
    ): void {
        $classification = $proposal->classification->value;

        if (! array_key_exists($classification, $counts)) {
            throw new \RuntimeException(
                __('De classificatie ontbreekt in de rapportagetellers.')
            );
        }

        $counts[$classification]++;
    }

    /**
     * @param  resource  $handle
     * @param  array<string, int>  $counts
     */
    private function processInventoryRecord(
        $handle,
        string $reportIdentifier,
        TimestampCorrectionProposal $proposal,
        array &$counts,
    ): void {
        $this->writeInventoryRecord(
            $handle,
            $reportIdentifier,
            $proposal,
        );

        $this->incrementClassificationCount(
            $counts,
            $proposal,
        );
    }

    /**
     * @param  resource  $handle
     * @param  array<string, int>  $counts
     * @param  array<string, mixed>  $databaseMetadata
     */
    private function streamInventory(
        $handle,
        string $reportIdentifier,
        string $connectionName,
        ?string $sourceTimezone,
        array &$counts,
        array &$databaseMetadata,
    ): int {
        return $this->inventoryService->inventory(
            $connectionName,
            function (TimestampInventoryItem $item) use (
                $handle,
                $reportIdentifier,
                $sourceTimezone,
                &$counts,
            ): void {
                $proposal = $this->classificationService->classify(
                    $item,
                    $sourceTimezone,
                );

                $this->processInventoryRecord(
                    $handle,
                    $reportIdentifier,
                    $proposal,
                    $counts,
                );
            },
            function (array $metadata) use (&$databaseMetadata): void {
                $databaseMetadata = $metadata;
            },
        );
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function ensureInventoryCountsMatch(
        int $inventoryCount,
        array $counts,
    ): void {
        if ($inventoryCount !== array_sum($counts)) {
            throw new \RuntimeException(
                __('Het aantal geïnventariseerde timestamps komt niet overeen met de classificatietellers.')
            );
        }

        if ($counts[TimestampCorrectionClassification::Excluded->value] !== 0) {
            throw new \RuntimeException(
                __('Uitgesloten timestamps mogen niet in de JSONL-inventarisatie voorkomen.')
            );
        }
    }

    /**
     * @return array{
     *     inventory_count: int,
     *     classification_counts: array<string, int>,
     *     database_metadata: array<string, mixed>
     * }
     */
    private function generateInventoryFile(
        string $temporaryPath,
        string $reportIdentifier,
        string $connectionName,
        ?string $sourceTimezone,
    ): array {
        $counts = $this->initializeClassificationCounts();
        $databaseMetadata = [];

        $handle = $this->openSecureFile(
            $temporaryPath.'/'.self::INVENTORY_FILENAME,
        );

        try {
            $inventoryCount = $this->streamInventory(
                $handle,
                $reportIdentifier,
                $connectionName,
                $sourceTimezone,
                $counts,
                $databaseMetadata,
            );

            $this->ensureInventoryCountsMatch(
                $inventoryCount,
                $counts,
            );
        } catch (\Throwable $exception) {
            @fclose($handle);

            throw $exception;
        }

        $this->finalizeFile($handle);

        return [
            'inventory_count' => $inventoryCount,
            'classification_counts' => $counts,
            'database_metadata' => $databaseMetadata,
        ];
    }

    private function getCurrentUtcTime(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC');
    }

    /**
     * @return array{started_at: string, completed_at: string, duration_ms: int}
     */
    private function buildTimingMetadata(
        CarbonImmutable $startedAt,
        CarbonImmutable $completedAt,
    ): array {
        return [
            'started_at' => $startedAt->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'completed_at' => $completedAt->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'duration_ms' => (int) round(
                $startedAt->diffInMilliseconds($completedAt, true),
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildApplicationMetadata(): array
    {
        return [
            'laravel_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'application_timezone' => config('app.timezone'),
            'php_timezone' => date_default_timezone_get(),
        ];
    }

    private function getGitCommit(): ?string
    {
        $result = Process::path(base_path())
            ->timeout(5)
            ->run(['git', 'rev-parse', 'HEAD']);

        if (! $result->successful()) {
            return null;
        }

        $commit = trim($result->output());

        if (! preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/', $commit)) {
            return null;
        }

        return $commit;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildInventoryPolicyMetadata(): array
    {
        return [
            'allowed_tables' => config('timestamp-correction.allowed_tables'),
            'allowed_columns' => config('timestamp-correction.allowed_columns'),
            'excluded_tables' => config('timestamp-correction.excluded_tables'),
            'excluded_columns' => config('timestamp-correction.excluded_columns'),
            'chunk_size' => config('timestamp-correction.chunk_size'),
        ];
    }

    /**
     * @return list<string>
     */
    private function buildReportLimitations(): array
    {
        return [
            __('Historische tijdzones worden niet automatisch als bewezen beschouwd.'),
            __('Mogelijke tijdcorrecties vormen op zichzelf geen historisch bewijs.'),
            __('Onafhankelijke historische bewijsverificatie is nog niet beschikbaar.'),
            __('Uitgesloten tabellen en kolommen worden niet op recordniveau geïnventariseerd.'),
            __('De inventarisatie wijzigt geen historische databasegegevens.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildChronologyMetadata(): array
    {
        return [
            'status' => 'not_performed',
            'checked_records' => null,
            'inconsistent_records' => null,
            'reason' => __('De automatische chronologiecontrole is nog niet geïmplementeerd.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $inventoryResult
     * @return array<string, mixed>
     */
    private function buildSummary(
        string $reportIdentifier,
        ?string $sourceTimezone,
        CarbonImmutable $startedAt,
        CarbonImmutable $completedAt,
        array $inventoryResult,
    ): array {
        return [
            'schema_version' => $this->getReportSchemaVersion(),
            'report_uuid' => $reportIdentifier,
            'status' => 'complete',
            'timing' => $this->buildTimingMetadata(
                $startedAt,
                $completedAt,
            ),
            'application' => $this->buildApplicationMetadata(),
            'git_commit' => $this->getGitCommit(),
            'database' => $inventoryResult['database_metadata'],
            'source_timezone' => $sourceTimezone,
            'inventory_policy' => $this->buildInventoryPolicyMetadata(),
            'inventory_count' => $inventoryResult['inventory_count'],
            'classification_counts' => $inventoryResult['classification_counts'],
            'chronology' => $this->buildChronologyMetadata(),
            'limitations' => $this->buildReportLimitations(),
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function writeSummaryFile(
        string $temporaryPath,
        array $summary,
    ): void {
        $content = $this->encodeJson($summary, true)."\n";

        $handle = $this->openSecureFile(
            $temporaryPath.'/'.self::SUMMARY_FILENAME,
        );

        try {
            $this->writeFileContent($handle, $content);
        } catch (\Throwable $exception) {
            @fclose($handle);

            throw $exception;
        }

        $this->finalizeFile($handle);
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return list<string>
     */
    private function buildReportHeader(array $summary): array
    {
        return [
            __('RAPPORT HISTORISCHE TIJDCORRECTIES'),
            str_repeat('=', 60),
            '',
            __('Rapport-ID: :identifier', [
                'identifier' => $summary['report_uuid'],
            ]),
            __('Schemaversie: :version', [
                'version' => $summary['schema_version'],
            ]),
            __('Rapporttype: Proefuitvoering'),
            __('Gestart (UTC): :started', [
                'started' => $summary['timing']['started_at'],
            ]),
            __('Voltooid (UTC): :completed', [
                'completed' => $summary['timing']['completed_at'],
            ]),
            __('Duur (ms): :duration', [
                'duration' => $summary['timing']['duration_ms'],
            ]),
            '',
            __('Tijdens deze inventarisatie zijn geen historische databasegegevens gewijzigd.'),
            '',
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return list<string>
     */
    private function buildReportEnvironment(array $summary): array
    {
        return [
            __('OMGEVINGSGEGEVENS'),
            str_repeat('-', 60),
            __('Laravel-versie: :version', [
                'version' => $summary['application']['laravel_version'],
            ]),
            __('PHP-versie: :version', [
                'version' => $summary['application']['php_version'],
            ]),
            __('Git-commit: :commit', [
                'commit' => $summary['git_commit'] ?? __('Onbekend'),
            ]),
            __('Applicatietijdzone: :timezone', [
                'timezone' => $summary['application']['application_timezone'],
            ]),
            __('PHP-tijdzone: :timezone', [
                'timezone' => $summary['application']['php_timezone'],
            ]),
            __('Databaseverbinding: :connection', [
                'connection' => $summary['database']['connection_name'],
            ]),
            __('Database: :database', [
                'database' => $summary['database']['database_name'],
            ]),
            __('Databaseversie: :version', [
                'version' => $summary['database']['database_version'],
            ]),
            __('Databasesessietijdzone: :timezone', [
                'timezone' => $summary['database']['database_session_timezone'],
            ]),
            __('Historische brontijdzone: :timezone', [
                'timezone' => $summary['source_timezone'] ?? __('Niet opgegeven'),
            ]),
            '',
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return list<string>
     */
    private function buildReportInventoryResults(array $summary): array
    {
        $lines = [
            __('INVENTARISATIERESULTATEN'),
            str_repeat('-', 60),
            __('Geïnventariseerde tabellen: :count', [
                'count' => $summary['database']['table_count'],
            ]),
            __('Geïnventariseerde tijdstempels: :count', [
                'count' => $summary['inventory_count'],
            ]),
            '',
            __('Classificaties:'),
        ];

        foreach (TimestampCorrectionClassification::cases() as $classification) {
            $lines[] = sprintf(
                '  %-25s %d',
                $this->getClassificationLabel($classification).':',
                $summary['classification_counts'][$classification->value],
            );
        }

        $lines[] = '';

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return list<string>
     */
    private function buildReportInventoryPolicy(array $summary): array
    {
        $policy = $summary['inventory_policy'];

        $lines = [
            __('INVENTARISATIEBELEID'),
            str_repeat('-', 60),
            __('Toegestane tabelcategorieën:'),
        ];

        foreach ($policy['allowed_tables'] as $category => $tables) {
            $tableCount = count($tables);

            $lines[] = '  '.$category.': '.$tableCount.' '.
                ($tableCount === 1 ? __('tabel') : __('tabellen'));
        }

        $lines[] = '';
        $lines[] = __('Toegestane kolommen:').' '.implode(', ', $policy['allowed_columns']);
        $lines[] = __('Uitgesloten tabellen:');

        foreach ($policy['excluded_tables'] as $table) {
            $lines[] = '  - '.$table;
        }

        $lines[] = '';
        $lines[] = __('Uitgesloten kolommen:');

        foreach ($policy['excluded_columns'] as $table => $columns) {
            foreach ($columns as $column) {
                $lines[] = '  - '.$table.'.'.$column;
            }
        }

        $lines[] = '';
        $lines[] = __('Verwerkingsgrootte per batch:').' '.$policy['chunk_size'];
        $lines[] = '';

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return list<string>
     */
    private function buildReportLimitationsSection(array $summary): array
    {
        $lines = [
            __('CHRONOLOGIECONTROLE'),
            str_repeat('-', 60),
            __('Status: Niet uitgevoerd'),
            $summary['chronology']['reason'],
            '',
            __('BEPERKINGEN VAN HET ONDERZOEK'),
            str_repeat('-', 60),
        ];

        foreach ($summary['limitations'] as $limitation) {
            $lines[] = '- '.$limitation;
        }

        $lines[] = '';

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return list<string>
     */
    private function buildReportConclusion(array $summary): array
    {
        $correctionCount = $summary['classification_counts'][
            TimestampCorrectionClassification::CorrectionRequired->value
        ];

        return [
            __('CONCLUSIE'),
            str_repeat('-', 60),
            $correctionCount === 0
                ? __('Er zijn geen bewezen noodzakelijke tijdcorrecties vastgesteld.')
                : __('Aantal bewezen noodzakelijke tijdcorrecties: :count', [
                    'count' => $correctionCount,
                ]),
            '',
            __('Onzekere en dubbelzinnige tijdstempels komen niet in aanmerking voor automatische correctie.'),
            __('Eventuele correcties vereisen een afzonderlijke goedkeuring en uitvoering.'),
            '',
            __('EINDE RAPPORT'),
            str_repeat('=', 60),
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function buildReportContent(array $summary): string
    {
        $lines = array_merge(
            $this->buildReportHeader($summary),
            $this->buildReportEnvironment($summary),
            $this->buildReportInventoryResults($summary),
            $this->buildReportInventoryPolicy($summary),
            $this->buildReportLimitationsSection($summary),
            $this->buildReportConclusion($summary),
        );

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function writeReportFile(
        string $temporaryPath,
        array $summary,
    ): void {
        $content = $this->buildReportContent($summary);

        $handle = $this->openSecureFile(
            $temporaryPath.'/'.self::REPORT_FILENAME,
        );

        try {
            $this->writeFileContent($handle, $content);
        } catch (\Throwable $exception) {
            @fclose($handle);

            throw $exception;
        }

        $this->finalizeFile($handle);
    }

    /**
     * @return array{size_bytes: int, sha256: string}
     */
    private function calculateFileMetadata(string $path): array
    {
        return $this->fileService->calculateFileMetadata($path);
    }

    /**
     * @return array{
     *     algorithm: string,
     *     files: array<string, array{size_bytes: int, sha256: string}>
     * }
     */
    private function buildIntegrityMetadata(string $temporaryPath): array
    {
        return [
            'algorithm' => self::HASH_ALGORITHM,
            'files' => [
                self::INVENTORY_FILENAME => $this->calculateFileMetadata(
                    $temporaryPath.'/'.self::INVENTORY_FILENAME,
                ),
                self::REPORT_FILENAME => $this->calculateFileMetadata(
                    $temporaryPath.'/'.self::REPORT_FILENAME,
                ),
            ],
        ];
    }

    /**
     * @param  array<array-key, mixed>  $expectedMetadata
     */
    private function verifyFileIntegrity(
        string $path,
        array $expectedMetadata,
    ): void {
        $this->fileService->verifyFileIntegrity($path, $expectedMetadata);
    }

    /**
     * @param  array<array-key, mixed>  $integrity
     */
    private function verifyReportIntegrity(
        string $temporaryPath,
        array $integrity,
    ): void {
        if (($integrity['algorithm'] ?? null) !== self::HASH_ALGORITHM) {
            throw new \RuntimeException(
                __('Ongeldig algoritme voor de rapportintegriteit.'),
            );
        }

        $files = $integrity['files'] ?? null;

        if (
            ! is_array($files)
            || count($files) !== 2
            || ! isset(
                $files[self::INVENTORY_FILENAME],
                $files[self::REPORT_FILENAME],
            )
        ) {
            throw new \RuntimeException(
                __('Onvolledige of ongeldige bestandslijst.'),
            );
        }

        foreach ([self::INVENTORY_FILENAME, self::REPORT_FILENAME] as $filename) {
            if (! is_array($files[$filename])) {
                throw new \RuntimeException(
                    __('Ongeldige integriteitsmetadata voor: :filename', [
                        'filename' => $filename,
                    ]),
                );
            }

            $this->verifyFileIntegrity(
                $temporaryPath.'/'.$filename,
                $files[$filename],
            );
        }
    }

    private function calculateSummaryHash(string $temporaryPath): string
    {
        $metadata = $this->calculateFileMetadata(
            $temporaryPath.'/'.self::SUMMARY_FILENAME,
        );

        return $metadata['sha256'];
    }

    private function verifySummaryHash(
        string $temporaryPath,
        string $expectedHash,
    ): void {
        if (preg_match('/\A[a-f0-9]{64}\z/', $expectedHash) !== 1) {
            throw new \RuntimeException(
                __('Ongeldige verwachte SHA256-hash van de samenvatting.'),
            );
        }

        $actualHash = $this->calculateSummaryHash($temporaryPath);

        if (! hash_equals($expectedHash, $actualHash)) {
            throw new \RuntimeException(
                __('De SHA256-hash van de samenvatting komt niet overeen.'),
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function verifyCompleteReportIntegrity(
        string $temporaryPath,
        string $expectedHash,
        string $reportIdentifier,
    ): array {
        $this->verifySummaryHash($temporaryPath, $expectedHash);

        $content = @file_get_contents(
            $temporaryPath.'/'.self::SUMMARY_FILENAME,
        );

        if ($content === false) {
            throw new \RuntimeException(
                __('De JSON-samenvatting kon niet worden gelezen.'),
            );
        }

        $summary = json_decode(
            $content,
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        if (
            ! is_array($summary)
            || ($summary['schema_version'] ?? null) !== $this->getReportSchemaVersion()
            || ($summary['report_uuid'] ?? null) !== $reportIdentifier
            || ($summary['status'] ?? null) !== 'complete'
            || ! is_array($summary['integrity'] ?? null)
        ) {
            throw new \RuntimeException(
                __('De JSON-samenvatting is ongeldig of onvolledig.'),
            );
        }

        if (! hash_equals(
            $expectedHash,
            hash(self::HASH_ALGORITHM, $content),
        )) {
            throw new \RuntimeException(
                __('De JSON-samenvatting is tijdens het lezen gewijzigd.'),
            );
        }

        $this->verifyReportIntegrity(
            $temporaryPath,
            $summary['integrity'],
        );

        return $summary;
    }

    private function publishReport(
        string $temporaryPath,
        string $reportIdentifier,
    ): string {
        if (! Str::isUuid($reportIdentifier)) {
            throw new \RuntimeException(
                __('Ongeldige rapportidentificatie.'),
            );
        }

        $storagePath = $this->prepareDryRunStorage();

        $expectedTemporaryPath = $storagePath.'/'.$reportIdentifier.'.partial';
        $finalPath = $storagePath.'/'.$reportIdentifier;

        if ($temporaryPath !== $expectedTemporaryPath) {
            throw new \RuntimeException(
                __('Ongeldig tijdelijk rapportagepad.'),
            );
        }

        $this->ensurePathHasNoSymlinks($temporaryPath);
        $this->ensureSecureDirectoryPermissions($temporaryPath);
        $this->ensurePathHasNoSymlinks($finalPath);

        clearstatcache(true, $finalPath);

        if (file_exists($finalPath) || is_link($finalPath)) {
            throw new \RuntimeException(
                __('Het definitieve rapport bestaat al.'),
            );
        }

        if (! @rename($temporaryPath, $finalPath)) {
            throw new \RuntimeException(
                __('Het rapport kon niet worden gepubliceerd.'),
            );
        }

        return $finalPath;
    }

    private function ensureCompleteReportFiles(string $temporaryPath): void
    {
        $this->ensurePathHasNoSymlinks($temporaryPath);
        $this->ensureSecureDirectoryPermissions($temporaryPath);

        $files = @scandir($temporaryPath);

        if ($files === false) {
            throw new \RuntimeException(
                __('De rapportagemap kon niet worden gelezen.'),
            );
        }

        $actualFiles = array_values(
            array_diff($files, ['.', '..']),
        );

        $expectedFiles = [
            self::INVENTORY_FILENAME,
            self::SUMMARY_FILENAME,
            self::REPORT_FILENAME,
        ];

        sort($actualFiles);
        sort($expectedFiles);

        if ($actualFiles !== $expectedFiles) {
            throw new \RuntimeException(
                __('De rapportagemap bevat ontbrekende of onverwachte bestanden.'),
            );
        }

        foreach ($expectedFiles as $filename) {
            $this->ensureSecureFilePermissions(
                $temporaryPath.'/'.$filename,
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function validatePublishedReport(
        string $reportIdentifier,
        string $expectedHash,
    ): array {
        if (! Str::isUuid($reportIdentifier)) {
            throw new \RuntimeException(
                __('Ongeldige rapportidentificatie.'),
            );
        }

        $reportPath = $this->getStoragePath()
            .'/dry-runs/'.$reportIdentifier;

        $this->ensurePathHasNoSymlinks($reportPath);

        $this->ensureCompleteReportFiles($reportPath);

        return $this->verifyCompleteReportIntegrity(
            $reportPath,
            $expectedHash,
            $reportIdentifier,
        );
    }

    /**
     * @param  array<array-key, mixed>  $record
     */
    public function validateInventoryRecord(
        array $record,
        string $reportIdentifier,
    ): TimestampCorrectionProposal {
        $expectedKeys = [
            'schema_version',
            'report_uuid',
            'connection_name',
            'database_name',
            'table_name',
            'record_key',
            'column_name',
            'identity_hash',
            'original_utc',
            'original_unix_timestamp',
            'classification',
            'source_timezone',
            'historical_local_time',
            'historical_offset_seconds',
            'proposed_utc',
            'proposed_unix_timestamp',
            'difference_seconds',
            'is_ambiguous',
            'reason',
            'evidence',
            'proposal_sha256',
        ];

        $actualKeys = array_keys($record);

        sort($expectedKeys);
        sort($actualKeys);

        if ($actualKeys !== $expectedKeys) {
            throw new \RuntimeException(
                __('Het inventarisatierecord bevat ontbrekende of onverwachte velden.'),
            );
        }

        if (
            $record['schema_version'] !== $this->getReportSchemaVersion()
            || $record['report_uuid'] !== $reportIdentifier
        ) {
            throw new \RuntimeException(
                __('Het inventarisatierecord behoort niet tot het verwachte rapport.'),
            );
        }

        foreach ([
            'connection_name',
            'database_name',
            'table_name',
            'column_name',
            'identity_hash',
            'classification',
            'reason',
        ] as $field) {
            if (! is_string($record[$field])) {
                throw new \RuntimeException(
                    __('Ongeldig tekstveld: :field', [
                        'field' => $field,
                    ]),
                );
            }
        }

        foreach ([
            'original_utc',
            'source_timezone',
            'historical_local_time',
            'proposed_utc',
            'proposal_sha256',
        ] as $field) {
            if (
                $record[$field] !== null
                && ! is_string($record[$field])
            ) {
                throw new \RuntimeException(
                    __('Ongeldig optioneel tekstveld: :field', [
                        'field' => $field,
                    ]),
                );
            }
        }

        foreach ([
            'original_unix_timestamp',
            'historical_offset_seconds',
            'proposed_unix_timestamp',
            'difference_seconds',
        ] as $field) {
            if (
                $record[$field] !== null
                && ! is_int($record[$field])
            ) {
                throw new \RuntimeException(
                    __('Ongeldig numeriek veld: :field', [
                        'field' => $field,
                    ]),
                );
            }
        }

        if (
            ! is_array($record['record_key'])
            || ! is_array($record['evidence'])
            || ! is_bool($record['is_ambiguous'])
        ) {
            throw new \RuntimeException(
                __('Ongeldige recordsleutel, bewijsstructuur of ambiguïteitsmarkering.'),
            );
        }

        $classification = TimestampCorrectionClassification::tryFrom(
            $record['classification'],
        );

        if ($classification === null) {
            throw new \RuntimeException(
                __('Onbekende correctieclassificatie.'),
            );
        }

        $item = new TimestampInventoryItem(
            connectionName: $record['connection_name'],
            databaseName: $record['database_name'],
            tableName: $record['table_name'],
            recordKey: $record['record_key'],
            columnName: $record['column_name'],
            originalUtc: $record['original_utc'],
            originalUnixTimestamp: $record['original_unix_timestamp'],
        );

        $proposal = new TimestampCorrectionProposal(
            inventoryItem: $item,
            classification: $classification,
            sourceTimezone: $record['source_timezone'],
            historicalLocalTime: $record['historical_local_time'],
            historicalOffsetSeconds: $record['historical_offset_seconds'],
            proposedUtc: $record['proposed_utc'],
            proposedUnixTimestamp: $record['proposed_unix_timestamp'],
            differenceSeconds: $record['difference_seconds'],
            isAmbiguous: $record['is_ambiguous'],
            reason: $record['reason'],
            evidence: $record['evidence'],
        );

        if (! hash_equals(
            $this->calculateIdentityHash($item),
            $record['identity_hash'],
        )) {
            throw new \RuntimeException(
                __('De identiteitshash van het inventarisatierecord komt niet overeen.'),
            );
        }

        $expectedProposalHash = $this->calculateProposalHash($proposal);

        if ($expectedProposalHash === null) {
            if ($record['proposal_sha256'] !== null) {
                throw new \RuntimeException(
                    __('Een niet-corrigeerbaar record mag geen voorstelhash bevatten.'),
                );
            }
        } elseif (
            $record['proposal_sha256'] === null
            || ! hash_equals(
                $expectedProposalHash,
                $record['proposal_sha256'],
            )
        ) {
            throw new \RuntimeException(
                __('De SHA256-hash van het correctievoorstel komt niet overeen.'),
            );
        }

        return $proposal;
    }

    /**
     * @return array<string, mixed>
     */
    public function readPublishedInventory(
        string $reportIdentifier,
        string $expectedHash,
        \Closure $processRecord,
    ): array {
        $summary = $this->validatePublishedReport(
            $reportIdentifier,
            $expectedHash,
        );

        $path = $this->getStoragePath()
            .'/dry-runs/'.$reportIdentifier
            .'/'.self::INVENTORY_FILENAME;

        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new \RuntimeException(
                __('Het gepubliceerde inventarisatiebestand kon niet worden geopend.'),
            );
        }

        $hashContext = hash_init(self::HASH_ALGORITHM);
        $counts = $this->initializeClassificationCounts();
        $recordCount = 0;
        $byteCount = 0;

        try {
            while (($line = fgets($handle)) !== false) {
                hash_update($hashContext, $line);

                $byteCount += strlen($line);
                $recordCount++;

                $record = json_decode(
                    $line,
                    true,
                    512,
                    JSON_THROW_ON_ERROR,
                );

                if (! is_array($record)) {
                    throw new \RuntimeException(
                        __('Ongeldig inventarisatierecord op regel :line', [
                            'line' => $recordCount,
                        ]),
                    );
                }

                $proposal = $this->validateInventoryRecord(
                    $record,
                    $reportIdentifier,
                );

                $counts[$proposal->classification->value]++;

                $processRecord($record, $proposal);
            }

            if (! feof($handle)) {
                throw new \RuntimeException(
                    __('Het inventarisatiebestand kon niet volledig worden gelezen.'),
                );
            }

            $actualHash = hash_final($hashContext);

            $metadata = $summary['integrity']['files'][self::INVENTORY_FILENAME];

            if (
                $byteCount !== $metadata['size_bytes']
                || ! hash_equals($metadata['sha256'], $actualHash)
            ) {
                throw new \RuntimeException(
                    __('Het inventarisatiebestand is tijdens het lezen gewijzigd.'),
                );
            }

            if ($recordCount !== $summary['inventory_count']) {
                throw new \RuntimeException(
                    __('Het aantal inventarisatierecords komt niet overeen.'),
                );
            }

            if ($counts !== $summary['classification_counts']) {
                throw new \RuntimeException(
                    __('De classificatietellingen komen niet overeen.'),
                );
            }
        } finally {
            fclose($handle);
        }

        $this->validatePublishedReport(
            $reportIdentifier,
            $expectedHash,
        );

        return $summary;
    }

    /**
     * @return array{
     *     report_identifier: string,
     *     report_sha256: string,
     *     report_path: string,
     *     inventory_count: int,
     *     classification_counts: array<string, int>
     * }
     */
    public function generateReport(
        string $connectionName,
        ?string $sourceTimezone = null,
    ): array {
        $startedAt = $this->getCurrentUtcTime();
        $reportIdentifier = $this->generateReportIdentifier();

        $temporaryPath = $this->createTemporaryReportDirectory(
            $reportIdentifier,
        );

        try {
            $inventoryResult = $this->generateInventoryFile(
                $temporaryPath,
                $reportIdentifier,
                $connectionName,
                $sourceTimezone,
            );

            $summary = $this->buildSummary(
                $reportIdentifier,
                $sourceTimezone,
                $startedAt,
                $this->getCurrentUtcTime(),
                $inventoryResult,
            );

            $this->writeReportFile($temporaryPath, $summary);

            $summary['integrity'] = $this->buildIntegrityMetadata(
                $temporaryPath,
            );

            $this->writeSummaryFile($temporaryPath, $summary);

            $reportHash = $this->calculateSummaryHash($temporaryPath);

            $this->ensureCompleteReportFiles($temporaryPath);

            $this->verifyCompleteReportIntegrity(
                $temporaryPath,
                $reportHash,
                $reportIdentifier,
            );

            $finalPath = $this->publishReport(
                $temporaryPath,
                $reportIdentifier,
            );

            return [
                'report_identifier' => $reportIdentifier,
                'report_sha256' => $reportHash,
                'report_path' => $finalPath,
                'inventory_count' => $summary['inventory_count'],
                'classification_counts' => $summary['classification_counts'],
            ];
        } catch (\Throwable $exception) {
            throw new \RuntimeException(
                __('Rapportgeneratie mislukt voor rapport :identifier. Een eventueel tijdelijk rapport blijft behouden.', [
                    'identifier' => $reportIdentifier,
                ]),

                0,
                $exception,
            );
        }
    }
}
