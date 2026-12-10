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
                __('Onbekende actie: :action. Toegestane acties: :actions.', [
                    'action' => $action,
                    'actions' => implode(', ', array_keys(self::ACTION_OPTIONS)),
                ])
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
                    __('Optie --:name vereist een waarde.', [
                        'name' => $name,
                    ])
                );
            }

            if ($value !== null) {
                if (! in_array(
                    $name,
                    self::ACTION_OPTIONS[$action],
                    true,
                )) {
                    throw new InvalidArgumentException(
                        __('Optie --:name is niet toegestaan bij actie :action.', [
                            'name' => $name,
                            'action' => $action,
                        ])
                    );
                }

                if (! is_string($value) || trim($value) === '') {
                    throw new InvalidArgumentException(
                        __('Optie --:name mag niet leeg zijn.', [
                            'name' => $name,
                        ])
                    );
                }

                $value = trim($value);
            }

            $options[$name] = $value;
        }

        foreach (self::REQUIRED_OPTIONS[$action] as $name) {
            if ($options[$name] === null) {
                throw new InvalidArgumentException(
                    __('Optie --:name is verplicht bij actie :action.', [
                        'name' => $name,
                        'action' => $action,
                    ])
                );
            }
        }

        foreach (self::UUID_OPTIONS as $name) {
            if (
                $options[$name] !== null
                && ! Str::isUuid($options[$name])
            ) {
                throw new InvalidArgumentException(
                    __('Optie --:name bevat geen geldige UUID.', [
                        'name' => $name,
                    ])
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
                    __('Optie --:name bevat geen geldige SHA256-hash.', [
                        'name' => $name,
                    ])
                );
            }
        }

        if (
            $options['operator'] !== null
            && mb_strlen($options['operator']) > 255
        ) {
            throw new InvalidArgumentException(
                __('De operator mag maximaal 255 tekens bevatten.')
            );
        }

        $maximumNotesLength = $action === 'recover' ? 9500 : 10000;

        if (
            $options['notes'] !== null
            && mb_strlen($options['notes']) > $maximumNotesLength
        ) {
            throw new InvalidArgumentException(
                __('De opmerkingen mogen maximaal :maximum tekens bevatten.', [
                    'maximum' => $maximumNotesLength,
                ])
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
                __('De opgegeven databaseverbinding bestaat niet.')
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
                __('De opgegeven historische brontijdzone is ongeldig.')
            );
        }

        if (
            ! in_array($action, self::READ_ONLY_ACTIONS, true)
            && ! $this->input->isInteractive()
        ) {
            throw new InvalidArgumentException(
                __('Deze actie vereist een interactieve bevestiging.')
            );
        }

        return $options;
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function executeDryRun(array $options): int
    {
        $this->info(__('Historische timestamps inventariseren'));

        $this->line(__('Databaseverbinding: :connection', [
            'connection' => $options['connection'],
        ]));

        $this->line(__('Historische brontijdzone: :timezone', [
            'timezone' => $options['source-timezone'] ?? __('Niet opgegeven'),
        ]));

        $this->comment(
            __('Deze inventarisatie wijzigt geen databasegegevens.')
        );

        $this->newLine();

        $result = app(TimestampCorrectionReportService::class)
            ->generateReport(
                $options['connection'],
                $options['source-timezone'],
            );

        $this->info(__('Inventarisatie succesvol afgerond.'));

        $this->newLine();

        $this->table(
            [
                __('Onderdeel'),
                __('Resultaat'),
            ],
            [
                [__('Rapport-UUID'), $result['report_identifier']],
                [__('SHA256'), $result['report_sha256']],
                [__('Rapportlocatie'), $result['report_path']],
                [__('Geïnventariseerde timestamps'), $result['inventory_count']],
            ],
        );

        $classificationLabels = [
            'correction_required' => __('Correctie noodzakelijk'),
            'already_correct' => __('Reeds correct'),
            'uncertain' => __('Onzeker'),
            'ambiguous' => __('Dubbelzinnig'),
            'excluded' => __('Uitgesloten'),
            'empty' => __('Leeg'),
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
            [
                __('Classificatie'),
                __('Aantal'),
            ],
            $rows,
        );

        $this->newLine();

        if (
            ($result['classification_counts']['correction_required'] ?? 0) === 0
        ) {
            $this->info(
                __('Er zijn geen bewezen noodzakelijke correcties gevonden.')
            );
        } else {
            $this->warn(
                __('Correctievoorstellen moeten afzonderlijk worden geregistreerd en goedgekeurd.')
            );
        }

        $this->comment(
            __('Er zijn geen timestampcorrecties uitgevoerd.')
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
                            __('Het rapport bevat een dubbele correctie-identiteit.')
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
                __('De databaseverbinding komt niet overeen met het rapport.')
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
            __('Tabel :table behoort niet tot een toegestane categorie.', [
                'table' => $table,
            ])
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
                __('Tabel'),
                __('Record-ID'),
                __('Kolom'),
                __('Oorspronkelijk UTC'),
                __('Voorgesteld UTC'),
                __('Verschil (sec.)'),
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
            __('Hoe wil je correctievoorstellen selecteren?'),
            [
                __('Annuleren'),
                __('Individueel'),
                __('Per record'),
                __('Per tabel'),
                __('Per categorie'),
                __('Alles'),
            ],
            0,
        );

        if ($method === __('Annuleren')) {
            return [];
        }

        if ($method === __('Alles')) {
            return $proposals;
        }

        $groups = [];

        foreach ($proposals as $identityHash => $proposal) {
            $table = $proposal['table_name'];
            $recordId = $proposal['record_key']['id'];
            $column = $proposal['column_name'];

            $label = match ($method) {
                __('Individueel') => __(
                    ':table | ID :record_id | :column | :original -> :proposed',
                    [
                        'table' => $table,
                        'record_id' => $recordId,
                        'column' => $column,
                        'original' => $proposal['original_utc'],
                        'proposed' => $proposal['proposed_utc'],
                    ]
                ),
                __('Per record') => __(
                    ':table | ID :record_id',
                    [
                        'table' => $table,
                        'record_id' => $recordId,
                    ]
                ),
                __('Per tabel') => $table,
                __('Per categorie') => $this->resolveTableCategory($table),
                default => throw new RuntimeException(
                    __('Onbekende selectiemethode.')
                ),
            };

            $groups[$label][] = $identityHash;
        }

        ksort($groups);

        $choices = [];
        $choiceGroups = [];

        foreach ($groups as $label => $hashes) {
            $choice = __(':label (:count voorstellen)', [
                'label' => $label,
                'count' => count($hashes),
            ]);

            $choices[] = $choice;
            $choiceGroups[$choice] = $hashes;
        }

        $selectedChoices = $this->choice(
            __('Selecteer een of meerdere opties (komma-gescheiden)'),
            $choices,
            null,
            null,
            true,
        );

        $selected = [];

        foreach ((array) $selectedChoices as $choice) {
            if (! isset($choiceGroups[$choice])) {
                throw new RuntimeException(
                    __('De selectie bevat een onbekende optie.')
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
        $this->info(__('Historische timestampcorrecties registreren'));

        $this->line(__('Databaseverbinding: :connection', [
            'connection' => $options['connection'],
        ]));

        $this->line(__('Rapport-UUID: :report', [
            'report' => $options['report'],
        ]));

        $this->line(__('Rapport-SHA256: :hash', [
            'hash' => $options['report-sha256'],
        ]));

        $this->line(__('Verantwoordelijke: :operator', [
            'operator' => $options['operator'],
        ]));

        $this->newLine();

        $proposals = $this->collectCorrectionProposals($options);

        $this->info(__('Rapportintegriteit succesvol gecontroleerd.'));

        if ($proposals === []) {
            $this->info(
                __('Er zijn geen bewezen noodzakelijke correctievoorstellen.')
            );

            $this->comment(
                __('Er is geen correctiebatch aangemaakt.')
            );

            return self::SUCCESS;
        }

        $this->line(__('Beschikbare correctievoorstellen: :count', [
            'count' => count($proposals),
        ]));

        $this->newLine();

        $selected = $this->selectCorrectionProposals($proposals);

        if ($selected === []) {
            $this->comment(__('Registratie geannuleerd.'));

            return self::SUCCESS;
        }

        $this->newLine();

        $this->info(__('Geselecteerde correctievoorstellen'));

        $this->displayCorrectionProposals($selected);

        $this->line(__('Aantal geselecteerde voorstellen: :count', [
            'count' => count($selected),
        ]));

        $this->warn(
            __('De voorstellen worden geregistreerd, maar nog niet uitgevoerd.')
        );

        if (! $this->confirm(
            __('Wil je deze correctievoorstellen registreren?'),
            false,
        )) {
            $this->comment(__('Registratie geannuleerd.'));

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

        $this->info(__('Correctievoorstellen succesvol geregistreerd.'));

        $this->table(
            [
                __('Onderdeel'),
                __('Resultaat'),
            ],
            [
                [__('Batch-UUID'), $result['batch_uuid']],
                [__('Status'), __($result['status'])],
                [__('Geregistreerde voorstellen'), $result['registered_count']],
            ],
        );

        $this->comment(
            __('De correctiebatch moet nog afzonderlijk worden goedgekeurd.')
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
                __('De opgegeven correctiebatch is niet gevonden.')
            );
        }

        if (
            $batch->connection_name !== $options['connection']
            || $batch->database_name !== $connection->getDatabaseName()
        ) {
            throw new RuntimeException(
                __('De correctiebatch behoort tot een andere databaseomgeving.')
            );
        }

        return $batch;
    }

    private function displayBatchInformation(
        TimestampCorrectionBatch $batch,
    ): void {
        $this->table(
            [
                __('Onderdeel'),
                __('Resultaat'),
            ],
            [
                [__('Batch-UUID'), $batch->uuid],
                [__('Databaseverbinding'), $batch->connection_name],
                [__('Database'), $batch->database_name],
                [__('Status'), __($batch->status->value)],
                [__('Rapport-UUID'), $batch->report_identifier],
                [__('Geregistreerd'), $batch->selected_count],
                [__('Goedgekeurd'), $batch->approved_count],
                [__('Overgeslagen'), $batch->skipped_count],
                [__('Uitgevoerd'), $batch->applied_count],
                [__('Hersteld'), $batch->reverted_count],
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
                __('Het aantal geregistreerde correctievoorstellen is inconsistent.')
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
                    __('Een geregistreerd correctievoorstel ontbreekt of komt dubbel voor.')
                );
            }

            if ($log->status->value !== 'pending') {
                throw new RuntimeException(
                    __('Een geregistreerd correctievoorstel heeft een ongeldige status.')
                );
            }

            if (
                $log->proposal_sha256
                !== $proposals[$identityHash]['proposal_sha256']
            ) {
                throw new RuntimeException(
                    __('De geregistreerde voorstelhash wijkt af van het rapport.')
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
        $this->info(__('Historische timestampcorrecties goedkeuren'));

        $batch = $this->findCorrectionBatch($options);

        if ($batch->status !== TimestampCorrectionBatchStatus::Pending) {
            throw new RuntimeException(
                __('Alleen geregistreerde correctiebatches mogen worden goedgekeurd.')
            );
        }

        $this->displayBatchInformation($batch);

        $this->line(__('Verantwoordelijke: :operator', [
            'operator' => $options['operator'],
        ]));

        $this->line(__('Opmerkingen: :notes', [
            'notes' => $options['notes'] ?? __('Geen'),
        ]));

        $this->newLine();

        $proposals = $this->collectRegisteredProposals($batch);

        if ($proposals === []) {
            throw new RuntimeException(
                __('De correctiebatch bevat geen geregistreerde voorstellen.')
            );
        }

        $selected = $this->selectCorrectionProposals($proposals);

        if ($selected === []) {
            $this->comment(__('Goedkeuring geannuleerd.'));

            return self::SUCCESS;
        }

        $this->newLine();

        $this->info(__('Goed te keuren correctievoorstellen'));

        $this->displayCorrectionProposals($selected);

        $skipped = array_diff_key($proposals, $selected);

        if ($skipped !== []) {
            $this->newLine();

            $this->warn(__('Over te slaan correctievoorstellen'));

            $this->displayCorrectionProposals($skipped);
        }

        $this->line(__('Goed te keuren voorstellen: :count', [
            'count' => count($selected),
        ]));

        $this->line(__('Over te slaan voorstellen: :count', [
            'count' => count($skipped),
        ]));

        $this->warn(
            __('Niet-geselecteerde voorstellen worden definitief overgeslagen binnen deze batch.')
        );

        if (! $this->confirm(
            __('Wil je deze correctievoorstellen goedkeuren?'),
            false,
        )) {
            $this->comment(__('Goedkeuring geannuleerd.'));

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

        $this->info(__('Correctiebatch succesvol goedgekeurd.'));

        $this->table(
            [
                __('Onderdeel'),
                __('Resultaat'),
            ],
            [
                [__('Batch-UUID'), $result['batch_uuid']],
                [__('Status'), __($result['status'])],
                [__('Goedgekeurd'), $result['approved_count']],
                [__('Overgeslagen'), $result['skipped_count']],
                [__('Goedkeuringshash'), $result['approval_sha256']],
                [__('Documentlocatie'), $result['approval_path']],
            ],
        );

        $this->comment(
            __('Er zijn nog geen timestampcorrecties uitgevoerd.')
        );

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function executeCancellation(array $options): int
    {
        $this->info(__('Correctiebatch annuleren'));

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
                __('Alleen geregistreerde of goedgekeurde correctiebatches mogen worden geannuleerd.')
            );
        }

        $this->displayBatchInformation($batch);

        $this->line(__('Verantwoordelijke: :operator', [
            'operator' => $options['operator'],
        ]));

        $this->line(__('Reden: :notes', [
            'notes' => $options['notes'],
        ]));

        $this->newLine();

        $this->warn(
            __('Een geannuleerde correctiebatch kan niet opnieuw worden geactiveerd.')
        );

        if (! $this->confirm(
            __('Wil je deze correctiebatch definitief annuleren?'),
            false,
        )) {
            $this->comment(__('Annulering afgebroken.'));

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

        $this->info(__('Correctiebatch succesvol geannuleerd.'));

        $this->table(
            [
                __('Onderdeel'),
                __('Resultaat'),
            ],
            [
                [__('Batch-UUID'), $result['batch_uuid']],
                [__('Vorige status'), __($result['previous_status'])],
                [__('Huidige status'), __($result['status'])],
                [__('Geannuleerd door'), $result['cancelled_by']],
                [__('Geannuleerd op (UTC)'), $result['cancelled_at']],
                [__('Annuleringshash'), $result['cancellation_sha256']],
                [__('Documentlocatie'), $result['cancellation_path']],
            ],
        );

        $this->comment(
            __('Er zijn geen historische timestamps gewijzigd.')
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
            __('Voer ter bevestiging de volledige batch-UUID in')
        );

        if ($confirmation !== $batch->uuid) {
            $this->warn(
                __('De ingevoerde batch-UUID komt niet overeen.')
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
            [
                __('Onderdeel'),
                __('Resultaat'),
            ],
            [
                [__('Back-up-UUID'), $options['backup']],
                [__('Back-up-SHA256'), $options['backup-sha256']],
                [__('Verantwoordelijke'), $options['operator']],
                [__('Opmerkingen'), $options['notes'] ?? __('Geen')],
            ],
        );
    }

    private function displayCriticalActionWarning(): void
    {
        $this->warn(
            __('Deze actie wijzigt daadwerkelijk historische timestamps.')
        );

        $this->warn(
            __('Alle andere processen die naar de database schrijven moeten zijn gestopt.')
        );

        $this->warn(
            __('Een actuele back-up met succesvolle herstelverificatie is verplicht.')
        );

        $this->warn(
            __('Bij een onzeker transactieresultaat mag deze actie niet opnieuw worden uitgevoerd.')
        );
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function executeCorrection(array $options): int
    {
        $this->info(__('Historische timestampcorrecties uitvoeren'));

        $batch = $this->findCorrectionBatch($options);

        if ($batch->status !== TimestampCorrectionBatchStatus::Approved) {
            throw new RuntimeException(
                __('Alleen goedgekeurde correctiebatches mogen worden uitgevoerd.')
            );
        }

        $this->displayBatchInformation($batch);

        $this->displayBackupInformation($options);

        $this->displayCriticalActionWarning();

        if (! $this->confirmCriticalAction(
            $batch,
            __('Zijn alle andere schrijfprocessen gestopt en wil je deze correcties uitvoeren?'),
        )) {
            $this->comment(__('Uitvoering geannuleerd.'));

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

        $this->info(__('Timestampcorrecties succesvol uitgevoerd.'));

        $this->table(
            [
                __('Onderdeel'),
                __('Resultaat'),
            ],
            [
                [__('Batch-UUID'), $result['batch_uuid']],
                [__('Status'), __($result['status'])],
                [__('Uitgevoerde correcties'), $result['applied_count']],
                [__('Overgeslagen'), $result['skipped_count']],
                [__('Gewijzigde tabellen'), $result['corrected_table_count']],
                [__('Gewijzigde records'), $result['corrected_record_count']],
                [__('Gewijzigde timestamps'), $result['corrected_timestamp_count']],
                [__('Geverifieerde timestamps'), $result['verified_timestamp_count']],
                [__('Chronologiecontroles'), $result['chronology']['check_count']],
                [__('Voltooid op (UTC)'), $result['execution_completed_at']],
            ],
        );

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function executeReversion(array $options): int
    {
        $this->info(__('Uitgevoerde timestampcorrecties herstellen'));

        $batch = $this->findCorrectionBatch($options);

        if ($batch->status !== TimestampCorrectionBatchStatus::Applied) {
            throw new RuntimeException(
                __('Alleen uitgevoerde correctiebatches mogen worden hersteld.')
            );
        }

        $this->displayBatchInformation($batch);

        $this->displayBackupInformation($options);

        $this->displayCriticalActionWarning();

        $this->warn(
            __('Voor herstel is een nieuwe, afzonderlijke back-up verplicht.')
        );

        $this->warn(
            __('Alle uitgevoerde correcties binnen deze batch worden teruggedraaid.')
        );

        if (! $this->confirmCriticalAction(
            $batch,
            __('Zijn alle andere schrijfprocessen gestopt en wil je deze correcties herstellen?'),
        )) {
            $this->comment(__('Herstel geannuleerd.'));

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

        $this->info(__('Timestampcorrecties succesvol hersteld.'));

        $this->table(
            [
                __('Onderdeel'),
                __('Resultaat'),
            ],
            [
                [__('Batch-UUID'), $result['batch_uuid']],
                [__('Herstelpoging-UUID'), $result['attempt_uuid']],
                [__('Batchstatus'), __($result['status'])],
                [__('Herstelstatus'), __($result['attempt_status'])],
                [__('Oorspronkelijk uitgevoerd'), $result['applied_count']],
                [__('Herstelde correcties'), $result['reverted_count']],
                [__('Overgeslagen'), $result['skipped_count']],
                [__('Herstelde tabellen'), $result['reverted_table_count']],
                [__('Herstelde records'), $result['reverted_record_count']],
                [__('Herstelde timestamps'), $result['reverted_timestamp_count']],
                [__('Geverifieerde timestamps'), $result['verified_timestamp_count']],
                [__('Chronologiecontroles'), $result['chronology']['check_count']],
                [__('Hersteld op (UTC)'), $result['reverted_at']],
                [__('Herstelrapport-SHA256'), $result['report_sha256']],
                [__('Rapportlocatie'), $result['report_path']],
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
                __('Voor deze batchstatus is geen herstelprocedure beschikbaar.')
            );

            return self::FAILURE;
        }

        $this->newLine();

        $this->warn(
            __('Deze herstelcontrole voert geen historische timestampcorrecties uit.')
        );

        $this->warn(
            __('Zorg dat alle andere schrijvende processen zijn gestopt.')
        );

        $this->line(
            __('Verantwoordelijke: :operator', [
                'operator' => $options['operator'],
            ])
        );

        $this->line(
            __('Toelichting: :notes', [
                'notes' => $options['notes'],
            ])
        );

        if (! $this->confirmCriticalAction(
            $batch,
            __('Wil je deze herstelcontrole uitvoeren?'),
        )) {
            $this->info(__('De herstelcontrole is geannuleerd.'));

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
            'execution_failure_registered' => __('De onderbroken correctie is als mislukt geregistreerd.'),
            'reversion_failure_registered' => __('De onderbroken herstelpoging is als mislukt geregistreerd.'),
            'approval_documents_published' => __('De goedkeuringsdocumenten zijn gepubliceerd.'),
            'cancellation_documents_published' => __('De annuleringsdocumenten zijn gepubliceerd.'),
            'reversion_documents_published' => __('De hersteldocumenten zijn gepubliceerd.'),
            'approval_documents_already_valid' => __('De goedkeuringsdocumenten zijn al geldig.'),
            'cancellation_documents_already_valid' => __('De annuleringsdocumenten zijn al geldig.'),
            'reversion_documents_already_valid' => __('De hersteldocumenten zijn al geldig.'),
            default => __('De herstelcontrole is voltooid.'),
        };

        $this->newLine();
        $this->info($message);

        $rows = [
            [__('Batch UUID'), $result['batch_uuid']],
            [__('Batchstatus'), __($result['status'])],
            [__('Verantwoordelijke'), $result['recovery_operator']],
            [__('Toelichting'), $result['recovery_notes']],
        ];

        foreach ([
            'attempt_uuid' => __('Herstelpoging UUID'),
            'attempt_status' => __('Status herstelpoging'),
            'verified_timestamp_count' => __('Geverifieerde timestamps'),
            'document_sha256' => __('Document SHA256'),
            'document_path' => __('Documentlocatie'),
        ] as $key => $label) {
            if (isset($result[$key])) {
                $rows[] = [$label, $result[$key]];
            }
        }

        $this->table(
            [
                __('Onderdeel'),
                __('Resultaat'),
            ],
            $rows,
        );

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string|null>  $options
     */
    private function executeStatus(array $options): int
    {
        $batch = $this->findCorrectionBatch($options);

        $this->info(__('Status historische timestampcorrecties'));

        $this->displayBatchInformation($batch);

        $this->newLine();
        $this->info(__('Databaseomgeving'));

        $this->table(
            [__('Onderdeel'), __('Resultaat')],
            [
                [__('Databaseversie'), $batch->database_version],
                [__('Applicatietijdzone'), $batch->application_timezone],
                [__('Databasesessietijdzone'), $batch->database_session_timezone],
                [__('Historische tijdzone'), $batch->source_timezone ?? '-'],
                [__('Git-commit'), $batch->git_commit ?? '-'],
                [__('Rapportschemaversie'), $batch->schema_version],
                [__('Geïnventariseerd'), $batch->inventory_count],
            ],
        );

        $this->newLine();
        $this->info(__('Registratie en levenscyclus'));

        $this->table(
            [__('Onderdeel'), __('Resultaat')],
            [
                [__('Inventarisatie (UTC)'), $batch->inventory_at->format('Y-m-d H:i:s')],
                [__('Geregistreerd door'), $batch->created_by ?? '-'],
                [__('Geregistreerd op (UTC)'), $batch->created_at?->format('Y-m-d H:i:s') ?? '-'],
                [__('Goedgekeurd door'), $batch->approved_by ?? '-'],
                [__('Goedgekeurd op (UTC)'), $batch->approved_at?->format('Y-m-d H:i:s') ?? '-'],
                [__('Goedkeuringsopmerkingen'), $batch->approval_notes ?? '-'],
                [__('Uitgevoerd door'), $batch->executed_by ?? '-'],
                [__('Uitvoering gestart (UTC)'), $batch->execution_started_at?->format('Y-m-d H:i:s') ?? '-'],
                [__('Uitvoering voltooid (UTC)'), $batch->execution_completed_at?->format('Y-m-d H:i:s') ?? '-'],
                [__('Uitvoeringsopmerkingen'), $batch->execution_notes ?? '-'],
                [__('Mislukt op (UTC)'), $batch->failed_at?->format('Y-m-d H:i:s') ?? '-'],
                [__('Foutreden'), $batch->failure_reason ?? '-'],
                [__('Geannuleerd door'), $batch->cancelled_by ?? '-'],
                [__('Geannuleerd op (UTC)'), $batch->cancelled_at?->format('Y-m-d H:i:s') ?? '-'],
                [__('Annuleringsreden'), $batch->cancellation_reason ?? '-'],
                [__('Hersteld door'), $batch->reverted_by ?? '-'],
                [__('Hersteld op (UTC)'), $batch->reverted_at?->format('Y-m-d H:i:s') ?? '-'],
                [__('Herstelopmerkingen'), $batch->reversion_notes ?? '-'],
            ],
        );

        $this->newLine();
        $this->info(__('Rapporten, documenten en backups'));

        $this->table(
            [__('Onderdeel'), __('Resultaat')],
            [
                [__('Rapport-UUID'), $batch->report_identifier],
                [__('Rapport SHA256'), $batch->report_sha256],
                [__('Goedkeuring SHA256'), $batch->approval_sha256 ?? '-'],
                [__('Annulering SHA256'), $batch->cancellation_sha256 ?? '-'],
                [__('Uitvoeringsbackup-UUID'), $batch->backup_identifier ?? '-'],
                [__('Uitvoeringsbackup SHA256'), $batch->backup_sha256 ?? '-'],
                [__('Herstelrapport SHA256'), $batch->reversion_sha256 ?? '-'],
            ],
        );

        $this->newLine();
        $this->info(__('Correctielogs per status'));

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
            [__('Status'), __('Aantal')],
            [
                [__('Geregistreerd'), $logCounts->get('pending', 0)],
                [__('Goedgekeurd'), $logCounts->get('approved', 0)],
                [__('Overgeslagen'), $logCounts->get('skipped', 0)],
                [__('Uitgevoerd'), $logCounts->get('applied', 0)],
                [__('Mislukt'), $logCounts->get('failed', 0)],
                [__('Hersteld'), $logCounts->get('reverted', 0)],
            ],
        );

        if ($logCounts->sum() !== $batch->selected_count) {
            $this->warn(
                __('Het aantal correctielogs wijkt af van het geregistreerde aantal.')
            );
        }

        $this->newLine();
        $this->info(__('Herstelpogingen'));

        $attempts = $batch->reversionAttempts()
            ->orderBy('id')
            ->get();

        if ($attempts->isEmpty()) {
            $this->line(__('Er zijn geen herstelpogingen geregistreerd.'));
        }

        foreach ($attempts as $attempt) {
            $this->table(
                [__('Onderdeel'), __('Resultaat')],
                [
                    [__('Herstelpoging-UUID'), $attempt->uuid],
                    [__('Status'), __($attempt->status->value)],
                    [__('Uitgevoerd door'), $attempt->executed_by ?? '-'],
                    [__('Gestart (UTC)'), $attempt->started_at?->format('Y-m-d H:i:s') ?? '-'],
                    [__('Voltooid (UTC)'), $attempt->completed_at?->format('Y-m-d H:i:s') ?? '-'],
                    [__('Mislukt (UTC)'), $attempt->failed_at?->format('Y-m-d H:i:s') ?? '-'],
                    [__('Foutreden'), $attempt->failure_reason ?? '-'],
                    [__('Backup-UUID'), $attempt->backup_identifier ?? '-'],
                    [__('Backup SHA256'), $attempt->backup_sha256 ?? '-'],
                    [__('Herstelrapport SHA256'), $attempt->report_sha256 ?? '-'],
                ],
            );
        }

        $this->newLine();
        $this->info(__('Vervolgactie'));

        $message = match ($batch->status) {
            TimestampCorrectionBatchStatus::Pending => __('De batch wacht op goedkeuring of annulering.'),

            TimestampCorrectionBatchStatus::Approved => __('De batch is goedgekeurd. Controleer de vereiste documenten en backup voordat je de correctie uitvoert.'),

            TimestampCorrectionBatchStatus::Executing => __('De uitvoering is als actief geregistreerd. Gebruik recover uitsluitend wanneer de uitvoering daadwerkelijk is onderbroken.'),

            TimestampCorrectionBatchStatus::Applied => __('De correctie is uitgevoerd. Een eventuele terugdraaioperatie vereist een nieuwe geverifieerde backup.'),

            TimestampCorrectionBatchStatus::Reverting => __('De herstelpoging is als actief geregistreerd. Gebruik recover uitsluitend wanneer de herstelpoging daadwerkelijk is onderbroken.'),

            TimestampCorrectionBatchStatus::Failed => __('De correctie is als mislukt geregistreerd. Onderzoek de foutreden voordat je verdere acties onderneemt.'),

            TimestampCorrectionBatchStatus::Cancelled => __('De batch is definitief geannuleerd. Bij een onderbroken documentpublicatie kan recover worden gebruikt.'),

            TimestampCorrectionBatchStatus::Reverted => __('De correctie is teruggedraaid. Bij een onderbroken documentpublicatie kan recover worden gebruikt.'),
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
            __('Deze statusweergave controleert uitsluitend de opgeslagen registratie. De integriteit van externe documenten, backups en historische timestampwaarden is hiermee niet geverifieerd.')
        );

        return self::SUCCESS;
    }

    public function handle(): int
    {
        try {
            $action = $this->argument('action');

            if (! is_string($action)) {
                throw new InvalidArgumentException(
                    __('De opgegeven actie is ongeldig.')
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
            __('De actie :action is nog niet gekoppeld aan de uitvoerende service.', [
                'action' => $action,
            ])
        );

        return self::FAILURE;
    }
}
