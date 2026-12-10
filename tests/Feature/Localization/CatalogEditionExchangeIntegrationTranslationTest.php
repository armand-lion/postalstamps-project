<?php

use App\Exceptions\CatalogEditionExchangeException;
use App\Exports\Exchange\CatalogEditionExchangeExcelExport;
use App\Imports\Exchange\CatalogEditionExchangeImporter;
use App\Imports\Exchange\CatalogEditionExchangeValidator;
use App\Models\Catalog;
use App\Models\CatalogChangeBatch;
use App\Models\CatalogChangeLog;
use App\Models\CatalogEdition;
use App\Models\Country;
use App\Models\Stamp;
use App\Models\StampCatalogEntry;
use App\Models\StampCatalogValue;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

dataset('catalog exchange integration locales', [
    'Nederlands' => ['nl'],
    'Engels' => ['en'],
    'Duits' => ['de'],
    'Frans' => ['fr'],
    'Spaans' => ['es'],
]);

beforeEach(function () {
    $this->catalog = Catalog::create([
        'name' => 'Testcatalogus meertalige integratie',
        'abbreviation' => 'TMI',
    ]);

    $this->edition = CatalogEdition::create([
        'catalog_id' => $this->catalog->id,
        'edition_name' => 'Editie 2026',
        'edition_year' => 2026,
    ]);

    $this->country = Country::create([
        'slug' => 'testland-meertalige-integratie',
        'iso_code' => 'TMI',
        'name' => 'Testland meertalige integratie',
    ]);

    $this->originalCatalog = $this->catalog
        ->refresh()
        ->getRawOriginal();

    $this->originalEdition = $this->edition
        ->refresh()
        ->getRawOriginal();

    $this->originalCounts = [
        Catalog::class => Catalog::count(),
        CatalogEdition::class => CatalogEdition::count(),
        Country::class => Country::count(),
        Stamp::class => Stamp::count(),
        StampCatalogEntry::class => StampCatalogEntry::count(),
        StampCatalogValue::class => StampCatalogValue::count(),
        CatalogChangeBatch::class => CatalogChangeBatch::count(),
        CatalogChangeLog::class => CatalogChangeLog::count(),
    ];

    $this->filePath = tempnam(
        sys_get_temp_dir(),
        'localized_exchange_integration_'
    );

    if ($this->filePath === false) {
        throw new RuntimeException(
            'Kan tijdelijk Excel-testbestand niet aanmaken.'
        );
    }

    file_put_contents(
        $this->filePath,
        Excel::raw(
            new CatalogEditionExchangeExcelExport(
                $this->catalog,
                $this->edition
            ),
            Xlsx::class
        )
    );
});

afterEach(function () {
    if (
        isset($this->filePath)
        && is_string($this->filePath)
        && is_file($this->filePath)
    ) {
        unlink($this->filePath);
    }
});

function modifyLocalizedExchangeIntegrationFile(
    string $filePath,
    Closure $modify
): void {
    $spreadsheet = IOFactory::load($filePath);

    try {
        $modify($spreadsheet);

        $writer = new Xlsx($spreadsheet);

        $writer->save($filePath);
    } finally {
        $spreadsheet->disconnectWorksheets();
    }
}

function assertLocalizedExchangeIntegrationException(
    Closure $operation,
    string $locale,
    string $translationKey,
    array $expectedReplacements,
    string $expectedDutchMessage
): void {
    app()->setLocale($locale);

    $exception = null;

    try {
        $operation();
    } catch (CatalogEditionExchangeException $caught) {
        $exception = $caught;
    }

    expect($exception)
        ->toBeInstanceOf(
            CatalogEditionExchangeException::class
        );

    expect($exception->translationKey)
        ->toBe($translationKey)
        ->and($exception->getMessage())
        ->toBe($expectedDutchMessage)
        ->and(app()->getLocale())
        ->toBe($locale);

    expect(
        array_keys($exception->replacements)
    )->toEqualCanonicalizing(
        array_keys($expectedReplacements)
    );

    foreach ($expectedReplacements as $key => $value) {
        expect(
            (string) $exception->replacements[$key]
        )->toBe((string) $value);
    }

    $translations = json_decode(
        file_get_contents(
            lang_path($locale.'.json')
        ),
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    expect($translations)
        ->toHaveKey($translationKey);

    $replacements = [];

    foreach ($expectedReplacements as $key => $value) {
        $replacements[':'.$key] = (string) $value;
    }

    $expectedLocalizedMessage = strtr(
        $translations[$translationKey],
        $replacements
    );

    expect($exception->localizedMessage())
        ->toBe($expectedLocalizedMessage)
        ->not->toBeEmpty();

    if ($locale !== 'nl') {
        expect($exception->localizedMessage())
            ->not->toBe($expectedDutchMessage);
    }

    expect(
        preg_match(
            '/:[a-z_][a-z0-9_]*/i',
            $exception->localizedMessage()
        )
    )->toBe(0);
}

function assertLocalizedExchangeIntegrationDataUnchanged(
    Catalog $catalog,
    CatalogEdition $edition,
    array $originalCatalog,
    array $originalEdition,
    array $originalCounts
): void {
    expect($catalog->refresh()->getRawOriginal())
        ->toBe($originalCatalog)
        ->and($edition->refresh()->getRawOriginal())
        ->toBe($originalEdition);

    foreach ($originalCounts as $model => $count) {
        expect($model::count())
            ->toBe($count);
    }
}

test('een onleesbaar Excel-bestand veroorzaakt een vertaalde exception', function (
    string $locale
) {
    unlink($this->filePath);

    assertLocalizedExchangeIntegrationException(
        fn () => app(CatalogEditionExchangeValidator::class)
            ->validate($this->filePath),
        $locale,
        'Het Excel-bestand kan niet worden geopend.',
        [],
        'Het Excel-bestand kan niet worden geopend.'
    );

    assertLocalizedExchangeIntegrationDataUnchanged(
        $this->catalog,
        $this->edition,
        $this->originalCatalog,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog exchange integration locales');

test('ontbrekende verplichte tabbladen veroorzaken een vertaalde exception', function (
    string $locale
) {
    modifyLocalizedExchangeIntegrationFile(
        $this->filePath,
        function ($spreadsheet) {
            foreach (['Themas', 'Themavertalingen'] as $name) {
                $sheet = $spreadsheet->getSheetByName($name);

                $spreadsheet->removeSheetByIndex(
                    $spreadsheet->getIndex($sheet)
                );
            }
        }
    );

    assertLocalizedExchangeIntegrationException(
        fn () => app(CatalogEditionExchangeValidator::class)
            ->validate($this->filePath),
        $locale,
        'De volgende verplichte tabbladen ontbreken: :sheets',
        [
            'sheets' => 'Themas, Themavertalingen',
        ],
        'De volgende verplichte tabbladen ontbreken: Themas, Themavertalingen'
    );

    assertLocalizedExchangeIntegrationDataUnchanged(
        $this->catalog,
        $this->edition,
        $this->originalCatalog,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog exchange integration locales');

test('een ongeldig uitwisselingsformaat veroorzaakt een vertaalde exception', function (
    string $locale
) {
    modifyLocalizedExchangeIntegrationFile(
        $this->filePath,
        function ($spreadsheet) {
            $spreadsheet->getSheetByName('Metadata')
                ->setCellValue(
                    'B2',
                    'invalid-exchange-format'
                );
        }
    );

    assertLocalizedExchangeIntegrationException(
        fn () => app(CatalogEditionExchangeValidator::class)
            ->validate($this->filePath),
        $locale,
        'Ongeldig Excel-uitwisselingsformaat.',
        [],
        'Ongeldig Excel-uitwisselingsformaat.'
    );

    assertLocalizedExchangeIntegrationDataUnchanged(
        $this->catalog,
        $this->edition,
        $this->originalCatalog,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog exchange integration locales');

test('een niet ondersteunde formaatversie veroorzaakt een vertaalde exception', function (
    string $locale
) {
    modifyLocalizedExchangeIntegrationFile(
        $this->filePath,
        function ($spreadsheet) {
            $spreadsheet->getSheetByName('Metadata')
                ->setCellValue('B3', '99.9');
        }
    );

    assertLocalizedExchangeIntegrationException(
        fn () => app(CatalogEditionExchangeValidator::class)
            ->validate($this->filePath),
        $locale,
        'Niet-ondersteunde Excel-formaatversie: :version',
        [
            'version' => '99.9',
        ],
        'Niet-ondersteunde Excel-formaatversie: 99.9'
    );

    assertLocalizedExchangeIntegrationDataUnchanged(
        $this->catalog,
        $this->edition,
        $this->originalCatalog,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog exchange integration locales');

test('een ontbrekende verplichte veldwaarde veroorzaakt een vertaalde exception', function (
    string $locale
) {
    modifyLocalizedExchangeIntegrationFile(
        $this->filePath,
        function ($spreadsheet) {
            $spreadsheet->getSheetByName('Editie')
                ->setCellValue('A2', null);
        }
    );

    assertLocalizedExchangeIntegrationException(
        fn () => app(CatalogEditionExchangeValidator::class)
            ->validate($this->filePath),
        $locale,
        'Ontbrekende :field in tabblad :sheet, rij 2',
        [
            'field' => 'edition_name',
            'sheet' => 'Editie',
        ],
        'Ontbrekende edition_name in tabblad Editie, rij 2'
    );

    assertLocalizedExchangeIntegrationDataUnchanged(
        $this->catalog,
        $this->edition,
        $this->originalCatalog,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog exchange integration locales');

test('een ongeldige veldwaarde veroorzaakt een vertaalde exception', function (
    string $locale
) {
    modifyLocalizedExchangeIntegrationFile(
        $this->filePath,
        function ($spreadsheet) {
            $spreadsheet->getSheetByName('Editie')
                ->setCellValue('B2', 'abc');
        }
    );

    assertLocalizedExchangeIntegrationException(
        fn () => app(CatalogEditionExchangeValidator::class)
            ->validate($this->filePath),
        $locale,
        'Ongeldige :field in tabblad :sheet, rij 2',
        [
            'field' => 'edition_year',
            'sheet' => 'Editie',
        ],
        'Ongeldige edition_year in tabblad Editie, rij 2'
    );

    assertLocalizedExchangeIntegrationDataUnchanged(
        $this->catalog,
        $this->edition,
        $this->originalCatalog,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog exchange integration locales');

test('een dubbele postzegelidentificatie veroorzaakt een vertaalde exception', function (
    string $locale
) {
    modifyLocalizedExchangeIntegrationFile(
        $this->filePath,
        function ($spreadsheet) {
            $sheet = $spreadsheet->getSheetByName(
                'Postzegels'
            );

            $sheet->setCellValue(
                'A2',
                'integration-postzegel-1'
            );

            $sheet->setCellValue('C2', '100');
            $sheet->setCellValue('E2', $this->country->slug);
            $sheet->setCellValue('F2', $this->country->iso_code);
            $sheet->setCellValue('G2', 'Eerste integratiepostzegel');
            $sheet->setCellValue('I2', 2026);
            $sheet->setCellValue('K2', '1/2');

            $sheet->setCellValue(
                'A3',
                'integration-postzegel-1'
            );

            $sheet->setCellValue('C3', '101');
            $sheet->setCellValue('E3', $this->country->slug);
            $sheet->setCellValue('F3', $this->country->iso_code);
            $sheet->setCellValue('G3', 'Tweede integratiepostzegel');
            $sheet->setCellValue('I3', 2026);
        }
    );

    assertLocalizedExchangeIntegrationException(
        fn () => app(CatalogEditionExchangeValidator::class)
            ->validate($this->filePath),
        $locale,
        'Dubbele :field in tabblad :sheet, rij :row',
        [
            'field' => 'exchange_stamp_id',
            'sheet' => 'Postzegels',
            'row' => 3,
        ],
        'Dubbele exchange_stamp_id in tabblad Postzegels, rij 3'
    );

    assertLocalizedExchangeIntegrationDataUnchanged(
        $this->catalog,
        $this->edition,
        $this->originalCatalog,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog exchange integration locales');

test('een afwijkende catalogusnaam veroorzaakt een vertaalde exception', function (
    string $locale
) {
    modifyLocalizedExchangeIntegrationFile(
        $this->filePath,
        function ($spreadsheet) {
            $spreadsheet->getSheetByName('Catalogus')
                ->setCellValue(
                    'A2',
                    'Afwijkende testcatalogus'
                );
        }
    );

    assertLocalizedExchangeIntegrationException(
        fn () => app(CatalogEditionExchangeImporter::class)
            ->validateCatalog(
                $this->filePath,
                $this->catalog
            ),
        $locale,
        'De catalogusnaam in het Excel-bestand komt niet overeen met de geselecteerde catalogus.',
        [],
        'De catalogusnaam in het Excel-bestand komt niet overeen met de geselecteerde catalogus.'
    );

    assertLocalizedExchangeIntegrationDataUnchanged(
        $this->catalog,
        $this->edition,
        $this->originalCatalog,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog exchange integration locales');

test('een reeds bestaande cataloguseditie veroorzaakt een vertaalde exception', function (
    string $locale
) {
    assertLocalizedExchangeIntegrationException(
        fn () => app(CatalogEditionExchangeImporter::class)
            ->validateEditionDoesNotExist(
                $this->filePath,
                $this->catalog
            ),
        $locale,
        'Deze cataloguseditie bestaat al binnen de geselecteerde catalogus.',
        [],
        'Deze cataloguseditie bestaat al binnen de geselecteerde catalogus.'
    );

    assertLocalizedExchangeIntegrationDataUnchanged(
        $this->catalog,
        $this->edition,
        $this->originalCatalog,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog exchange integration locales');
