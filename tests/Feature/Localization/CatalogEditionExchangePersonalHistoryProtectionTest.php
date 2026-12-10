<?php

use App\Enums\PersonalCollectionChangeAction;
use App\Enums\PersonalCollectionCopyType;
use App\Enums\PersonalCollectionEntityType;
use App\Enums\PersonalCollectionOperation;
use App\Exports\Exchange\CatalogEditionExchangeExcelExport;
use App\Imports\Exchange\CatalogEditionExchangeImporter;
use App\Models\Catalog;
use App\Models\CatalogEdition;
use App\Models\Collectible;
use App\Models\CollectibleCopy;
use App\Models\CollectibleType;
use App\Models\Condition;
use App\Models\Country;
use App\Models\PersonalCollectionChangeBatch;
use App\Models\PersonalCollectionChangeLog;
use App\Models\Stamp;
use App\Models\StampCatalogEntry;
use App\Models\StampCatalogValue;
use App\Models\StampCopy;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

dataset('personal history protection import modes', [
    'aanvullen' => ['merge'],
    'vervangen' => ['replace'],
]);

dataset('personal history protection locales', [
    'Nederlands' => ['nl'],
    'Engels' => ['en'],
    'Duits' => ['de'],
    'Frans' => ['fr'],
    'Spaans' => ['es'],
]);

test('een catalogusimport beschermt persoonlijke verzamelgegevens en wijzigingsgeschiedenis', function (
    string $importMode,
    string $locale
) {
    $originalLocale = app()->getLocale();

    $filePath = null;
    $spreadsheet = null;

    try {
        app()->setLocale($locale);

        expect(app()->getLocale())->toBe($locale);

        // Maak een beheerder en twee verzamelaars aan.
        $admin = User::factory()->create([
            'is_admin' => true,
        ]);

        $owners = User::factory()->count(2)->create();

        // Maak de algemene catalogusgegevens aan.
        $catalog = Catalog::create([
            'name' => 'Internationale catalogus gegevensbescherming',
            'abbreviation' => 'ICG',
        ]);

        $edition = CatalogEdition::create([
            'catalog_id' => $catalog->id,
            'edition_name' => 'Editie 2026',
            'edition_year' => 2026,
        ]);

        $country = Country::create([
            'slug' => 'internationaal-beschermd-testland',
            'iso_code' => 'IBT',
            'name' => 'Internationaal beschermd testland',
        ]);

        $catalog->countries()->attach($country->id);

        $condition = Condition::create([
            'slug' => 'internationale-beschermde-conditie',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $stamp = Stamp::factory()->create([
            'country_id' => $country->id,
            'name' => 'Beschermde internationale postzegel',
            'issue_year' => 2026,
        ]);

        $entry = StampCatalogEntry::create([
            'catalog_edition_id' => $edition->id,
            'stamp_id' => $stamp->id,
            'catalog_number' => '100',
        ]);

        $catalogValue = StampCatalogValue::create([
            'stamp_catalog_entry_id' => $entry->id,
            'condition_id' => $condition->id,
            'catalog_value' => '25.50',
            'currency' => 'EUR',
            'notes' => 'Oorspronkelijke cataloguswaarde',
            'needs_review' => false,
        ]);

        // Maak een algemeen verzamelobject aan.
        $collectibleType = CollectibleType::create([
            'slug' => 'fdc',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $collectible = Collectible::create([
            'collectible_type_id' => $collectibleType->id,
            'country_id' => $country->id,
            'name' => 'Beschermde eerstedagenvelop',
            'issue_year' => 2026,
        ]);

        // Maak voor beide verzamelaars persoonlijke gegevens
        // en bestaande wijzigingsgeschiedenis aan.
        foreach ($owners as $owner) {
            $stampCopy = StampCopy::create([
                'user_id' => $owner->id,
                'stamp_id' => $stamp->id,
                'condition_id' => $condition->id,
                'quantity' => 2,
                'notes' => 'Persoonlijke postzegel – Édition España',
            ]);

            $collectibleCopy = CollectibleCopy::create([
                'user_id' => $owner->id,
                'collectible_id' => $collectible->id,
                'condition_id' => $condition->id,
                'quantity' => 3,
                'notes' => 'Persoonlijk verzamelobject – Édition España',
            ]);

            $personalCopies = [
                [
                    'copy' => $stampCopy,
                    'copy_type' => PersonalCollectionCopyType::StampCopy,
                    'object_id' => $stamp->id,
                    'object_name' => $stamp->name,
                ],
                [
                    'copy' => $collectibleCopy,
                    'copy_type' => PersonalCollectionCopyType::CollectibleCopy,
                    'object_id' => $collectible->id,
                    'object_name' => $collectible->name,
                ],
            ];

            foreach ($personalCopies as $personalCopy) {
                $copy = $personalCopy['copy'];

                $batch = PersonalCollectionChangeBatch::create([
                    'user_id' => $owner->id,
                    'operation' => PersonalCollectionOperation::Update,
                    'description' => 'Bestaande persoonlijke wijziging',
                    'copy_count' => 1,
                    'operations' => null,
                ]);

                PersonalCollectionChangeLog::create([
                    'personal_collection_change_batch_id' => $batch->id,
                    'copy_type' => $personalCopy['copy_type'],
                    'copy_id' => $copy->id,
                    'object_id' => $personalCopy['object_id'],
                    'object_name' => $personalCopy['object_name'],
                    'entity_type' => PersonalCollectionEntityType::Copy,
                    'entity_id' => $copy->id,
                    'action' => PersonalCollectionChangeAction::Updated,
                    'old_values' => [
                        'quantity' => 1,
                        'notes' => 'Oorspronkelijke persoonlijke gegevens',
                    ],
                    'new_values' => [
                        'quantity' => $copy->quantity,
                        'notes' => $copy->notes,
                    ],
                ]);
            }
        }

        // Bewaar alle persoonlijke records inclusief technische
        // gegevens, gebruikerskoppelingen en timestamps.
        $protectedTables = [
            'stamp_copies',
            'collectible_copies',
            'personal_collection_change_batches',
            'personal_collection_change_logs',
        ];

        $snapshots = [];

        foreach ($protectedTables as $table) {
            $snapshots[$table] = DB::table($table)
                ->orderBy('id')
                ->get()
                ->map(fn ($row) => (array) $row)
                ->all();
        }

        // Voorkom dat lege snapshots een onterecht
        // succesvolle beschermingstest opleveren.
        expect($snapshots['stamp_copies'])->toHaveCount(2)
            ->and($snapshots['collectible_copies'])->toHaveCount(2)
            ->and($snapshots['personal_collection_change_batches'])->toHaveCount(4)
            ->and($snapshots['personal_collection_change_logs'])->toHaveCount(4);

        // Exporteer de bestaande cataloguseditie.
        $filePath = tempnam(
            sys_get_temp_dir(),
            'personal_history_protection_'
        );

        if ($filePath === false) {
            throw new RuntimeException(
                'Kan tijdelijk Excel-bestand niet aanmaken.'
            );
        }

        $content = Excel::raw(
            new CatalogEditionExchangeExcelExport($catalog, $edition),
            Xlsx::class
        );

        if (file_put_contents($filePath, $content) === false) {
            throw new RuntimeException(
                'Kan tijdelijk Excel-bestand niet schrijven.'
            );
        }

        // Wijzig bewust de algemene cataloguswaarde.
        $spreadsheet = IOFactory::load($filePath);

        $valuesSheet = $spreadsheet->getSheetByName('Cataloguswaarden');

        expect($valuesSheet)->not->toBeNull();

        $valuesSheet->setCellValue('D2', '75.25');
        $valuesSheet->setCellValue('E2', 'USD');
        $valuesSheet->setCellValue('F2', 'Gewijzigde cataloguswaarde');
        $valuesSheet->setCellValue('G2', 1);

        $writer = new Xlsx($spreadsheet);
        $writer->save($filePath);

        $spreadsheet->disconnectWorksheets();
        $spreadsheet = null;

        // Voer de werkelijke import uit.
        $importedEdition = app(
            CatalogEditionExchangeImporter::class
        )->importEdition(
            $filePath,
            $catalog,
            $importMode,
            $admin
        );

        expect($importedEdition->id)->toBe($edition->id)
            ->and(app()->getLocale())->toBe($locale);

        // Controleer het daadwerkelijke gedrag van de importmodus.
        $catalogValue->refresh();

        if ($importMode === 'merge') {
            expect($catalogValue->catalog_value)->toBe('25.50')
                ->and($catalogValue->currency)->toBe('EUR')
                ->and($catalogValue->notes)->toBe('Oorspronkelijke cataloguswaarde')
                ->and($catalogValue->needs_review)->toBeFalse();
        } else {
            expect($catalogValue->catalog_value)->toBe('75.25')
                ->and($catalogValue->currency)->toBe('USD')
                ->and($catalogValue->notes)->toBe('Gewijzigde cataloguswaarde')
                ->and($catalogValue->needs_review)->toBeTrue();
        }

        // Vergelijk alle persoonlijke records exact met
        // de oorspronkelijke toestand vóór de import.
        foreach ($protectedTables as $table) {
            $currentRows = DB::table($table)
                ->orderBy('id')
                ->get()
                ->map(fn ($row) => (array) $row)
                ->all();

            expect($currentRows)->toBe($snapshots[$table]);
        }

        expect(app()->getLocale())->toBe($locale);
    } finally {
        if ($spreadsheet !== null) {
            $spreadsheet->disconnectWorksheets();
        }

        if (is_string($filePath) && is_file($filePath)) {
            unlink($filePath);
        }

        app()->setLocale($originalLocale);
    }
})->with('personal history protection import modes')
    ->with('personal history protection locales');
