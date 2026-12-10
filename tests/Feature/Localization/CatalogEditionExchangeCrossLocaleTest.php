<?php

use App\Exports\Exchange\CatalogEditionExchangeExcelExport;
use App\Imports\Exchange\CatalogEditionExchangeImporter;
use App\Imports\Exchange\CatalogEditionExchangeValidator;
use App\Models\Catalog;
use App\Models\CatalogConditionRule;
use App\Models\CatalogEdition;
use App\Models\Condition;
use App\Models\ConditionTranslation;
use App\Models\Country;
use App\Models\CountryTranslation;
use App\Models\SeriesCatalogValue;
use App\Models\Stamp;
use App\Models\StampCatalogEntry;
use App\Models\StampCatalogValue;
use App\Models\StampSeries;
use App\Models\StampSeriesTranslation;
use App\Models\StampTranslation;
use App\Models\Theme;
use App\Models\ThemeTranslation;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

dataset('catalog exchange cross locale combinations', function () {
    $locales = ['nl', 'en', 'de', 'fr', 'es'];

    foreach ($locales as $exportLocale) {
        foreach ($locales as $importLocale) {
            yield $exportLocale.' naar '.$importLocale => [
                $exportLocale,
                $importLocale,
            ];
        }
    }
});

function createCrossLocaleExchangeFile(
    Catalog $catalog,
    CatalogEdition $edition,
    string $locale
): string {
    app()->setLocale($locale);

    $path = tempnam(
        sys_get_temp_dir(),
        'catalog_cross_locale_'
    );

    if ($path === false) {
        throw new RuntimeException(
            'Kan tijdelijk Excel-bestand niet aanmaken.'
        );
    }

    try {
        $content = Excel::raw(
            new CatalogEditionExchangeExcelExport(
                $catalog,
                $edition
            ),
            Xlsx::class
        );

        if (file_put_contents($path, $content) === false) {
            throw new RuntimeException(
                'Kan tijdelijk Excel-bestand niet schrijven.'
            );
        }

        return $path;
    } catch (Throwable $exception) {
        unlink($path);

        throw $exception;
    }
}

function readCrossLocaleExchangeWorkbook(
    string $path
): array {
    $spreadsheet = IOFactory::load($path);

    try {
        $result = [];

        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            $result[$sheet->getTitle()] = $sheet->toArray(
                null,
                false,
                false,
                false
            );
        }

        return $result;
    } finally {
        $spreadsheet->disconnectWorksheets();
    }
}

function createCrossLocaleExchangeFixture(
    Catalog $catalog,
    CatalogEdition $edition
): void {
    $country = Country::create([
        'slug' => 'internationaal-testland',
        'iso_code' => 'ITL',
        'name' => 'Internationaal testland',
    ]);

    $catalog->countries()->attach($country->id);

    $series = StampSeries::create([
        'country_id' => $country->id,
        'name' => 'Internationale serie',
        'description' => 'Meertalige postzegelserie',
    ]);

    $condition = Condition::create([
        'slug' => 'internationale-testconditie',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $theme = Theme::create([
        'name' => 'Internationaal testthema',
        'slug' => 'internationaal-testthema',
    ]);

    CatalogConditionRule::create([
        'catalog_id' => $catalog->id,
        'country_id' => $country->id,
        'condition_id' => $condition->id,
        'issue_year_from' => 1900,
        'issue_year_to' => 2026,
        'sort_order' => 1,
    ]);

    $parent = Stamp::factory()->create([
        'country_id' => $country->id,
        'stamp_series_id' => $series->id,
        'parent_stamp_id' => null,
        'name' => 'Internationale hoofdpostzegel',
        'description' => 'Originele uitgifte',
        'issue_year' => 2026,
        'issue_date' => '2026-03-15',
        'face_value' => '7½',
        'currency' => 'EUR',
    ]);

    $child = Stamp::factory()->create([
        'country_id' => $country->id,
        'stamp_series_id' => $series->id,
        'parent_stamp_id' => $parent->id,
        'name' => 'Internationale variant',
        'description' => 'Afwijkende uitvoering',
        'issue_year' => 2026,
        'issue_date' => '2026-03-15',
        'face_value' => '7½',
        'currency' => 'EUR',
    ]);

    $translations = [
        'nl' => [
            'Testland',
            'Postzegelserie',
            'Hoofdpostzegel',
            'Variant',
            'Postfris',
            'Natuur',
        ],
        'en' => [
            'Test country',
            'Stamp series',
            'Main stamp',
            'Variant',
            'Mint never hinged',
            'Nature',
        ],
        'de' => [
            'Testland',
            'Briefmarkenserie',
            'Hauptbriefmarke',
            'Variante',
            'Postfrisch',
            'Natur',
        ],
        'fr' => [
            'Pays de test',
            'Série de timbres',
            'Timbre principal',
            'Variante',
            'Neuf sans charnière',
            'Nature',
        ],
        'es' => [
            'País de prueba',
            'Serie de sellos',
            'Sello principal',
            'Variante',
            'Nuevo sin charnela',
            'Naturaleza',
        ],
    ];

    foreach ($translations as $locale => $names) {
        CountryTranslation::create([
            'country_id' => $country->id,
            'locale' => $locale,
            'name' => $names[0],
        ]);

        StampSeriesTranslation::create([
            'stamp_series_id' => $series->id,
            'locale' => $locale,
            'name' => $names[1],
            'description' => $names[1].' – '.$locale,
        ]);

        StampTranslation::create([
            'stamp_id' => $parent->id,
            'locale' => $locale,
            'name' => $names[2],
            'description' => $names[2].' – '.$locale,
        ]);

        StampTranslation::create([
            'stamp_id' => $child->id,
            'locale' => $locale,
            'name' => $names[3],
            'description' => $names[3].' – '.$locale,
        ]);

        ConditionTranslation::create([
            'condition_id' => $condition->id,
            'locale' => $locale,
            'name' => $names[4],
        ]);

        ThemeTranslation::create([
            'theme_id' => $theme->id,
            'locale' => $locale,
            'name' => $names[5],
        ]);
    }

    $parent->themes()->attach($theme->id);
    $child->themes()->attach($theme->id);

    foreach ([
        [$parent, '100', '125.50', false],
        [$child, '100a', '24.75', true],
    ] as [$stamp, $number, $value, $needsReview]) {
        $entry = StampCatalogEntry::create([
            'catalog_edition_id' => $edition->id,
            'stamp_id' => $stamp->id,
            'catalog_number' => $number,
            'notes' => 'Catalogusvermelding '.$number,
        ]);

        StampCatalogValue::create([
            'stamp_catalog_entry_id' => $entry->id,
            'condition_id' => $condition->id,
            'catalog_value' => $value,
            'currency' => 'EUR',
            'notes' => 'Waardering '.$number,
            'needs_review' => $needsReview,
        ]);
    }

    SeriesCatalogValue::create([
        'catalog_edition_id' => $edition->id,
        'stamp_series_id' => $series->id,
        'condition_id' => $condition->id,
        'catalog_number' => 'SER-100',
        'catalog_value' => '150.25',
        'currency' => 'EUR',
        'notes' => 'Internationale seriecataloguswaarde',
    ]);
}

function normalizeCrossLocaleExchangeWorkbook(
    array $workbook
): array {
    $stampIds = [];

    foreach (array_slice($workbook['Postzegels'], 1) as $row) {
        $stampIds[(string) $row[0]] = 'stamp:'.$row[2];
    }

    $normalized = [];

    foreach ($workbook as $sheetName => $rows) {
        if ($sheetName === 'Metadata') {
            continue;
        }

        $headers = array_shift($rows);

        foreach ($rows as &$row) {
            foreach ($headers as $index => $header) {
                if (! in_array($header, [
                    'exchange_stamp_id',
                    'parent_exchange_stamp_id',
                    'child_exchange_stamp_id',
                ], true)) {
                    continue;
                }

                $value = $row[$index] ?? null;

                if ($value === null || $value === '') {
                    continue;
                }

                $row[$index] = $stampIds[(string) $value]
                    ?? $value;
            }
        }

        unset($row);

        usort(
            $rows,
            fn (array $left, array $right): int => strcmp(
                json_encode($left, JSON_THROW_ON_ERROR),
                json_encode($right, JSON_THROW_ON_ERROR)
            )
        );

        $normalized[$sheetName] = [
            $headers,
            ...$rows,
        ];
    }

    return $normalized;
}

test('een cataloguseditie kan onafhankelijk van de exporttaal en importtaal worden uitgewisseld', function (
    string $exportLocale,
    string $importLocale
) {
    $user = User::factory()->create([
        'is_admin' => true,
        'timezone' => 'Europe/Amsterdam',
    ]);

    $catalog = Catalog::create([
        'name' => 'Internationale catalogus – Édition España',
        'abbreviation' => 'ICE',
    ]);

    $edition = CatalogEdition::create([
        'catalog_id' => $catalog->id,
        'edition_name' => 'Originele editie 2026',
        'edition_year' => 2026,
        'publication_date' => '2026-11-17',
        'currency' => 'EUR',
        'notes' => 'Nederland – Deutschland – France – España',
    ]);

    createCrossLocaleExchangeFixture($catalog, $edition);

    $originalCatalog = $catalog
        ->refresh()
        ->getRawOriginal();

    $originalEdition = $edition
        ->refresh()
        ->getRawOriginal();

    $originalEditionCount = CatalogEdition::count();

    $originalLocale = app()->getLocale();

    $referencePath = null;
    $exchangePath = null;
    $importedPath = null;

    try {
        // Maak de Nederlandstalige referentie-export.
        $referencePath = createCrossLocaleExchangeFile(
            $catalog,
            $edition,
            'nl'
        );

        $referenceWorkbook = readCrossLocaleExchangeWorkbook(
            $referencePath
        );

        // Exporteer dezelfde editie in de geselecteerde taal.
        $exchangePath = createCrossLocaleExchangeFile(
            $catalog,
            $edition,
            $exportLocale
        );

        expect(app()->getLocale())
            ->toBe($exportLocale);

        $exchangeWorkbook = readCrossLocaleExchangeWorkbook(
            $exchangePath
        );

        $expectedSheets = [
            'Metadata',
            'Catalogus',
            'Editie',
            'Landen',
            'Landvertalingen',
            'Waarderingsregels',
            'Postzegelseries',
            'Serievertalingen',
            'Postzegels',
            'BovenliggendePostzegels',
            'Postzegelvertalingen',
            'Cataloguswaarden',
            'Themas',
            'Themavertalingen',
            'Postzegelthemas',
            'Waarderingscategorieen',
            'Waarderingsvertalingen',
            'Seriecataloguswaarden',
        ];

        expect(array_keys($exchangeWorkbook))
            ->toEqualCanonicalizing($expectedSheets)
            ->and(array_keys($exchangeWorkbook))
            ->toBe(array_keys($referenceWorkbook));

        // Controleer alle kolomnamen.
        foreach ($referenceWorkbook as $sheetName => $rows) {
            expect($exchangeWorkbook[$sheetName][0])
                ->toBe($rows[0]);
        }

        // Controleer alle gegevensrijen buiten de metadata.
        foreach ($referenceWorkbook as $sheetName => $rows) {
            if ($sheetName === 'Metadata') {
                continue;
            }

            expect($exchangeWorkbook[$sheetName])
                ->toBe($rows);
        }

        // Controleer het technische uitwisselingsformaat.
        expect((string) $exchangeWorkbook['Metadata'][1][1])
            ->toBe('postalstamps-catalog-exchange')
            ->and((string) $exchangeWorkbook['Metadata'][2][1])
            ->toBe('1.1');

        // Maak een afzonderlijke editie voor de import.
        $spreadsheet = IOFactory::load($exchangePath);

        try {
            $editionSheet = $spreadsheet->getSheetByName(
                'Editie'
            );

            $editionSheet->setCellValue(
                'A2',
                'Geïmporteerde editie 2027'
            );

            $editionSheet->setCellValue(
                'B2',
                2027
            );

            $writer = new Xlsx($spreadsheet);

            $writer->save($exchangePath);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        // Schakel over naar de geselecteerde importtaal.
        app()->setLocale($importLocale);

        app(CatalogEditionExchangeValidator::class)
            ->validate($exchangePath);

        $importedEdition = app(
            CatalogEditionExchangeImporter::class
        )->importEdition(
            $exchangePath,
            $catalog,
            'create',
            $user
        );

        // Controleer dat de import de taal niet wijzigt.
        expect(app()->getLocale())
            ->toBe($importLocale);

        // Controleer de nieuwe cataloguseditie.
        expect($importedEdition)
            ->toBeInstanceOf(CatalogEdition::class)
            ->and($importedEdition->id)
            ->not->toBe($edition->id)
            ->and($importedEdition->catalog_id)
            ->toBe($catalog->id)
            ->and($importedEdition->edition_name)
            ->toBe('Geïmporteerde editie 2027')
            ->and((int) $importedEdition->edition_year)
            ->toBe(2027)
            ->and($importedEdition->currency)
            ->toBe('EUR')
            ->and($importedEdition->notes)
            ->toBe('Nederland – Deutschland – France – España');

        expect(
            $importedEdition->publication_date->format('Y-m-d')
        )->toBe('2026-11-17');

        expect(CatalogEdition::count())
            ->toBe($originalEditionCount + 1);

        // Controleer dat de brongegevens behouden zijn.
        expect($catalog->refresh()->getRawOriginal())
            ->toBe($originalCatalog)
            ->and($edition->refresh()->getRawOriginal())
            ->toBe($originalEdition);

        // Exporteer de geïmporteerde editie opnieuw.
        $importedPath = createCrossLocaleExchangeFile(
            $catalog,
            $importedEdition,
            $importLocale
        );

        $importedWorkbook = readCrossLocaleExchangeWorkbook(
            $importedPath
        );

        $expectedWorkbook = readCrossLocaleExchangeWorkbook(
            $exchangePath
        );

        expect(array_keys($importedWorkbook))
            ->toBe(array_keys($expectedWorkbook));

        // Vergelijk de inhoud na export, import en herexport.
        $normalizedExpected =
            normalizeCrossLocaleExchangeWorkbook(
                $expectedWorkbook
            );

        $normalizedImported =
            normalizeCrossLocaleExchangeWorkbook(
                $importedWorkbook
            );

        foreach ($normalizedExpected as $sheetName => $rows) {
            expect($normalizedImported[$sheetName])
                ->toBe($rows);
        }

        // Controleer dat de gegevensfixture daadwerkelijk gevuld is.
        foreach ([
            'Landen' => 1,
            'Landvertalingen' => 5,
            'Waarderingsregels' => 1,
            'Postzegelseries' => 1,
            'Serievertalingen' => 5,
            'Postzegels' => 2,
            'Postzegelvertalingen' => 10,
            'Cataloguswaarden' => 2,
            'Themas' => 1,
            'Themavertalingen' => 5,
            'Postzegelthemas' => 2,
            'Waarderingscategorieen' => 1,
            'Waarderingsvertalingen' => 5,
            'Seriecataloguswaarden' => 1,
        ] as $sheetName => $minimumRows) {
            expect(count($importedWorkbook[$sheetName]) - 1)
                ->toBeGreaterThanOrEqual($minimumRows);
        }

        $importedEntries = $importedEdition
            ->stampEntries()
            ->with(['stamp', 'values'])
            ->get()
            ->keyBy('catalog_number');

        expect($importedEntries)->toHaveCount(2);

        $parentEntry = $importedEntries->get('100');
        $childEntry = $importedEntries->get('100a');

        expect($parentEntry)->not->toBeNull()
            ->and($childEntry)->not->toBeNull();

        expect($parentEntry->stamp->parent_stamp_id)
            ->toBeNull()
            ->and($childEntry->stamp->parent_stamp_id)
            ->toBe($parentEntry->stamp_id);

        expect($parentEntry->values)->toHaveCount(1)
            ->and($childEntry->values)->toHaveCount(1);

        expect((string) $parentEntry->values->first()->catalog_value)
            ->toBe('125.50')
            ->and((string) $childEntry->values->first()->catalog_value)
            ->toBe('24.75')
            ->and($parentEntry->values->first()->currency)
            ->toBe('EUR')
            ->and($childEntry->values->first()->currency)
            ->toBe('EUR')
            ->and((bool) $parentEntry->values->first()->needs_review)
            ->toBeFalse()
            ->and((bool) $childEntry->values->first()->needs_review)
            ->toBeTrue();

        $seriesValue = SeriesCatalogValue::query()
            ->where('catalog_edition_id', $importedEdition->id)
            ->sole();

        expect((string) $seriesValue->catalog_value)
            ->toBe('150.25')
            ->and($seriesValue->currency)
            ->toBe('EUR')
            ->and($seriesValue->catalog_number)
            ->toBe('SER-100');

        expect((string) $importedWorkbook['Metadata'][1][1])
            ->toBe('postalstamps-catalog-exchange')
            ->and((string) $importedWorkbook['Metadata'][2][1])
            ->toBe('1.1');

        expect(app()->getLocale())
            ->toBe($importLocale);
    } finally {
        app()->setLocale($originalLocale);

        foreach ([
            $referencePath,
            $exchangePath,
            $importedPath,
        ] as $path) {
            if (is_string($path) && is_file($path)) {
                unlink($path);
            }
        }
    }
})->with('catalog exchange cross locale combinations');
