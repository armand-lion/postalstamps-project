<?php

namespace App\Http\Controllers\Backend;

use App\Enums\PersonalCollectionOperation;
use App\Http\Controllers\Controller;
use App\Models\AcquisitionMethod;
use App\Models\Catalog;
use App\Models\CatalogEdition;
use App\Models\Condition;
use App\Models\Country;
use App\Models\Currency;
use App\Models\GumCondition;
use App\Models\Stamp;
use App\Models\StampCatalogEntry;
use App\Models\StampCopy;
use App\Models\Watermark;
use App\Services\PersonalCollectionChangeHistoryService;
use App\Services\PersonalCopyBulkSelectionService;
use App\Services\PersonalCopyDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class StampCopyController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): View
    {
        // Standaardcataloguseditie van de ingelogde gebruiker.
        /** @var CatalogEdition|null $defaultCatalogEdition */
        $defaultCatalogEdition = auth()->user()
            ->defaultCatalogEdition()
            ->with('catalog')
            ->first();

        // Beschikbare catalogi voor het filter.
        $catalogs = Catalog::query()
            ->orderBy('name')
            ->get();

        // Beschikbare landen voor het filter.
        $countries = Country::query()
            ->with('translations')
            ->orderBy('id')
            ->get();

        // Beschikbare condities voor het filter.
        $conditions = Condition::query()
            ->with('translations')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        // Beschikbare catalogusedities voor het filter.
        $catalogEditions = CatalogEdition::with('catalog')
            ->orderByDesc('edition_year')
            ->get();

        // Bepaal de actieve cataloguseditie voor het overzicht.
        $selectedCatalogId = request('catalog_id');
        $selectedCatalogEditionId = request('catalog_edition_id');

        if (
            ! request()->has('catalog_id') &&
            ! request()->has('catalog_edition_id')
        ) {
            // Zonder filters gebruiken we de standaardcataloguseditie.
            $activeCatalogEditionId = $defaultCatalogEdition?->id;
        } elseif (
            $selectedCatalogEditionId !== null &&
            $selectedCatalogEditionId !== ''
        ) {
            /** @var CatalogEdition|null $selectedEdition */
            // Een expliciet geselecteerde cataloguseditie heeft voorrang.
            $selectedEdition = $catalogEditions->firstWhere(
                'id',
                $selectedCatalogEditionId
            );

            // Controleer of de editie bij de gekozen catalogus hoort.
            $activeCatalogEditionId = $selectedEdition &&
                (
                    ! $selectedCatalogId ||
                    (string) $selectedEdition->catalog_id === (string) $selectedCatalogId
                )
                    ? $selectedEdition->id
                    : null;
        } else {
            // Er is geen specifieke cataloguseditie geselecteerd.
            $activeCatalogEditionId = null;
        }

        $stampCopies = auth()->user()->stampCopies()->with([
            'stamp.country',
            'stamp.series',
            'stamp.translations',
            'stamp.images',
            'images',
            'stamp.catalogEntries.catalogEdition.catalog',
            'stamp.catalogEntries.values.condition',
            'condition.translations',
        ])
            ->when(
                request()->filled('country_id'),
                function ($query) {
                    $query->whereHas('stamp', function ($stampQuery) {
                        $stampQuery->where(
                            'country_id',
                            request('country_id')
                        );
                    });
                }
            )
            ->when(
                request()->filled('issue_year'),
                function ($query) {
                    $query->whereHas('stamp', function ($stampQuery) {
                        $stampQuery->where(
                            'issue_year',
                            request('issue_year')
                        );
                    });
                }
            )
            ->when(
                request()->filled('condition_id'),
                function ($query) {
                    $query->where(
                        'condition_id',
                        request('condition_id')
                    );
                }
            )
            ->when(
                request()->filled('search'),
                function ($query) use ($activeCatalogEditionId, $selectedCatalogId) {
                    $search = trim(request('search'));

                    $query->whereHas('stamp', function ($stampQuery) use ($search, $activeCatalogEditionId, $selectedCatalogId) {
                        $stampQuery->where(function ($searchQuery) use ($search, $activeCatalogEditionId, $selectedCatalogId) {

                            // Zoeken op oorspronkelijke postzegelnaam.
                            $searchQuery->where('name', 'like', "%{$search}%")

                                // Zoeken binnen alle beschikbare vertalingen.
                                ->orWhereHas('translations', function ($translationQuery) use ($search) {
                                    $translationQuery->where('name', 'like', "%{$search}%");
                                });

                            // Zoeken op catalogusnummer binnen de geselecteerde catalogus en editie.
                            $searchQuery->orWhereHas(
                                'catalogEntries',
                                function ($entryQuery) use ($search, $activeCatalogEditionId, $selectedCatalogId) {
                                    $entryQuery->where('catalog_number', 'like', "%{$search}%");

                                    // Alleen zoeken binnen de actieve cataloguseditie, indien geselecteerd.
                                    if ($activeCatalogEditionId !== null) {
                                        $entryQuery->where(
                                            'catalog_edition_id',
                                            $activeCatalogEditionId
                                        );
                                    }

                                    // Alleen zoeken binnen de geselecteerde catalogus, indien opgegeven.
                                    if ($selectedCatalogId !== null && $selectedCatalogId !== '') {
                                        $entryQuery->whereHas(
                                            'catalogEdition',
                                            function ($editionQuery) use ($selectedCatalogId) {
                                                $editionQuery->where('catalog_id', $selectedCatalogId);
                                            }
                                        );
                                    }
                                }
                            );
                        });
                    });
                }
            )
            ->when(
                $selectedCatalogId !== null && $selectedCatalogId !== '',
                function ($query) use ($selectedCatalogId) {
                    $query->whereHas(
                        'stamp.catalogEntries.catalogEdition',
                        function ($editionQuery) use ($selectedCatalogId) {
                            $editionQuery->where('catalog_id', $selectedCatalogId);
                        }
                    );
                }
            )
            ->when(
                $activeCatalogEditionId !== null || request()->filled('catalog_edition_id'),
                function ($query) use ($activeCatalogEditionId) {
                    if ($activeCatalogEditionId === null) {
                        $query->whereRaw('1 = 0');

                        return;
                    }

                    $query->whereHas(
                        'stamp.catalogEntries',
                        function ($entryQuery) use ($activeCatalogEditionId) {
                            $entryQuery->where(
                                'catalog_edition_id',
                                $activeCatalogEditionId
                            );
                        }
                    );
                }
            )
            ->when(
                request('sort') === 'name_asc',
                fn ($query) => $query->orderBy(
                    Stamp::select('name')
                        ->whereColumn('stamps.id', 'stamp_copies.stamp_id')
                        ->limit(1),
                    'asc'
                )
            )
            ->when(
                request('sort') === 'name_desc',
                fn ($query) => $query->orderBy(
                    Stamp::select('name')
                        ->whereColumn('stamps.id', 'stamp_copies.stamp_id')
                        ->limit(1),
                    'desc'
                )
            )
            ->when(
                request('sort') === 'year_asc',
                fn ($query) => $query->orderBy(
                    Stamp::select('issue_year')
                        ->whereColumn('stamps.id', 'stamp_copies.stamp_id')
                        ->limit(1),
                    'asc'
                )
            )
            ->when(
                request('sort') === 'year_desc',
                fn ($query) => $query->orderBy(
                    Stamp::select('issue_year')
                        ->whereColumn('stamps.id', 'stamp_copies.stamp_id')
                        ->limit(1),
                    'desc'
                )
            )
            ->when(
                request('sort') === 'catalog_asc' && $activeCatalogEditionId !== null,
                function ($query) use ($activeCatalogEditionId) {
                    $catalogNumber = StampCatalogEntry::query()
                        ->select('catalog_number')
                        ->whereColumn('stamp_catalog_entries.stamp_id', 'stamp_copies.stamp_id')
                        ->where('catalog_edition_id', $activeCatalogEditionId)
                        ->limit(1);
                    // Bepaal de cataloguspositie van de serie.
                    // Losse postzegels behouden hun eigen catalogusnummer.
                    $seriesPosition = '
                        COALESCE(
                            (
                                SELECT MIN(CAST(series_entries.catalog_number AS UNSIGNED))
                                FROM stamps AS series_stamps
                                INNER JOIN stamp_catalog_entries AS series_entries
                                    ON series_entries.stamp_id = series_stamps.id
                                WHERE series_stamps.stamp_series_id = (
                                    SELECT current_stamp.stamp_series_id
                                    FROM stamps AS current_stamp
                                    WHERE current_stamp.id = stamp_copies.stamp_id
                                )
                                AND series_stamps.stamp_series_id IS NOT NULL
                                AND series_stamps.parent_stamp_id IS NULL
                                AND series_entries.catalog_edition_id = ?
                                AND SUBSTR(series_entries.catalog_number, 1, 1) BETWEEN \'0\' AND \'9\'
                            ),
                            CAST((
                                SELECT own_entry.catalog_number
                                FROM stamp_catalog_entries AS own_entry
                                WHERE own_entry.stamp_id = stamp_copies.stamp_id
                                AND own_entry.catalog_edition_id = ?
                                LIMIT 1
                            ) AS UNSIGNED)
                        )
                    ';
                    $query
                        ->orderByRaw($seriesPosition.' ASC', [$activeCatalogEditionId, $activeCatalogEditionId])
                        ->orderByRaw(
                            '(SELECT parent_stamp_id
                            FROM stamps
                            WHERE stamps.id = stamp_copies.stamp_id
                            LIMIT 1) IS NOT NULL ASC'
                        )
                        ->orderByRaw(
                            '(SELECT catalog_number FROM stamp_catalog_entries
                            WHERE stamp_catalog_entries.stamp_id = stamp_copies.stamp_id
                            AND catalog_edition_id = ?
                            LIMIT 1) IS NULL ASC',
                            [$activeCatalogEditionId]
                        )
                        ->orderByRaw(
                            "CASE
                                WHEN SUBSTR((
                                    SELECT catalog_number
                                    FROM stamp_catalog_entries
                                    WHERE stamp_catalog_entries.stamp_id = stamp_copies.stamp_id
                                    AND catalog_edition_id = ?
                                    LIMIT 1
                                ), 1, 1) BETWEEN '0' AND '9'
                                THEN 0
                                ELSE 1
                            END ASC",
                            [$activeCatalogEditionId]
                        )
                        ->orderByRaw(
                            'CAST((SELECT catalog_number FROM stamp_catalog_entries
                            WHERE stamp_catalog_entries.stamp_id = stamp_copies.stamp_id
                            AND catalog_edition_id = ?
                            LIMIT 1) AS UNSIGNED) ASC',
                            [$activeCatalogEditionId]
                        )
                        ->orderBy($catalogNumber, 'asc');
                }
            )
            ->when(
                request('sort') === 'catalog_desc' && $activeCatalogEditionId !== null,
                function ($query) use ($activeCatalogEditionId) {
                    $catalogNumber = StampCatalogEntry::query()
                        ->select('catalog_number')
                        ->whereColumn('stamp_catalog_entries.stamp_id', 'stamp_copies.stamp_id')
                        ->where('catalog_edition_id', $activeCatalogEditionId)
                        ->limit(1);

                    $query
                        ->orderByRaw(
                            '(SELECT catalog_number FROM stamp_catalog_entries
                  WHERE stamp_catalog_entries.stamp_id = stamp_copies.stamp_id
                  AND catalog_edition_id = ?
                  LIMIT 1) IS NULL ASC',
                            [$activeCatalogEditionId]
                        )
                        ->orderByRaw(
                            'CAST((SELECT catalog_number FROM stamp_catalog_entries
                  WHERE stamp_catalog_entries.stamp_id = stamp_copies.stamp_id
                  AND catalog_edition_id = ?
                  LIMIT 1) AS UNSIGNED) DESC',
                            [$activeCatalogEditionId]
                        )
                        ->orderBy($catalogNumber, 'desc');
                }
            )
            ->when(
                ! in_array(request('sort'), [
                    'name_asc',
                    'name_desc',
                    'year_asc',
                    'year_desc',
                    'catalog_asc',
                    'catalog_desc',
                ], true),
                fn ($query) => $query->orderBy('created_at', 'desc')
            )
            ->orderBy('stamp_copies.id', 'desc');

        // Dezelfde gefilterde query gebruiken voor de tabel
        // en later voor de totale cataloguswaardering.
        $stampCopiesQuery = $stampCopies;

        // Bereken de totale cataloguswaarde van alle gefilterde exemplaren.
        $totalCatalogValues = [];

        // Cataloguswaarden per postzegelserie en valuta.
        $seriesCatalogValues = [];

        // Cataloguswaarden per land en valuta.
        $countryCatalogValues = [];

        if ($activeCatalogEditionId !== null) {
            $copiesForTotal = (clone $stampCopiesQuery)
                ->reorder()
                ->get();

            /** @var StampCopy $copy */
            foreach ($copiesForTotal as $copy) {
                $catalogEntry = $copy->stamp?->catalogEntries?->firstWhere(
                    'catalog_edition_id',
                    $activeCatalogEditionId
                );

                $catalogValue = $catalogEntry?->values?->firstWhere(
                    'condition_id',
                    $copy->condition_id
                );

                if ($catalogValue === null) {
                    continue;
                }

                $currency = $catalogValue->currency;

                $totalCatalogValues[$currency] = ($totalCatalogValues[$currency] ?? 0)
                    + ((float) $catalogValue->catalog_value * $copy->quantity);

                // Bereken ook de cataloguswaarde per postzegelserie.
                $series = $copy->stamp->series;

                if ($series !== null) {
                    $seriesId = $series->id;

                    if (! isset($seriesCatalogValues[$seriesId])) {
                        $seriesCatalogValues[$seriesId] = [
                            'name' => $series->name,
                            'currencies' => [],
                        ];
                    }

                    $seriesCatalogValues[$seriesId]['currencies'][$currency] =
                        ($seriesCatalogValues[$seriesId]['currencies'][$currency] ?? 0)
                        + ((float) $catalogValue->catalog_value * $copy->quantity);
                }

                // Bereken ook de cataloguswaarde per land.
                $country = $copy->stamp->country;

                if ($country !== null) {
                    $countryId = $country->id;

                    if (! isset($countryCatalogValues[$countryId])) {
                        $countryCatalogValues[$countryId] = [
                            'name' => $country->name,
                            'currencies' => [],
                        ];
                    }

                    $countryCatalogValues[$countryId]['currencies'][$currency] =
                        ($countryCatalogValues[$countryId]['currencies'][$currency] ?? 0)
                        + ((float) $catalogValue->catalog_value * $copy->quantity);
                }
            }
        }

        $stampCopies = $stampCopiesQuery
            ->paginate(20)
            ->withQueryString();

        // Haal de geselecteerde persoonlijke postzegelexemplaren op.
        $selectionService = app(PersonalCopyBulkSelectionService::class);

        $userId = (int) auth()->id();

        $selectedStampCopyIds = $selectionService->getSelectedStampCopyIds(
            $userId
        );

        $selectedStampCopyCount = count($selectedStampCopyIds);

        return view('backend.stamp-copies.index', compact(
            'stampCopies',
            'defaultCatalogEdition',
            'catalogs',
            'countries',
            'conditions',
            'catalogEditions',
            'activeCatalogEditionId',
            'totalCatalogValues',
            'seriesCatalogValues',
            'countryCatalogValues',
            'selectedStampCopyIds',
            'selectedStampCopyCount'
        ));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        // Laad landen voor het filter.
        $countries = Country::query()
            ->with('translations')
            ->orderBy('name')
            ->get();

        // Laad beschikbare uitgiftejaren.
        $issueYears = Stamp::query()
            ->whereNotNull('issue_year')
            ->distinct()
            ->orderByDesc('issue_year')
            ->pluck('issue_year');

        // Laad catalogi voor het filter.
        $catalogs = Catalog::query()
            ->orderBy('name')
            ->get();

        // Laad catalogusedities inclusief bijbehorende catalogus.
        $catalogEditions = CatalogEdition::query()
            ->with('catalog')
            ->orderByDesc('edition_year')
            ->orderBy('edition_name')
            ->get();

        // Laad postzegels inclusief hun cataloguskoppelingen.
        $stamps = Stamp::query()
            ->with('catalogEntries')
            ->orderBy('issue_year', 'desc')
            ->orderBy('name')
            ->get();

        // Laad actieve condities.
        $conditions = Condition::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return view('backend.stamp-copies.create', compact(
            'countries',
            'issueYears',
            'catalogs',
            'catalogEditions',
            'stamps',
            'conditions'
        ));
    }

    public function store(
        Request $request,
        PersonalCollectionChangeHistoryService $historyService
    ): RedirectResponse {
        $validated = $request->validate([
            'stamp_id' => ['required', 'integer', 'exists:stamps,id'],
            'condition_id' => ['required', 'integer', 'exists:conditions,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $user = $request->user();

        DB::transaction(function () use ($user, $validated, $historyService) {
            $batch = $historyService->createBatch(
                $user,
                PersonalCollectionOperation::Create
            );

            $stampCopy = $user->stampCopies()->create($validated);

            if (! $stampCopy->exists) {
                throw new RuntimeException(
                    'Het persoonlijke postzegelexemplaar kon niet worden aangemaakt.'
                );
            }

            $stampCopy->refresh();

            $historyService->recordCreation(
                $batch,
                $stampCopy,
                $stampCopy
            );

            $historyService->finalizeBatch($batch);
        });

        return redirect()
            ->route('backend.stamp-copies.index')
            ->with('success', __('Postzegel succesvol toegevoegd aan je verzameling.'));
    }

    /**
     * Display the specified resource.
     */
    public function show(StampCopy $stampCopy): View
    {
        abort_unless(
            $stampCopy->user_id === auth()->id(),
            404
        );

        $stampCopy->load([
            'stamp.country',
            'stamp.translations',
            'stamp.images',
            'stamp.catalogEntries.catalogEdition.catalog',
            'stamp.catalogEntries.values.condition.translations',
            'condition.translations',
            'images',
            'valuations',
        ]);

        $selectedWatermark = null;

        if ($stampCopy->watermark !== null && $stampCopy->watermark !== '') {
            $selectedWatermark = Watermark::query()
                ->where('country_id', $stampCopy->stamp->country_id)
                ->where('slug', $stampCopy->watermark)
                ->where('is_active', true)
                ->with('translations')
                ->first();
        }

        return view('backend.stamp-copies.show', compact(
            'stampCopy',
            'selectedWatermark'
        ));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(StampCopy $stampCopy): View
    {
        abort_unless(
            $stampCopy->user_id === auth()->id(),
            404
        );

        $stampCopy->load([
            'stamp.country',
            'stamp.translations',
            'condition.translations',
            'images',
            'valuations',
        ]);

        $conditions = Condition::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $gumConditions = GumCondition::query()
            ->where('is_active', true)
            ->with('translations')
            ->orderBy('sort_order')
            ->get();

        $watermarks = Watermark::query()
            ->where('country_id', $stampCopy->stamp->country_id)
            ->where('is_active', true)
            ->with('translations')
            ->orderBy('sort_order')
            ->get();

        $acquisitionMethods = AcquisitionMethod::query()
            ->where('is_active', true)
            ->with('translations')
            ->orderBy('sort_order')
            ->get();

        $currencies = Currency::query()
            ->where('is_active', true)
            ->with('translations')
            ->orderBy('sort_order')
            ->get();

        return view('backend.stamp-copies.edit', compact(
            'stampCopy',
            'conditions',
            'gumConditions',
            'watermarks',
            'acquisitionMethods',
            'currencies'
        ));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(
        Request $request,
        StampCopy $stampCopy,
        PersonalCollectionChangeHistoryService $historyService
    ): RedirectResponse {
        abort_unless(
            $stampCopy->user_id === auth()->id(),
            404
        );

        $validated = $request->validate([
            'condition_id' => ['required', 'integer', 'exists:conditions,id'],

            'quantity' => ['required', 'integer', 'min:1'],

            'acquisition_date' => ['nullable', 'date'],

            // Aankoopprijs en valuta
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],

            'purchase_currency' => ['nullable', 'string', 'size:3'],

            'acquisition_method' => [
                'nullable',
                'string',
                Rule::exists('acquisition_methods', 'slug')
                    ->where('is_active', true),
            ],

            'gum_condition' => [
                'nullable',
                'string',
                Rule::exists('gum_conditions', 'slug')
                    ->where('is_active', true),
            ],

            'watermark' => [
                'nullable',
                'string',
                'max:150',
            ],

            // Tanding
            'perforation' => ['nullable', 'string', 'max:255'],

            'is_variant' => ['sometimes', 'boolean'],

            'translations' => ['nullable', 'array'],

            'translations.nl.variant_description' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'translations.en.variant_description' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'translations.de.variant_description' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'translations.fr.variant_description' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'translations.es.variant_description' => [
                'nullable',
                'string',
                'max:2000',
            ],
        ]);

        // Bij een uitgevinkte checkbox wordt geen waarde meegestuurd.
        $validated['is_variant'] = $request->boolean('is_variant');

        // Haal de vertalingen uit de gevalideerde gegevens.
        // Deze worden apart opgeslagen in stamp_copy_translations.
        $translations = $validated['translations'] ?? [];

        unset($validated['translations']);

        // De bestaande variantbeschrijving blijft voorlopig behouden.
        // De meertalige beschrijvingen worden apart beheerd.
        unset($validated['variant_description']);

        $user = $request->user();

        DB::transaction(function () use (
            $request,
            $user,
            $stampCopy,
            $validated,
            $translations,
            $historyService
        ) {
            // Vergrendel het persoonlijke exemplaar.
            $lockedCopy = $user->stampCopies()
                ->whereKey($stampCopy->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // Valideer een gewijzigd watermerk op basis van het
            // actuele, vergrendelde persoonlijke exemplaar.
            if (
                array_key_exists('watermark', $validated)
                && $validated['watermark'] !== null
                && $validated['watermark'] !== $lockedCopy->watermark
            ) {
                $lockedCopy->load('stamp');

                $request->validate([
                    'watermark' => [
                        'required',
                        'string',
                        'max:150',
                        Rule::exists('watermarks', 'slug')
                            ->where('country_id', $lockedCopy->stamp->country_id)
                            ->where('is_active', true),
                    ],
                ]);
            }

            $batch = $historyService->createBatch(
                $user,
                PersonalCollectionOperation::Update
            );

            // Leg de oorspronkelijke gegevens vast.
            $before = $historyService->snapshot($lockedCopy);

            if (! $lockedCopy->update($validated)) {
                throw new RuntimeException(
                    'Het persoonlijke postzegelexemplaar kon niet worden bijgewerkt.'
                );
            }

            $lockedCopy->refresh();

            $historyService->recordUpdate(
                $batch,
                $lockedCopy,
                $lockedCopy,
                $before
            );

            // Registreer wijzigingen aan de meertalige variant beschrijvingen.
            if ($validated['is_variant']) {
                foreach (['nl', 'en', 'de', 'fr', 'es'] as $locale) {
                    $description = trim(
                        $translations[$locale]['variant_description'] ?? ''
                    );

                    $translation = $lockedCopy->translations()
                        ->where('locale', $locale)
                        ->lockForUpdate()
                        ->first();

                    $attributes = [
                        'variant_description' => $description !== '' ? $description : null,
                    ];

                    if ($translation === null) {
                        $translation = $lockedCopy->translations()->create([
                            'locale' => $locale,
                            ...$attributes,
                        ]);

                        if (! $translation->exists) {
                            throw new RuntimeException(
                                'De variantbeschrijving kon niet worden aangemaakt.'
                            );
                        }

                        $translation->refresh();

                        $historyService->recordCreation(
                            $batch,
                            $lockedCopy,
                            $translation
                        );
                    } else {
                        $translationBefore = $historyService->snapshot(
                            $translation
                        );

                        if (! $translation->update($attributes)) {
                            throw new RuntimeException(
                                'De variantbeschrijving kon niet worden bijgewerkt.'
                            );
                        }

                        $translation->refresh();

                        $historyService->recordUpdate(
                            $batch,
                            $lockedCopy,
                            $translation,
                            $translationBefore
                        );
                    }
                }
            }

            $historyService->finalizeBatch($batch);
        });

        return redirect()
            ->route('backend.stamp-copies.index')
            ->with('success', __('Postzegel succesvol bijgewerkt in je verzameling.'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(
        StampCopy $stampCopy,
        PersonalCopyDeletionService $deletionService
    ): RedirectResponse {
        abort_unless(
            $stampCopy->user_id === auth()->id(),
            404
        );

        $deletionService->delete($stampCopy, auth()->user());

        return redirect()
            ->route('backend.stamp-copies.index')
            ->with('success', __('Postzegel succesvol uit je verzameling verwijderd.'));
    }
}
