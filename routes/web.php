<?php

use App\Http\Controllers\Backend\CatalogController;
use App\Http\Controllers\Backend\CatalogEditionBulkEditController;
use App\Http\Controllers\Backend\CatalogEditionComparisonController;
use App\Http\Controllers\Backend\CatalogEditionCompletenessController;
use App\Http\Controllers\Backend\CatalogEditionController;
use App\Http\Controllers\Backend\CatalogEditionExportController;
use App\Http\Controllers\Backend\CatalogEditionHistoryController;
use App\Http\Controllers\Backend\CatalogEditionImportController;
use App\Http\Controllers\Backend\CatalogEditionReviewController;
use App\Http\Controllers\Backend\CollectibleController;
use App\Http\Controllers\Backend\CollectibleCopyController;
use App\Http\Controllers\Backend\CollectibleCopyImageController;
use App\Http\Controllers\Backend\CollectibleTypeController;
use App\Http\Controllers\Backend\CountryController;
use App\Http\Controllers\Backend\PersonalCollectionHistoryController;
use App\Http\Controllers\Backend\PersonalCopyBulkController;
use App\Http\Controllers\Backend\StampBulkEditController;
use App\Http\Controllers\Backend\StampCatalogValueReviewController;
use App\Http\Controllers\Backend\StampChangeHistoryController;
use App\Http\Controllers\Backend\StampController;
use App\Http\Controllers\Backend\StampCopyController;
use App\Http\Controllers\Backend\StampCopyImageController;
use App\Http\Controllers\Backend\StampCopyValuationController;
use App\Http\Controllers\Backend\StampImageController;
use App\Http\Controllers\Backend\StampSeriesController;
use App\Http\Controllers\Backend\ThemeController;
use App\Http\Controllers\Backend\WatermarkController;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Services\ApplicationLocaleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

// Language switcher route
Route::post('/language', function (
    Request $request,
    ApplicationLocaleService $localeService
) {
    $locale = $request->validate([
        'locale' => [
            'required',
            'string',
            'in:'.implode(',', ApplicationLocaleService::SUPPORTED_LOCALES),
        ],
    ])['locale'];

    $request->session()->put('locale', $locale);

    $localeService->apply($request);

    return redirect()->back()->withCookie(
        cookie(
            name: ApplicationLocaleService::COOKIE_NAME,
            value: $locale,
            minutes: ApplicationLocaleService::COOKIE_LIFETIME,
            path: '/',
            secure: config('session.secure') ?? $request->isSecure(),
            httpOnly: true,
            sameSite: 'lax',
        )
    );
})->name('language.switch');

// Dashboard and backend routes

// Route::middleware(['auth', 'verified'])->group(function () {   => tijdelijk verwijderd, omdat ik geen email verificatie wil hebben
Route::middleware(['auth'])->group(function () { //
    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::prefix('backend')
        ->name('backend.')
        ->group(function () {
            // Persoonlijke wijzigingsgeschiedenis
            Route::get('personal-collection/history', [PersonalCollectionHistoryController::class, 'index'])
                ->name('personal-collection.history.index');

            Route::get('personal-collection/history/{batch}', [PersonalCollectionHistoryController::class, 'show'])
                ->whereNumber('batch')
                ->name('personal-collection.history.show');

            // Wijzigingsgeschiedenis persoonlijk postzegelexemplaar
            Route::get('stamp-copies/{stampCopy}/history', [PersonalCollectionHistoryController::class, 'stampCopyHistory'])
                ->whereNumber('stampCopy')
                ->name('stamp-copies.history.index');

            // Landen beheren: uitsluitend administrators.
            Route::resource('countries', CountryController::class)
                ->except(['index', 'show'])
                ->middleware('admin');

            // Landen raadplegen: alle ingelogde gebruikers.
            Route::resource('countries', CountryController::class)
                ->only(['index', 'show']);

            // Thema's beheren: uitsluitend administrators.
            Route::resource('themes', ThemeController::class)
                ->except(['index', 'show'])
                ->middleware('admin');

            // Thema's raadplegen: alle ingelogde gebruikers.
            Route::resource('themes', ThemeController::class)
                ->only(['index', 'show']);

            // Watermerken beheren: uitsluitend administrators.
            Route::resource('watermarks', WatermarkController::class)
                ->except(['index', 'show'])
                ->middleware('admin');

            // Watermerken raadplegen: alle ingelogde gebruikers.
            Route::resource('watermarks', WatermarkController::class)
                ->only(['index', 'show']);

            // Bulkbewerking van algemene postzegelgegevens.
            Route::middleware(EnsureUserIsAdmin::class)->group(function () {
                Route::get(
                    'stamps/bulk-edit',
                    [StampBulkEditController::class, 'index']
                )->name('stamps.bulk-edit.index');

                Route::get(
                    'stamps/bulk-edit/selected',
                    [StampBulkEditController::class, 'selected']
                )->name('stamps.bulk-edit.selected');

                Route::get(
                    'stamps/bulk-edit/edit',
                    [StampBulkEditController::class, 'edit']
                )->name('stamps.bulk-edit.edit');

                Route::post(
                    'stamps/bulk-edit/preview',
                    [StampBulkEditController::class, 'preview']
                )->name('stamps.bulk-edit.preview');

                Route::get(
                    'stamps/bulk-edit/preview',
                    [StampBulkEditController::class, 'showPreview']
                )->name('stamps.bulk-edit.preview.show');

                Route::post(
                    'stamps/bulk-edit/preview/exclusion',
                    [StampBulkEditController::class, 'updateExclusion']
                )->name('stamps.bulk-edit.preview.exclusion');

                Route::post(
                    'stamps/bulk-edit/apply',
                    [StampBulkEditController::class, 'apply']
                )->name('stamps.bulk-edit.apply');

                Route::post(
                    'stamps/bulk-edit/selection',
                    [StampBulkEditController::class, 'updateSelection']
                )->name('stamps.bulk-edit.selection.update');

                Route::post(
                    'stamps/bulk-edit/selection/all-filtered',
                    [StampBulkEditController::class, 'selectAllFiltered']
                )->name('stamps.bulk-edit.selection.all-filtered');

                Route::delete(
                    'stamps/bulk-edit/selection',
                    [StampBulkEditController::class, 'clearSelection']
                )->name('stamps.bulk-edit.selection.clear');
            });

            // Algemene wijzigingsgeschiedenis van postzegels.
            Route::get(
                'stamps/history',
                [StampChangeHistoryController::class, 'index']
            )->name('stamps.history.index');

            Route::get(
                'stamps/history/{batch}',
                [StampChangeHistoryController::class, 'show']
            )->whereNumber('batch')->name('stamps.history.show');

            // Postzegels beheren: uitsluitend administrators.
            Route::resource('stamps', StampController::class)
                ->except(['index', 'show'])
                ->middleware('admin');

            // Postzegels raadplegen: alle ingelogde gebruikers.
            Route::resource('stamps', StampController::class)
                ->only(['index', 'show']);

            Route::patch(
                'stamp-catalog-values/{stampCatalogValue}/review',
                [StampCatalogValueReviewController::class, 'update']
            )
                ->middleware('admin')
                ->name('stamp-catalog-values.review');

            // Bulkselectie en bulkverwijdering persoonlijke postzegels.
            Route::post(
                'personal-collection/stamp-copies/selection',
                [PersonalCopyBulkController::class, 'selectStampCopies']
            )->name('personal-collection.stamp-copies.selection.add');

            Route::delete(
                'personal-collection/stamp-copies/selection',
                [PersonalCopyBulkController::class, 'deselectStampCopies']
            )->name('personal-collection.stamp-copies.selection.remove');

            Route::delete(
                'personal-collection/stamp-copies/bulk-delete',
                [PersonalCopyBulkController::class, 'destroyStampCopies']
            )->name('personal-collection.stamp-copies.bulk-destroy');

            // Bulkselectie en bulkverwijdering persoonlijke verzamelobjecten.
            Route::post(
                'personal-collection/collectible-copies/selection',
                [PersonalCopyBulkController::class, 'selectCollectibleCopies']
            )->name('personal-collection.collectible-copies.selection.add');

            Route::delete(
                'personal-collection/collectible-copies/selection',
                [PersonalCopyBulkController::class, 'deselectCollectibleCopies']
            )->name('personal-collection.collectible-copies.selection.remove');

            Route::delete(
                'personal-collection/collectible-copies/bulk-delete',
                [PersonalCopyBulkController::class, 'destroyCollectibleCopies']
            )->name('personal-collection.collectible-copies.bulk-destroy');

            Route::resource('stamp-copies', StampCopyController::class)
                ->parameters(['stamp-copies' => 'stampCopy']);

            Route::resource('stamp-copies.images', StampCopyImageController::class)
                ->only(['show', 'store', 'update', 'destroy'])
                ->parameters(['stamp-copies' => 'stampCopy']);

            Route::resource('stamp-copies.valuations', StampCopyValuationController::class)
                ->only(['store', 'update', 'destroy'])
                ->parameters([
                    'stamp-copies' => 'stampCopy',
                    'valuations' => 'valuation',
                ]);

            // Verzamelobjecten beheren: uitsluitend administrators.
            Route::resource('collectibles', CollectibleController::class)
                ->except(['index', 'show'])
                ->middleware('admin');

            // Verzamelobjecten raadplegen: alle ingelogde gebruikers.
            Route::resource('collectibles', CollectibleController::class)
                ->only(['index', 'show']);

            // Wijzigingsgeschiedenis overig persoonlijk verzamelexemplaar
            Route::get('collectible-copies/{collectibleCopy}/history', [PersonalCollectionHistoryController::class, 'collectibleCopyHistory'])
                ->whereNumber('collectibleCopy')
                ->name('collectible-copies.history.index');

            Route::resource('collectible-copies', CollectibleCopyController::class)
                ->only(['index', 'create', 'store', 'edit', 'update', 'destroy'])
                ->parameters(['collectible-copies' => 'collectibleCopy']);

            Route::resource('collectible-copies.images', CollectibleCopyImageController::class)
                ->only(['show', 'store', 'update', 'destroy'])
                ->parameters(['collectible-copies' => 'collectibleCopy']);

            // Verzamelobjecttypen beheren: uitsluitend administrators.
            Route::resource('collectible-types', CollectibleTypeController::class)
                ->except(['index', 'show'])
                ->parameters(['collectible-types' => 'collectibleType'])
                ->middleware('admin');

            // Verzamelobjecttypen raadplegen: alle ingelogde gebruikers.
            Route::resource('collectible-types', CollectibleTypeController::class)
                ->only(['index'])
                ->parameters(['collectible-types' => 'collectibleType']);

            // Postzegelseries dynamisch ophalen op basis van land en uitgiftejaar.
            Route::get('stamp-series/lookup', [StampSeriesController::class, 'lookup'])
                ->name('stamp-series.lookup');

            // Postzegelseries beheren: uitsluitend administrators.
            Route::resource('stamp-series', StampSeriesController::class)
                ->except(['index', 'show'])
                ->middleware('admin');

            // Postzegelseries raadplegen: alle ingelogde gebruikers.
            Route::resource('stamp-series', StampSeriesController::class)
                ->only(['index', 'show']);

            // Catalogi beheren: uitsluitend administrators.
            Route::resource('catalogs', CatalogController::class)
                ->except(['index', 'show'])
                ->middleware('admin');

            // Catalogi raadplegen: alle ingelogde gebruikers.
            Route::resource('catalogs', CatalogController::class)
                ->only(['index', 'show']);

            // Algemeen overzicht van catalogusedities
            Route::get('catalog-editions', [CatalogEditionController::class, 'all'])
                ->name('catalog-editions.index');

            Route::resource('stamps.images', StampImageController::class)
                ->only(['store', 'update', 'destroy'])
                ->middleware('admin');

            // Catalogusedities

            // Dashboard voor de volledigheid van catalogusgegevens.
            Route::get(
                'catalogs/{catalog}/editions/{edition}/completeness',
                [CatalogEditionCompletenessController::class, 'index']
            )->name('catalogs.editions.completeness');

            // Overzicht van cataloguswaarden die nog gecontroleerd moeten worden.
            Route::get(
                'catalogs/{catalog}/editions/{edition}/review',
                [CatalogEditionReviewController::class, 'index']
            )
                ->middleware('admin')
                ->name('catalogs.editions.review');

            // Bulkbewerking van catalogusnummers en cataloguswaarden.
            // Uitsluitend toegankelijk voor administrators.
            Route::middleware('admin')->group(function () {
                Route::get(
                    'catalogs/{catalog}/editions/{edition}/bulk-edit',
                    [CatalogEditionBulkEditController::class, 'edit']
                )->name('catalogs.editions.bulk-edit');

                Route::patch(
                    'catalogs/{catalog}/editions/{edition}/bulk-edit',
                    [CatalogEditionBulkEditController::class, 'update']
                )->name('catalogs.editions.bulk-update');
            });

            // Excel-export van een cataloguseditie.
            Route::get(
                'catalogs/{catalog}/editions/{edition}/export/excel',
                [CatalogEditionExportController::class, 'exportExcel']
            )->name('catalogs.editions.export.excel');

            // Excel-import van een cataloguseditie.
            // Alleen beheerders mogen de importpagina openen en bestanden uploaden.
            Route::middleware(EnsureUserIsAdmin::class)->group(function () {
                Route::get(
                    'catalogs/{catalog}/editions/import',
                    [CatalogEditionImportController::class, 'create']
                )->name('catalogs.editions.import.create');

                Route::post(
                    'catalogs/{catalog}/editions/import',
                    [CatalogEditionImportController::class, 'store']
                )->name('catalogs.editions.import.store');

                // Voorbeeldweergave van een gevalideerd Excel-importbestand.
                Route::get(
                    'catalogs/{catalog}/editions/import/preview',
                    [CatalogEditionImportController::class, 'preview']
                )->name('catalogs.editions.import.preview');

                // Bevestig en start de definitieve Excel-import.
                Route::post(
                    'catalogs/{catalog}/editions/import/confirm',
                    [CatalogEditionImportController::class, 'confirm']
                )->name('catalogs.editions.import.confirm');
            });

            // Vergelijking van twee catalogusedities.
            Route::get(
                'catalogs/{catalog}/editions/compare',
                [CatalogEditionComparisonController::class, 'index']
            )->name('catalogs.editions.compare');

            // Overzicht van de wijzigingsgeschiedenis van een cataloguseditie.
            Route::get(
                'catalogs/{catalog}/editions/{edition}/history',
                [CatalogEditionHistoryController::class, 'index']
            )->name('catalogs.editions.history.index');

            // Details van een geschiedenisbatch.
            Route::get(
                'catalogs/{catalog}/editions/{edition}/history/{batch}',
                [CatalogEditionHistoryController::class, 'show']
            )->name('catalogs.editions.history.show');

            // Catalogusedities beheren: uitsluitend administrators.
            Route::resource('catalogs.editions', CatalogEditionController::class)
                ->except(['index', 'show'])
                ->middleware('admin');

            // Catalogusedities raadplegen: alle ingelogde gebruikers.
            Route::resource('catalogs.editions', CatalogEditionController::class)
                ->only(['index', 'show']);
        });
});

require __DIR__.'/settings.php';
