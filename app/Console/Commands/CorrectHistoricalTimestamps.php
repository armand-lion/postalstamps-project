<?php

namespace App\Console\Commands;

use App\Enums\TimestampCorrectionBatchStatus;
use App\Enums\TimestampCorrectionClassification;
use App\Models\TimestampCorrectionBatch;
use App\Services\TimestampCorrectionApprovalService;
use App\Services\TimestampCorrectionCancellationService;
use App\Services\TimestampCorrectionExecutionService;
use App\Services\TimestampCorrectionRecoveryService;
use App\Services\TimestampCorrectionRegistrationService;
use App\Services\TimestampCorrectionReportService;
use App\Services\TimestampCorrectionReversionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

#[Signature('timestamps:correct
    {action=dry-run : De uit te voeren actie}
    {--connection= : De databaseverbinding}
    {--source-timezone= : De historische brontijdzone}
    {--report= : De UUID van het inventarisatierapport}
    {--report-sha256= : De SHA256-hash van het inventarisatierapport}
    {--batch= : De UUID van de correctiebatch}
    {--operator= : De verantwoordelijke uitvoerder}
    {--backup= : De UUID van de back-up}
    {--backup-sha256= : De SHA256-hash van de back-up}
    {--notes= : Aanvullende opmerkingen of motivatie}
')]
#[Description('Inventariseer, registreer, corrigeer en herstel historische timestamps op gecontroleerde wijze.')]
class CorrectHistoricalTimestamps extends Command
{
    private const ACTION_OPTIONS = [
        'dry-run' => [
            'connection',
            'source-timezone',
        ],
        'register' => [
            'connection',
            'report',
            'report-sha256',
            'operator',
        ],
        'approve' => [
            'connection',
            'batch',
            'operator',
            'notes',
        ],
        'cancel' => [
            'connection',
            'batch',
            'operator',
            'notes',
        ],
        'execute' => [
            'connection',
            'batch',
            'operator',
            'backup',
            'backup-sha256',
            'notes',
        ],
        'revert' => [
            'connection',
            'batch',
            'operator',
            'backup',
            'backup-sha256',
            'notes',
        ],
        'recover' => [
            'connection',
            'batch',
            'operator',
            'notes',
        ],
        'status' => [
            'connection',
            'batch',
        ],
    ];

    private const REQUIRED_OPTIONS = [
        'dry-run' => [],
        'register' => [
            'report',
            'report-sha256',
            'operator',
        ],
        'approve' => [
            'batch',
            'operator',
        ],
        'cancel' => [
            'batch',
            'operator',
            'notes',
        ],
        'execute' => [
            'batch',
            'operator',
            'backup',
            'backup-sha256',
        ],
        'revert' => [
            'batch',
            'operator',
            'backup',
            'backup-sha256',
            'notes',
        ],
        'recover' => [
            'batch',
            'operator',
            'notes',
        ],
        'status' => [
            'batch',
        ],
    ];

    private const READ_ONLY_ACTIONS = [
        'dry-run',
        'status',
    ];

    private const UUID_OPTIONS = [
        'report',
        'batch',
        'backup',
    ];

    private const HASH_OPTIONS = [
        'report-sha256',
        'backup-sha256',
    ];

    /**
     * @return array<string, string|null>
     */
    private function validateOptions(string $action): array
    {
        if (! array_key_exists($action, self::ACTION_OPTIONS)) {
            throw new InvalidArgumentException(
                "Onbekende actie: {$action}. Toegestane acties: "
                .implode(', ', array_keys(self::ACTION_OPTIONS)).'.'
            );
        }

        $optionNames = array_unique(
            array_merge(...array_values(self::ACTION_OPTIONS)),
        );

        $options = [
            'connection' => null,
            'source-timezone' => null,
            'report' => null,
            'report-sha256' => null,
            'batch' => null,
            'operator' => null,
            'backup' => null,
            'backup-sha256' => null,
            'notes' => null,
        ];

        foreach ($optionNames as $name) {
            $value = $this->option($name);

            if (
                $value === null
                && $this->input->hasParameterOption('--'.$name, true)
            ) {
                throw new InvalidArgumentException(
                    "Optie --{$name} vereist een waarde."
                );
            }

            if ($value !== null) {
                if (! in_array(
                    $name,
                    self::ACTION_OPTIONS[$action],
                    true,
                )) {
                    throw new InvalidArgumentException(
                        "Optie --{$name} is niet toegestaan bij actie {$action}."
                    );
                }

                if (! is_string($value) || trim($value) === '') {
                    throw new InvalidArgumentException(
                        "Optie --{$name} mag niet leeg zijn."
                    );
                }

                $value = trim($value);
            }

            $options[$name] = $value;
        }

        foreach (self::REQUIRED_OPTIONS[$action] as $name) {
            if ($options[$name] === null) {
                throw new InvalidArgumentException(
                    "Optie --{$name} is verplicht bij actie {$action}."
                );
            }
        }

        foreach (self::UUID_OPTIONS as $name) {
            if (
                $options[$name] !== null
                && ! Str::isUuid($options[$name])
            ) {
                throw new InvalidArgumentException(
                    "Optie --{$name} bevat geen geldige UUID."
                );
            }
        }

        foreach (self::HASH_OPTIONS as $name) {
            if (
                $options[$name] !== null
                && preg_match(
                    '/\A[a-f0-9]{64}\z/',
                    $options[$name],
                ) !== 1
            ) {
                throw new InvalidArgumentException(
                    "Optie --{$name} bevat geen geldige SHA256-hash."
                );
            }
        }

        if (
            $options['operator'] !== null
            && mb_strlen($options['operator']) > 255
        ) {
            throw new InvalidArgumentException(
                'De operator mag maximaal 255 tekens bevatten.'
            );
        }

        $maximumNotesLength = $action === 'recover' ? 9500 : 10000;

        if (
            $options['notes'] !== null
            && mb_strlen($options['notes']) > $maximumNotesLength
        ) {
            throw new InvalidArgumentException(
                "De opmerkingen mogen maximaal {$maximumNotesLength} tekens bevatten."
            );
        }

        $connectionName = $options['connection']
            ?? config('database.default');

        $connections = config('database.connections', []);

        if (
            ! is_string($connectionName)
            || ! array_key_exists($connectionName, $connections)
        ) {
            throw new InvalidArgumentException(
                'De opgegeven databaseverbinding bestaat niet.'
            );
        }

        $options['connection'] = $connectionName;

        if (
            $options['source-timezone'] !== null
            && ! in_array(
                $options['source-timezone'],
                timezone_identifiers_list(),
                true,
            )
        ) {
            throw new InvalidArgumentException(
                'De opgegeven historische brontijdzone is ongeldig.'
            );
        }

        if (
            ! in_array($action, self::READ_ONLY_ACTIONS, true)
            && ! $this->input->isInteractive()
        ) {
            throw new InvalidArgumentException(
                'Deze actie vereist een interactieve bevestiging.'
            );
        }

        return $options;
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function executeDryRun(array $options): int
    {
        $this->info('Historische timestamps inventariseren');

        $this->line("Databaseverbinding: {$options['connection']}");

        $this->line(
            'Historische brontijdzone: '
            .($options['source-timezone'] ?? 'Niet opgegeven')
        );

        $this->comment(
            'Deze inventarisatie wijzigt geen databasegegevens.'
        );

        $this->newLine();

        $result = app(TimestampCorrectionReportService::class)
            ->generateReport(
                $options['connection'],
                $options['source-timezone'],
            );

        $this->info('Inventarisatie succesvol afgerond.');

        $this->newLine();

        $this->table(
            ['Onderdeel', 'Resultaat'],
            [
                ['Rapport-UUID', $result['report_identifier']],
                ['SHA256', $result['report_sha256']],
                ['Rapportlocatie', $result['report_path']],
                ['Geïnventariseerde timestamps', $result['inventory_count']],
            ],
        );

        $classificationLabels = [
            'correction_required' => 'Correctie noodzakelijk',
            'already_correct' => 'Reeds correct',
            'uncertain' => 'Onzeker',
            'ambiguous' => 'Dubbelzinnig',
            'excluded' => 'Uitgesloten',
            'empty' => 'Leeg',
        ];

        $rows = [];

        foreach ($classificationLabels as $classification => $label) {
            $rows[] = [
                $label,
                $result['classification_counts'][$classification] ?? 0,
            ];
        }

        $this->newLine();

        $this->table(
            ['Classificatie', 'Aantal'],
            $rows,
        );

        $this->newLine();

        if (
            ($result['classification_counts']['correction_required'] ?? 0) === 0
        ) {
            $this->info(
                'Er zijn geen bewezen noodzakelijke correcties gevonden.'
            );
        } else {
            $this->warn(
                'Correctievoorstellen moeten afzonderlijk worden geregistreerd en goedgekeurd.'
            );
        }

        $this->comment(
            'Er zijn geen timestampcorrecties uitgevoerd.'
        );

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string|null>  $options
     * @return array<string, array<string, mixed>>
     */
    private function collectCorrectionProposals(array $options): array
    {
        $proposals = [];

        $summary = app(TimestampCorrectionReportService::class)
            ->readPublishedInventory(
                $options['report'],
                $options['report-sha256'],
                function (array $record, $proposal) use (&$proposals): void {
                    if (
                        $proposal->classification
                        !== TimestampCorrectionClassification::CorrectionRequired
                    ) {
                        return;
                    }

                    $identityHash = $record['identity_hash'];

                    if (isset($proposals[$identityHash])) {
                        throw new RuntimeException(
                            'Het rapport bevat een dubbele correctie-identiteit.'
                        );
                    }

                    $proposals[$identityHash] = $record;
                },
            );

        if (
            $summary['database']['connection_name']
            !== $options['connection']
        ) {
            throw new RuntimeException(
                'De databaseverbinding komt niet overeen met het rapport.'
            );
        }

        return $proposals;
    }

    private function resolveTableCategory(string $table): string
    {
        foreach (
            config('timestamp-correction.allowed_tables', []) as $category => $tables
        ) {
            if (in_array($table, $tables, true)) {
                return $category;
            }
        }

        throw new RuntimeException(
            "Tabel {$table} behoort niet tot een toegestane categorie."
        );
    }

    /**
     * @param  array<string, array<string, mixed>>  $proposals
     */
    private function displayCorrectionProposals(array $proposals): void
    {
        $rows = [];

        foreach ($proposals as $proposal) {
            $rows[] = [
                $proposal['table_name'],
                $proposal['record_key']['id'],
                $proposal['column_name'],
                $proposal['original_utc'],
                $proposal['proposed_utc'],
                $proposal['difference_seconds'],
            ];
        }

        $this->table(
            [
                'Tabel',
                'Record-ID',
                'Kolom',
                'Oorspronkelijk UTC',
                'Voorgesteld UTC',
                'Verschil (sec.)',
            ],
            $rows,
        );
    }

    /**
     * @param  array<string, array<string, mixed>>  $proposals
     * @return array<string, array<string, mixed>>
     */
    private function selectCorrectionProposals(array $proposals): array
    {
        if ($proposals === []) {
            return [];
        }

        $method = $this->choice(
            'Hoe wil je correctievoorstellen selecteren?',
            [
                'Annuleren',
                'Individueel',
                'Per record',
                'Per tabel',
                'Per categorie',
                'Alles',
            ],
            0,
        );

        if ($method === 'Annuleren') {
            return [];
        }

        if ($method === 'Alles') {
            return $proposals;
        }

        $groups = [];

        foreach ($proposals as $identityHash => $proposal) {
            $table = $proposal['table_name'];
            $recordId = $proposal['record_key']['id'];
            $column = $proposal['column_name'];

            $label = match ($method) {
                'Individueel' => sprintf(
                    '%s | ID %s | %s | %s -> %s',
                    $table,
                    $recordId,
                    $column,
                    $proposal['original_utc'],
                    $proposal['proposed_utc'],
                ),
                'Per record' => "{$table} | ID {$recordId}",
                'Per tabel' => $table,
                'Per categorie' => $this->resolveTableCategory($table),
                default => throw new RuntimeException(
                    'Onbekende selectiemethode.'
                ),
            };

            $groups[$label][] = $identityHash;
        }

        ksort($groups);

        $choices = [];
        $choiceGroups = [];

        foreach ($groups as $label => $hashes) {
            $choice = $label.' ('.count($hashes).' voorstellen)';

            $choices[] = $choice;
            $choiceGroups[$choice] = $hashes;
        }

        $selectedChoices = $this->choice(
            'Selecteer een of meerdere opties (komma-gescheiden)',
            $choices,
            null,
            null,
            true,
        );

        $selected = [];

        foreach ((array) $selectedChoices as $choice) {
            if (! isset($choiceGroups[$choice])) {
                throw new RuntimeException(
                    'De selectie bevat een onbekende optie.'
                );
            }

            foreach ($choiceGroups[$choice] as $identityHash) {
                $selected[$identityHash] = $proposals[$identityHash];
            }
        }

        return $selected;
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function executeRegistration(array $options): int
    {
        $this->info('Historische timestampcorrecties registreren');

        $this->line("Databaseverbinding: {$options['connection']}");
        $this->line("Rapport-UUID: {$options['report']}");
        $this->line("Rapport-SHA256: {$options['report-sha256']}");
        $this->line("Verantwoordelijke: {$options['operator']}");

        $this->newLine();

        $proposals = $this->collectCorrectionProposals($options);

        $this->info('Rapportintegriteit succesvol gecontroleerd.');

        if ($proposals === []) {
            $this->info(
                'Er zijn geen bewezen noodzakelijke correctievoorstellen.'
            );

            $this->comment(
                'Er is geen correctiebatch aangemaakt.'
            );

            return self::SUCCESS;
        }

        $this->line(
            'Beschikbare correctievoorstellen: '.count($proposals)
        );

        $this->newLine();

        $selected = $this->selectCorrectionProposals($proposals);

        if ($selected === []) {
            $this->comment('Registratie geannuleerd.');

            return self::SUCCESS;
        }

        $this->newLine();

        $this->info('Geselecteerde correctievoorstellen');

        $this->displayCorrectionProposals($selected);

        $this->line(
            'Aantal geselecteerde voorstellen: '.count($selected)
        );

        $this->warn(
            'De voorstellen worden geregistreerd, maar nog niet uitgevoerd.'
        );

        if (! $this->confirm(
            'Wil je deze correctievoorstellen registreren?',
            false,
        )) {
            $this->comment('Registratie geannuleerd.');

            return self::SUCCESS;
        }

        $result = app(TimestampCorrectionRegistrationService::class)
            ->register(
                $options['connection'],
                $options['report'],
                $options['report-sha256'],
                $options['operator'],
                array_keys($selected),
            );

        $this->newLine();

        $this->info('Correctievoorstellen succesvol geregistreerd.');

        $this->table(
            ['Onderdeel', 'Resultaat'],
            [
                ['Batch-UUID', $result['batch_uuid']],
                ['Status', $result['status']],
                ['Geregistreerde voorstellen', $result['registered_count']],
            ],
        );

        $this->comment(
            'De correctiebatch moet nog afzonderlijk worden goedgekeurd.'
        );

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function findCorrectionBatch(array $options): TimestampCorrectionBatch
    {
        $connection = DB::connection($options['connection']);

        $batch = TimestampCorrectionBatch::on($options['connection'])
            ->where('uuid', $options['batch'])
            ->first();

        if ($batch === null) {
            throw new RuntimeException(
                'De opgegeven correctiebatch is niet gevonden.'
            );
        }

        if (
            $batch->connection_name !== $options['connection']
            || $batch->database_name !== $connection->getDatabaseName()
        ) {
            throw new RuntimeException(
                'De correctiebatch behoort tot een andere databaseomgeving.'
            );
        }

        return $batch;
    }

    private function displayBatchInformation(
        TimestampCorrectionBatch $batch,
    ): void {
        $this->table(
            ['Onderdeel', 'Resultaat'],
            [
                ['Batch-UUID', $batch->uuid],
                ['Databaseverbinding', $batch->connection_name],
                ['Database', $batch->database_name],
                ['Status', $batch->status->value],
                ['Rapport-UUID', $batch->report_identifier],
                ['Geregistreerd', $batch->selected_count],
                ['Goedgekeurd', $batch->approved_count],
                ['Overgeslagen', $batch->skipped_count],
                ['Uitgevoerd', $batch->applied_count],
                ['Hersteld', $batch->reverted_count],
            ],
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function collectRegisteredProposals(
        TimestampCorrectionBatch $batch,
    ): array {
        $options = [
            'connection' => $batch->connection_name,
            'report' => $batch->report_identifier,
            'report-sha256' => $batch->report_sha256,
        ];

        $proposals = $this->collectCorrectionProposals($options);

        $logs = $batch->logs()
            ->orderBy('id')
            ->get();

        if ($logs->count() !== $batch->selected_count) {
            throw new RuntimeException(
                'Het aantal geregistreerde correctievoorstellen is inconsistent.'
            );
        }

        $registered = [];

        foreach ($logs as $log) {
            $identityHash = $log->identity_hash;

            if (
                ! isset($proposals[$identityHash])
                || isset($registered[$identityHash])
            ) {
                throw new RuntimeException(
                    'Een geregistreerd correctievoorstel ontbreekt of komt dubbel voor.'
                );
            }

            if ($log->status->value !== 'pending') {
                throw new RuntimeException(
                    'Een geregistreerd correctievoorstel heeft een ongeldige status.'
                );
            }

            if (
                $log->proposal_sha256
                !== $proposals[$identityHash]['proposal_sha256']
            ) {
                throw new RuntimeException(
                    'De geregistreerde voorstelhash wijkt af van het rapport.'
                );
            }

            $registered[$identityHash] = $proposals[$identityHash];
        }

        return $registered;
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function executeApproval(array $options): int
    {
        $this->info('Historische timestampcorrecties goedkeuren');

        $batch = $this->findCorrectionBatch($options);

        if ($batch->status !== TimestampCorrectionBatchStatus::Pending) {
            throw new RuntimeException(
                'Alleen geregistreerde correctiebatches mogen worden goedgekeurd.'
            );
        }

        $this->displayBatchInformation($batch);

        $this->line("Verantwoordelijke: {$options['operator']}");
        $this->line('Opmerkingen: '.($options['notes'] ?? 'Geen'));

        $this->newLine();

        $proposals = $this->collectRegisteredProposals($batch);

        if ($proposals === []) {
            throw new RuntimeException(
                'De correctiebatch bevat geen geregistreerde voorstellen.'
            );
        }

        $selected = $this->selectCorrectionProposals($proposals);

        if ($selected === []) {
            $this->comment('Goedkeuring geannuleerd.');

            return self::SUCCESS;
        }

        $this->newLine();

        $this->info('Goed te keuren correctievoorstellen');

        $this->displayCorrectionProposals($selected);

        $skipped = array_diff_key($proposals, $selected);

        if ($skipped !== []) {
            $this->newLine();

            $this->warn('Over te slaan correctievoorstellen');

            $this->displayCorrectionProposals($skipped);
        }

        $this->line(
            'Goed te keuren voorstellen: '.count($selected)
        );

        $this->line(
            'Over te slaan voorstellen: '.count($skipped)
        );

        $this->warn(
            'Niet-geselecteerde voorstellen worden definitief overgeslagen binnen deze batch.'
        );

        if (! $this->confirm(
            'Wil je deze correctievoorstellen goedkeuren?',
            false,
        )) {
            $this->comment('Goedkeuring geannuleerd.');

            return self::SUCCESS;
        }

        $result = app(TimestampCorrectionApprovalService::class)
            ->approve(
                $options['connection'],
                $batch->uuid,
                $options['operator'],
                array_keys($selected),
                $options['notes'],
            );

        $this->newLine();

        $this->info('Correctiebatch succesvol goedgekeurd.');

        $this->table(
            ['Onderdeel', 'Resultaat'],
            [
                ['Batch-UUID', $result['batch_uuid']],
                ['Status', $result['status']],
                ['Goedgekeurd', $result['approved_count']],
                ['Overgeslagen', $result['skipped_count']],
                ['Goedkeuringshash', $result['approval_sha256']],
                ['Documentlocatie', $result['approval_path']],
            ],
        );

        $this->comment(
            'Er zijn nog geen timestampcorrecties uitgevoerd.'
        );

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function executeCancellation(array $options): int
    {
        $this->info('Correctiebatch annuleren');

        $batch = $this->findCorrectionBatch($options);

        if (! in_array(
            $batch->status,
            [
                TimestampCorrectionBatchStatus::Pending,
                TimestampCorrectionBatchStatus::Approved,
            ],
            true,
        )) {
            throw new RuntimeException(
                'Alleen geregistreerde of goedgekeurde correctiebatches mogen worden geannuleerd.'
            );
        }

        $this->displayBatchInformation($batch);

        $this->line("Verantwoordelijke: {$options['operator']}");
        $this->line("Reden: {$options['notes']}");

        $this->newLine();

        $this->warn(
            'Een geannuleerde correctiebatch kan niet opnieuw worden geactiveerd.'
        );

        if (! $this->confirm(
            'Wil je deze correctiebatch definitief annuleren?',
            false,
        )) {
            $this->comment('Annulering afgebroken.');

            return self::SUCCESS;
        }

        $result = app(TimestampCorrectionCancellationService::class)
            ->cancel(
                $options['connection'],
                $batch->uuid,
                $options['operator'],
                $options['notes'],
            );

        $this->newLine();

        $this->info('Correctiebatch succesvol geannuleerd.');

        $this->table(
            ['Onderdeel', 'Resultaat'],
            [
                ['Batch-UUID', $result['batch_uuid']],
                ['Vorige status', $result['previous_status']],
                ['Huidige status', $result['status']],
                ['Geannuleerd door', $result['cancelled_by']],
                ['Geannuleerd op (UTC)', $result['cancelled_at']],
                ['Annuleringshash', $result['cancellation_sha256']],
                ['Documentlocatie', $result['cancellation_path']],
            ],
        );

        $this->comment(
            'Er zijn geen historische timestamps gewijzigd.'
        );

        return self::SUCCESS;
    }

    private function confirmCriticalAction(
        TimestampCorrectionBatch $batch,
        string $question,
    ): bool {
        $this->newLine();

        if (! $this->confirm($question, false)) {
            return false;
        }

        $confirmation = $this->ask(
            'Voer ter bevestiging de volledige batch-UUID in'
        );

        if ($confirmation !== $batch->uuid) {
            $this->warn(
                'De ingevoerde batch-UUID komt niet overeen.'
            );

            return false;
        }

        return true;
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function displayBackupInformation(array $options): void
    {
        $this->table(
            ['Onderdeel', 'Resultaat'],
            [
                ['Back-up-UUID', $options['backup']],
                ['Back-up-SHA256', $options['backup-sha256']],
                ['Verantwoordelijke', $options['operator']],
                ['Opmerkingen', $options['notes'] ?? 'Geen'],
            ],
        );
    }

    private function displayCriticalActionWarning(): void
    {
        $this->warn(
            'Deze actie wijzigt daadwerkelijk historische timestamps.'
        );

        $this->warn(
            'Alle andere processen die naar de database schrijven moeten zijn gestopt.'
        );

        $this->warn(
            'Een actuele back-up met succesvolle herstelverificatie is verplicht.'
        );

        $this->warn(
            'Bij een onzeker transactieresultaat mag deze actie niet opnieuw worden uitgevoerd.'
        );
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function executeCorrection(array $options): int
    {
        $this->info('Historische timestampcorrecties uitvoeren');

        $batch = $this->findCorrectionBatch($options);

        if ($batch->status !== TimestampCorrectionBatchStatus::Approved) {
            throw new RuntimeException(
                'Alleen goedgekeurde correctiebatches mogen worden uitgevoerd.'
            );
        }

        $this->displayBatchInformation($batch);

        $this->displayBackupInformation($options);

        $this->displayCriticalActionWarning();

        if (! $this->confirmCriticalAction(
            $batch,
            'Zijn alle andere schrijfprocessen gestopt en wil je deze correcties uitvoeren?',
        )) {
            $this->comment('Uitvoering geannuleerd.');

            return self::SUCCESS;
        }

        $result = app(TimestampCorrectionExecutionService::class)
            ->execute(
                $options['connection'],
                $batch->uuid,
                $options['operator'],
                $options['backup'],
                $options['backup-sha256'],
                $options['notes'],
            );

        $this->newLine();

        $this->info('Timestampcorrecties succesvol uitgevoerd.');

        $this->table(
            ['Onderdeel', 'Resultaat'],
            [
                ['Batch-UUID', $result['batch_uuid']],
                ['Status', $result['status']],
                ['Uitgevoerde correcties', $result['applied_count']],
                ['Overgeslagen', $result['skipped_count']],
                ['Gewijzigde tabellen', $result['corrected_table_count']],
                ['Gewijzigde records', $result['corrected_record_count']],
                ['Gewijzigde timestamps', $result['corrected_timestamp_count']],
                ['Geverifieerde timestamps', $result['verified_timestamp_count']],
                ['Chronologiecontroles', $result['chronology']['check_count']],
                ['Voltooid op (UTC)', $result['execution_completed_at']],
            ],
        );

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function executeReversion(array $options): int
    {
        $this->info('Uitgevoerde timestampcorrecties herstellen');

        $batch = $this->findCorrectionBatch($options);

        if ($batch->status !== TimestampCorrectionBatchStatus::Applied) {
            throw new RuntimeException(
                'Alleen uitgevoerde correctiebatches mogen worden hersteld.'
            );
        }

        $this->displayBatchInformation($batch);

        $this->displayBackupInformation($options);

        $this->displayCriticalActionWarning();

        $this->warn(
            'Voor herstel is een nieuwe, afzonderlijke back-up verplicht.'
        );

        $this->warn(
            'Alle uitgevoerde correcties binnen deze batch worden teruggedraaid.'
        );

        if (! $this->confirmCriticalAction(
            $batch,
            'Zijn alle andere schrijfprocessen gestopt en wil je deze correcties herstellen?',
        )) {
            $this->comment('Herstel geannuleerd.');

            return self::SUCCESS;
        }

        $result = app(TimestampCorrectionReversionService::class)
            ->revert(
                $options['connection'],
                $batch->uuid,
                $options['operator'],
                $options['backup'],
                $options['backup-sha256'],
                $options['notes'],
            );

        $this->newLine();

        $this->info('Timestampcorrecties succesvol hersteld.');

        $this->table(
            ['Onderdeel', 'Resultaat'],
            [
                ['Batch-UUID', $result['batch_uuid']],
                ['Herstelpoging-UUID', $result['attempt_uuid']],
                ['Batchstatus', $result['status']],
                ['Herstelstatus', $result['attempt_status']],
                ['Oorspronkelijk uitgevoerd', $result['applied_count']],
                ['Herstelde correcties', $result['reverted_count']],
                ['Overgeslagen', $result['skipped_count']],
                ['Herstelde tabellen', $result['reverted_table_count']],
                ['Herstelde records', $result['reverted_record_count']],
                ['Herstelde timestamps', $result['reverted_timestamp_count']],
                ['Geverifieerde timestamps', $result['verified_timestamp_count']],
                ['Chronologiecontroles', $result['chronology']['check_count']],
                ['Hersteld op (UTC)', $result['reverted_at']],
                ['Herstelrapport-SHA256', $result['report_sha256']],
                ['Rapportlocatie', $result['report_path']],
            ],
        );

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function executeRecovery(array $options): int
    {
        $batch = $this->findCorrectionBatch($options);

        $this->displayBatchInformation($batch);

        if (! in_array(
            $batch->status,
            [
                TimestampCorrectionBatchStatus::Executing,
                TimestampCorrectionBatchStatus::Reverting,
                TimestampCorrectionBatchStatus::Approved,
                TimestampCorrectionBatchStatus::Cancelled,
                TimestampCorrectionBatchStatus::Reverted,
            ],
            true,
        )) {
            $this->error(
                'Voor deze batchstatus is geen herstelprocedure beschikbaar.'
            );

            return self::FAILURE;
        }

        $this->newLine();

        $this->warn(
            'Deze herstelcontrole voert geen historische timestampcorrecties uit.'
        );

        $this->warn(
            'Zorg dat alle andere schrijvende processen zijn gestopt.'
        );

        $this->line(
            'Verantwoordelijke: '.$options['operator']
        );

        $this->line(
            'Toelichting: '.$options['notes']
        );

        if (! $this->confirmCriticalAction(
            $batch,
            'Wil je deze herstelcontrole uitvoeren?',
        )) {
            $this->info('De herstelcontrole is geannuleerd.');

            return self::SUCCESS;
        }

        $result = app(TimestampCorrectionRecoveryService::class)
            ->recover(
                $options['connection'],
                $batch->uuid,
                $options['operator'],
                $options['notes'],
            );

        $message = match ($result['recovery_action']) {
            'execution_failure_registered' => 'De onderbroken correctie is als mislukt geregistreerd.',
            'reversion_failure_registered' => 'De onderbroken herstelpoging is als mislukt geregistreerd.',
            'approval_documents_published' => 'De goedkeuringsdocumenten zijn gepubliceerd.',
            'cancellation_documents_published' => 'De annuleringsdocumenten zijn gepubliceerd.',
            'reversion_documents_published' => 'De hersteldocumenten zijn gepubliceerd.',
            'approval_documents_already_valid' => 'De goedkeuringsdocumenten zijn al geldig.',
            'cancellation_documents_already_valid' => 'De annuleringsdocumenten zijn al geldig.',
            'reversion_documents_already_valid' => 'De hersteldocumenten zijn al geldig.',
            default => 'De herstelcontrole is voltooid.',
        };

        $this->newLine();
        $this->info($message);

        $rows = [
            ['Batch UUID', $result['batch_uuid']],
            ['Batchstatus', $result['status']],
            ['Verantwoordelijke', $result['recovery_operator']],
            ['Toelichting', $result['recovery_notes']],
        ];

        foreach ([
            'attempt_uuid' => 'Herstelpoging UUID',
            'attempt_status' => 'Status herstelpoging',
            'verified_timestamp_count' => 'Geverifieerde timestamps',
            'document_sha256' => 'Document SHA256',
            'document_path' => 'Documentlocatie',
        ] as $key => $label) {
            if (isset($result[$key])) {
                $rows[] = [$label, $result[$key]];
            }
        }

        $this->table(['Onderdeel', 'Resultaat'], $rows);

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function executeStatus(array $options): int
    {
        $batch = $this->findCorrectionBatch($options);

        $this->info('Status historische timestampcorrecties');

        $this->displayBatchInformation($batch);

        $this->newLine();
        $this->info('Databaseomgeving');

        $this->table(
            ['Onderdeel', 'Resultaat'],
            [
                ['Databaseversie', $batch->database_version],
                ['Applicatietijdzone', $batch->application_timezone],
                ['Databasesessietijdzone', $batch->database_session_timezone],
                ['Historische tijdzone', $batch->source_timezone ?? '-'],
                ['Git-commit', $batch->git_commit ?? '-'],
                ['Rapportschemaversie', $batch->schema_version],
                ['Geïnventariseerd', $batch->inventory_count],
            ],
        );

        $this->newLine();
        $this->info('Registratie en levenscyclus');

        $this->table(
            ['Onderdeel', 'Resultaat'],
            [
                ['Inventarisatie (UTC)', $batch->inventory_at->format('Y-m-d H:i:s')],
                ['Geregistreerd door', $batch->created_by ?? '-'],
                ['Geregistreerd op (UTC)', $batch->created_at?->format('Y-m-d H:i:s') ?? '-'],
                ['Goedgekeurd door', $batch->approved_by ?? '-'],
                ['Goedgekeurd op (UTC)', $batch->approved_at?->format('Y-m-d H:i:s') ?? '-'],
                ['Goedkeuringsopmerkingen', $batch->approval_notes ?? '-'],
                ['Uitgevoerd door', $batch->executed_by ?? '-'],
                ['Uitvoering gestart (UTC)', $batch->execution_started_at?->format('Y-m-d H:i:s') ?? '-'],
                ['Uitvoering voltooid (UTC)', $batch->execution_completed_at?->format('Y-m-d H:i:s') ?? '-'],
                ['Uitvoeringsopmerkingen', $batch->execution_notes ?? '-'],
                ['Mislukt op (UTC)', $batch->failed_at?->format('Y-m-d H:i:s') ?? '-'],
                ['Foutreden', $batch->failure_reason ?? '-'],
                ['Geannuleerd door', $batch->cancelled_by ?? '-'],
                ['Geannuleerd op (UTC)', $batch->cancelled_at?->format('Y-m-d H:i:s') ?? '-'],
                ['Annuleringsreden', $batch->cancellation_reason ?? '-'],
                ['Hersteld door', $batch->reverted_by ?? '-'],
                ['Hersteld op (UTC)', $batch->reverted_at?->format('Y-m-d H:i:s') ?? '-'],
                ['Herstelopmerkingen', $batch->reversion_notes ?? '-'],
            ],
        );

        $this->newLine();
        $this->info('Rapporten, documenten en backups');

        $this->table(
            ['Onderdeel', 'Resultaat'],
            [
                ['Rapport-UUID', $batch->report_identifier],
                ['Rapport SHA256', $batch->report_sha256],
                ['Goedkeuring SHA256', $batch->approval_sha256 ?? '-'],
                ['Annulering SHA256', $batch->cancellation_sha256 ?? '-'],
                ['Uitvoeringsbackup-UUID', $batch->backup_identifier ?? '-'],
                ['Uitvoeringsbackup SHA256', $batch->backup_sha256 ?? '-'],
                ['Herstelrapport SHA256', $batch->reversion_sha256 ?? '-'],
            ],
        );

        $this->newLine();
        $this->info('Correctielogs per status');

        $logCounts = $batch->logs()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->get()
            ->mapWithKeys(
                fn ($log) => [
                    $log->status->value => (int) $log->getAttribute('total'),
                ],
            );

        $this->table(
            ['Status', 'Aantal'],
            [
                ['Geregistreerd', $logCounts->get('pending', 0)],
                ['Goedgekeurd', $logCounts->get('approved', 0)],
                ['Overgeslagen', $logCounts->get('skipped', 0)],
                ['Uitgevoerd', $logCounts->get('applied', 0)],
                ['Mislukt', $logCounts->get('failed', 0)],
                ['Hersteld', $logCounts->get('reverted', 0)],
            ],
        );

        if ($logCounts->sum() !== $batch->selected_count) {
            $this->warn(
                'Het aantal correctielogs wijkt af van het geregistreerde aantal.'
            );
        }

        $this->newLine();
        $this->info('Herstelpogingen');

        $attempts = $batch->reversionAttempts()
            ->orderBy('id')
            ->get();

        if ($attempts->isEmpty()) {
            $this->line('Er zijn geen herstelpogingen geregistreerd.');
        }

        foreach ($attempts as $attempt) {
            $this->table(
                ['Onderdeel', 'Resultaat'],
                [
                    ['Herstelpoging-UUID', $attempt->uuid],
                    ['Status', $attempt->status->value],
                    ['Uitgevoerd door', $attempt->executed_by ?? '-'],
                    ['Gestart (UTC)', $attempt->started_at?->format('Y-m-d H:i:s') ?? '-'],
                    ['Voltooid (UTC)', $attempt->completed_at?->format('Y-m-d H:i:s') ?? '-'],
                    ['Mislukt (UTC)', $attempt->failed_at?->format('Y-m-d H:i:s') ?? '-'],
                    ['Foutreden', $attempt->failure_reason ?? '-'],
                    ['Backup-UUID', $attempt->backup_identifier ?? '-'],
                    ['Backup SHA256', $attempt->backup_sha256 ?? '-'],
                    ['Herstelrapport SHA256', $attempt->report_sha256 ?? '-'],
                ],
            );
        }

        $this->newLine();
        $this->info('Vervolgactie');

        $message = match ($batch->status) {
            TimestampCorrectionBatchStatus::Pending => 'De batch wacht op goedkeuring of annulering.',

            TimestampCorrectionBatchStatus::Approved => 'De batch is goedgekeurd. Controleer de vereiste documenten en backup voordat je de correctie uitvoert.',

            TimestampCorrectionBatchStatus::Executing => 'De uitvoering is als actief geregistreerd. Gebruik recover uitsluitend wanneer de uitvoering daadwerkelijk is onderbroken.',

            TimestampCorrectionBatchStatus::Applied => 'De correctie is uitgevoerd. Een eventuele terugdraaioperatie vereist een nieuwe geverifieerde backup.',

            TimestampCorrectionBatchStatus::Reverting => 'De herstelpoging is als actief geregistreerd. Gebruik recover uitsluitend wanneer de herstelpoging daadwerkelijk is onderbroken.',

            TimestampCorrectionBatchStatus::Failed => 'De correctie is als mislukt geregistreerd. Onderzoek de foutreden voordat je verdere acties onderneemt.',

            TimestampCorrectionBatchStatus::Cancelled => 'De batch is definitief geannuleerd. Bij een onderbroken documentpublicatie kan recover worden gebruikt.',

            TimestampCorrectionBatchStatus::Reverted => 'De correctie is teruggedraaid. Bij een onderbroken documentpublicatie kan recover worden gebruikt.',
        };

        if (in_array(
            $batch->status,
            [
                TimestampCorrectionBatchStatus::Executing,
                TimestampCorrectionBatchStatus::Reverting,
                TimestampCorrectionBatchStatus::Failed,
            ],
            true,
        )) {
            $this->warn($message);
        } else {
            $this->line($message);
        }

        $this->newLine();

        $this->line(
            'Deze statusweergave controleert uitsluitend de opgeslagen registratie. De integriteit van externe documenten, backups en historische timestampwaarden is hiermee niet geverifieerd.'
        );

        return self::SUCCESS;
    }

    public function handle(): int
    {
        try {
            $action = $this->argument('action');

            if (! is_string($action)) {
                throw new InvalidArgumentException(
                    'De opgegeven actie is ongeldig.'
                );
            }

            $options = $this->validateOptions($action);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }

        try {
            return match ($action) {
                'dry-run' => $this->executeDryRun($options),
                'register' => $this->executeRegistration($options),
                'approve' => $this->executeApproval($options),
                'cancel' => $this->executeCancellation($options),
                'execute' => $this->executeCorrection($options),
                'revert' => $this->executeReversion($options),
                'recover' => $this->executeRecovery($options),
                'status' => $this->executeStatus($options),
                default => $this->executeUnavailableAction($action),
            };
        } catch (Throwable $exception) {
            report($exception);

            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function executeUnavailableAction(string $action): int
    {
        $this->warn(
            "De actie {$action} is nog niet gekoppeld aan de uitvoerende service."
        );

        return self::FAILURE;
    }
}
