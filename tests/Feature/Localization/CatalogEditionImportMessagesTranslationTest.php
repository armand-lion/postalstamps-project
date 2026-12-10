<?php

use App\Exceptions\CatalogEditionExchangeException;
use App\Imports\Exchange\CatalogEditionExchangeImporter;
use App\Imports\Exchange\CatalogEditionExchangePreview;
use App\Imports\Exchange\CatalogEditionExchangeValidator;
use App\Models\Catalog;
use App\Models\CatalogChangeBatch;
use App\Models\CatalogChangeLog;
use App\Models\CatalogEdition;
use App\Models\StampCatalogEntry;
use App\Models\StampCatalogValue;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

dataset('catalog import expected messages', [
    'Nederlands' => [
        'nl',
        'Het Excel-bestand kan niet worden geopend.',
        'Er is een onverwachte fout opgetreden tijdens het verwerken van het Excel-bestand. Probeer het opnieuw.',
    ],
    'Engels' => [
        'en',
        'The Excel file cannot be opened.',
        'An unexpected error occurred while processing the Excel file. Please try again.',
    ],
    'Duits' => [
        'de',
        'Die Excel-Datei kann nicht geöffnet werden.',
        'Bei der Verarbeitung der Excel-Datei ist ein unerwarteter Fehler aufgetreten. Bitte versuchen Sie es erneut.',
    ],
    'Frans' => [
        'fr',
        'Impossible d’ouvrir le fichier Excel.',
        'Une erreur inattendue s’est produite lors du traitement du fichier Excel. Veuillez réessayer.',
    ],
    'Spaans' => [
        'es',
        'No se puede abrir el archivo Excel.',
        'Se ha producido un error inesperado al procesar el archivo Excel. Inténtalo de nuevo.',
    ],
]);

beforeEach(function () {
    Storage::fake('local');

    $this->user = User::factory()->create([
        'is_admin' => true,
        'timezone' => 'Europe/Amsterdam',
    ]);

    $this->actingAs($this->user);

    $this->catalog = Catalog::create([
        'name' => 'Testcatalogus meertalige import',
    ]);

    $this->edition = CatalogEdition::create([
        'catalog_id' => $this->catalog->id,
        'edition_name' => 'Editie 2026',
        'edition_year' => 2026,
    ]);

    $this->originalEdition = $this->edition
        ->refresh()
        ->getRawOriginal();

    $this->originalCounts = [
        CatalogEdition::class => CatalogEdition::count(),
        StampCatalogEntry::class => StampCatalogEntry::count(),
        StampCatalogValue::class => StampCatalogValue::count(),
        CatalogChangeBatch::class => CatalogChangeBatch::count(),
        CatalogChangeLog::class => CatalogChangeLog::count(),
    ];
});

function createLocalizedCatalogImportUpload(): UploadedFile
{
    $spreadsheet = new Spreadsheet;

    $spreadsheet->getActiveSheet()->setCellValue(
        'A1',
        'Testbestand'
    );

    $path = tempnam(
        sys_get_temp_dir(),
        'localized_catalog_import_'
    );

    if ($path === false) {
        throw new RuntimeException(
            'Kan tijdelijk testbestand niet aanmaken.'
        );
    }

    try {
        $writer = new Xlsx($spreadsheet);

        $writer->save($path);

        $content = file_get_contents($path);

        if ($content === false) {
            throw new RuntimeException(
                'Kan tijdelijk testbestand niet lezen.'
            );
        }

        return UploadedFile::fake()->createWithContent(
            'catalogus.xlsx',
            $content
        );
    } finally {
        $spreadsheet->disconnectWorksheets();

        unlink($path);
    }
}

function assertLocalizedCatalogImportDataUnchanged(
    CatalogEdition $edition,
    array $originalEdition,
    array $originalCounts
): void {
    expect($edition->refresh()->getRawOriginal())
        ->toBe($originalEdition);

    foreach ($originalCounts as $model => $count) {
        expect($model::count())->toBe($count);
    }
}

test('een verwachte uploadfout wordt in de gebruikerstaal getoond', function (
    string $locale,
    string $expectedMessage,
    string $technicalMessage
) {
    $file = createLocalizedCatalogImportUpload();

    $this->mock(
        CatalogEditionExchangeValidator::class,
        function ($mock) {
            $mock->shouldReceive('validate')
                ->once()
                ->andThrow(
                    new CatalogEditionExchangeException(
                        'Het Excel-bestand kan niet worden geopend.'
                    )
                );
        }
    );

    $createUrl = route(
        'backend.catalogs.editions.import.create',
        $this->catalog
    );

    $response = $this
        ->withSession(['locale' => $locale])
        ->from($createUrl)
        ->post(
            route(
                'backend.catalogs.editions.import.store',
                $this->catalog
            ),
            ['file' => $file]
        );

    $response
        ->assertRedirect($createUrl)
        ->assertSessionHasErrors([
            'file' => $expectedMessage,
        ])
        ->assertSessionMissing('success')
        ->assertSessionMissing('catalog_edition_import');

    expect(
        Storage::disk('local')->allFiles(
            'catalog-edition-imports'
        )
    )->toBe([]);

    assertLocalizedCatalogImportDataUnchanged(
        $this->edition,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog import expected messages');

test('een technische uploadfout toont uitsluitend een veilige vertaalde melding', function (
    string $locale,
    string $expectedMessage,
    string $technicalMessage
) {
    $file = createLocalizedCatalogImportUpload();

    $internalMessage = 'Interne technische uploadfout: vertrouwelijke details.';

    $this->mock(
        CatalogEditionExchangeValidator::class,
        function ($mock) use ($internalMessage) {
            $mock->shouldReceive('validate')
                ->once()
                ->andThrow(
                    new RuntimeException($internalMessage)
                );
        }
    );

    $createUrl = route(
        'backend.catalogs.editions.import.create',
        $this->catalog
    );

    $response = $this
        ->withSession(['locale' => $locale])
        ->from($createUrl)
        ->post(
            route(
                'backend.catalogs.editions.import.store',
                $this->catalog
            ),
            ['file' => $file]
        );

    $response
        ->assertRedirect($createUrl)
        ->assertSessionHasErrors([
            'file' => $technicalMessage,
        ])
        ->assertSessionMissing('success')
        ->assertSessionMissing('catalog_edition_import');

    expect(session('errors')->get('file'))
        ->toBe([$technicalMessage])
        ->not->toContain($internalMessage);

    expect(
        Storage::disk('local')->allFiles(
            'catalog-edition-imports'
        )
    )->toBe([]);

    assertLocalizedCatalogImportDataUnchanged(
        $this->edition,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog import expected messages');

test('een verwachte previewfout wordt in de gebruikerstaal getoond', function (
    string $locale,
    string $expectedMessage,
    string $technicalMessage
) {
    $path = 'catalog-edition-imports/test-preview.xlsx';

    $content = 'Oorspronkelijke tijdelijke importgegevens';

    Storage::disk('local')->put($path, $content);

    $import = [
        'user_id' => $this->user->id,
        'catalog_id' => $this->catalog->id,
        'file_path' => $path,
    ];

    $this->mock(
        CatalogEditionExchangePreview::class,
        function ($mock) use ($path) {
            $mock->shouldReceive('getPreview')
                ->once()
                ->with(Storage::disk('local')->path($path))
                ->andThrow(
                    new CatalogEditionExchangeException(
                        'Het Excel-bestand kan niet worden geopend.'
                    )
                );
        }
    );

    $response = $this
        ->withSession([
            'locale' => $locale,
            'catalog_edition_import' => $import,
        ])
        ->get(
            route(
                'backend.catalogs.editions.import.preview',
                $this->catalog
            )
        );

    $response
        ->assertRedirect(
            route(
                'backend.catalogs.editions.import.create',
                $this->catalog
            )
        )
        ->assertSessionHasErrors([
            'file' => $expectedMessage,
        ])
        ->assertSessionHas(
            'catalog_edition_import',
            $import
        )
        ->assertSessionMissing('success');

    Storage::disk('local')->assertExists($path);

    expect(Storage::disk('local')->get($path))
        ->toBe($content);

    assertLocalizedCatalogImportDataUnchanged(
        $this->edition,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog import expected messages');

test('een technische previewfout toont uitsluitend een veilige vertaalde melding', function (
    string $locale,
    string $expectedMessage,
    string $technicalMessage
) {
    $path = 'catalog-edition-imports/test-preview.xlsx';

    $content = 'Oorspronkelijke tijdelijke importgegevens';

    Storage::disk('local')->put($path, $content);

    $import = [
        'user_id' => $this->user->id,
        'catalog_id' => $this->catalog->id,
        'file_path' => $path,
    ];

    $internalMessage = 'Interne technische previewfout: vertrouwelijke details.';

    $this->mock(
        CatalogEditionExchangePreview::class,
        function ($mock) use ($path, $internalMessage) {
            $mock->shouldReceive('getPreview')
                ->once()
                ->with(Storage::disk('local')->path($path))
                ->andThrow(
                    new RuntimeException($internalMessage)
                );
        }
    );

    $response = $this
        ->withSession([
            'locale' => $locale,
            'catalog_edition_import' => $import,
        ])
        ->get(
            route(
                'backend.catalogs.editions.import.preview',
                $this->catalog
            )
        );

    $response
        ->assertRedirect(
            route(
                'backend.catalogs.editions.import.create',
                $this->catalog
            )
        )
        ->assertSessionHasErrors([
            'file' => $technicalMessage,
        ])
        ->assertSessionHas(
            'catalog_edition_import',
            $import
        )
        ->assertSessionMissing('success');

    expect(session('errors')->get('file'))
        ->toBe([$technicalMessage])
        ->not->toContain($internalMessage);

    Storage::disk('local')->assertExists($path);

    expect(Storage::disk('local')->get($path))
        ->toBe($content);

    assertLocalizedCatalogImportDataUnchanged(
        $this->edition,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog import expected messages');

test('een verwachte bevestigingsfout wordt vertaald en behoudt de tijdelijke import', function (
    string $locale,
    string $expectedMessage,
    string $technicalMessage
) {
    $path = 'catalog-edition-imports/test-confirm.xlsx';

    $content = 'Oorspronkelijke tijdelijke importgegevens';

    Storage::disk('local')->put($path, $content);

    $import = [
        'user_id' => $this->user->id,
        'catalog_id' => $this->catalog->id,
        'file_path' => $path,
    ];

    $this->mock(
        CatalogEditionExchangeImporter::class,
        function ($mock) {
            $mock->shouldReceive('importEdition')
                ->once()
                ->andThrow(
                    new CatalogEditionExchangeException(
                        'Het Excel-bestand kan niet worden geopend.'
                    )
                );
        }
    );

    $response = $this
        ->withSession([
            'locale' => $locale,
            'catalog_edition_import' => $import,
        ])
        ->post(
            route(
                'backend.catalogs.editions.import.confirm',
                $this->catalog
            ),
            ['import_mode' => 'merge']
        );

    $response
        ->assertRedirect(
            route(
                'backend.catalogs.editions.import.preview',
                $this->catalog
            )
        )
        ->assertSessionHasErrors([
            'file' => $expectedMessage,
        ])
        ->assertSessionHas(
            'catalog_edition_import',
            $import
        )
        ->assertSessionMissing('success');

    Storage::disk('local')->assertExists($path);

    expect(Storage::disk('local')->get($path))
        ->toBe($content);

    assertLocalizedCatalogImportDataUnchanged(
        $this->edition,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog import expected messages');

test('een technische bevestigingsfout wordt afgeschermd en behoudt de tijdelijke import', function (
    string $locale,
    string $expectedMessage,
    string $technicalMessage
) {
    $path = 'catalog-edition-imports/test-confirm.xlsx';

    $content = 'Oorspronkelijke tijdelijke importgegevens';

    Storage::disk('local')->put($path, $content);

    $import = [
        'user_id' => $this->user->id,
        'catalog_id' => $this->catalog->id,
        'file_path' => $path,
    ];

    $internalMessage = 'Interne technische importfout: vertrouwelijke details.';

    $this->mock(
        CatalogEditionExchangeImporter::class,
        function ($mock) use ($internalMessage) {
            $mock->shouldReceive('importEdition')
                ->once()
                ->andThrow(
                    new RuntimeException($internalMessage)
                );
        }
    );

    $response = $this
        ->withSession([
            'locale' => $locale,
            'catalog_edition_import' => $import,
        ])
        ->post(
            route(
                'backend.catalogs.editions.import.confirm',
                $this->catalog
            ),
            ['import_mode' => 'replace']
        );

    $response
        ->assertRedirect(
            route(
                'backend.catalogs.editions.import.preview',
                $this->catalog
            )
        )
        ->assertSessionHasErrors([
            'file' => $technicalMessage,
        ])
        ->assertSessionHas(
            'catalog_edition_import',
            $import
        )
        ->assertSessionMissing('success');

    expect(session('errors')->get('file'))
        ->toBe([$technicalMessage])
        ->not->toContain($internalMessage);

    Storage::disk('local')->assertExists($path);

    expect(Storage::disk('local')->get($path))
        ->toBe($content);

    assertLocalizedCatalogImportDataUnchanged(
        $this->edition,
        $this->originalEdition,
        $this->originalCounts
    );
})->with('catalog import expected messages');
