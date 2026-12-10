<?php

use App\Enums\PersonalCollectionChangeAction;
use App\Enums\PersonalCollectionCopyType;
use App\Enums\PersonalCollectionEntityType;
use App\Enums\PersonalCollectionOperation;
use App\Models\Collectible;
use App\Models\CollectibleCopy;
use App\Models\CollectibleType;
use App\Models\Country;
use App\Models\PersonalCollectionChangeBatch;
use App\Models\Stamp;
use App\Models\StampCopy;
use App\Models\User;

beforeEach(function () {
    app()->setLocale('nl');

    $this->owner = User::factory()->create([
        'is_admin' => false,
    ]);

    $this->otherUser = User::factory()->create([
        'is_admin' => false,
    ]);

    $this->administrator = User::factory()->create([
        'is_admin' => true,
    ]);

    $this->country = Country::factory()->create();

    $this->stamp = Stamp::factory()->create([
        'country_id' => $this->country->id,
        'name' => 'Persoonlijke geschiedenispostzegel',
        'issue_year' => 2026,
    ]);

    $this->stampCopy = StampCopy::create([
        'user_id' => $this->owner->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $this->collectibleType = CollectibleType::create([
        'slug' => 'fdc',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->collectible = Collectible::create([
        'collectible_type_id' => $this->collectibleType->id,
        'country_id' => $this->country->id,
        'name' => 'Persoonlijk geschiedenisverzamelobject',
        'issue_year' => 2026,
    ]);

    $this->collectibleCopy = CollectibleCopy::create([
        'user_id' => $this->owner->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $this->createBatch = function (
        User $user,
        array $attributes = []
    ) {
        return $user->personalCollectionChangeBatches()->create(
            array_replace([
                'operation' => PersonalCollectionOperation::Update,
                'description' => 'Persoonlijke historische testbewerking',
                'copy_count' => 1,
            ], $attributes)
        );
    };

    $this->createLog = function (
        PersonalCollectionChangeBatch $batch,
        array $attributes = []
    ) {
        return $batch->logs()->create(
            array_replace([
                'copy_type' => PersonalCollectionCopyType::StampCopy,
                'copy_id' => $this->stampCopy->id,
                'object_id' => $this->stamp->id,
                'object_name' => 'Historische postzegelnaam',
                'entity_type' => PersonalCollectionEntityType::Copy,
                'entity_id' => $this->stampCopy->id,
                'action' => PersonalCollectionChangeAction::Updated,
                'old_values' => [
                    'quantity' => 1,
                ],
                'new_values' => [
                    'quantity' => 2,
                ],
            ], $attributes)
        );
    };

    $this->createCollectibleLog = function (
        PersonalCollectionChangeBatch $batch,
        array $attributes = []
    ) {
        return ($this->createLog)(
            $batch,
            array_replace([
                'copy_type' => PersonalCollectionCopyType::CollectibleCopy,
                'copy_id' => $this->collectibleCopy->id,
                'object_id' => $this->collectible->id,
                'object_name' => 'Historische verzamelobjectnaam',
                'entity_id' => $this->collectibleCopy->id,
            ], $attributes)
        );
    };
});

/*
|--------------------------------------------------------------------------
| Algemeen geschiedenisoverzicht
|--------------------------------------------------------------------------
*/

test('een gebruiker kan zijn persoonlijke geschiedenisoverzicht openen', function () {
    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertViewIs('backend.personal-collection.history.index')
        ->assertSee('Persoonlijke wijzigingsgeschiedenis');
});

test('een leeg persoonlijk geschiedenisoverzicht toont een passende melding', function () {
    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertSee('Er is nog geen wijzigingsgeschiedenis beschikbaar.')
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->total() === 0
        );
});

test('een gebruiker ziet zijn eigen persoonlijke wijzigingsbatches', function () {
    $batch = ($this->createBatch)($this->owner, [
        'description' => 'Eigen historische wijzigingsbatch',
    ]);

    ($this->createLog)($batch);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertSee('Eigen historische wijzigingsbatch')
        ->assertSee($batch->operation->label())
        ->assertSee(
            route('backend.personal-collection.history.show', $batch->id),
            false
        )
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->total() === 1
                && $batches->first()->id === $batch->id
        );
});

test('het persoonlijke overzicht bevat geen wijzigingsbatches van andere gebruikers', function () {
    ($this->createBatch)($this->owner, [
        'description' => 'Eigen persoonlijke geschiedenis',
    ]);

    ($this->createBatch)($this->otherUser, [
        'description' => 'Vertrouwelijke geschiedenis andere gebruiker',
    ]);

    ($this->createBatch)($this->administrator, [
        'description' => 'Vertrouwelijke administratorgeschiedenis',
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertSee('Eigen persoonlijke geschiedenis')
        ->assertDontSee('Vertrouwelijke geschiedenis andere gebruiker')
        ->assertDontSee('Vertrouwelijke administratorgeschiedenis')
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->total() === 1
        );
});

test('een administrator ziet uitsluitend zijn eigen persoonlijke geschiedenis', function () {
    ($this->createBatch)($this->administrator, [
        'description' => 'Eigen administratorbatch',
    ]);

    ($this->createBatch)($this->owner, [
        'description' => 'Afgeschermde gebruikersbatch',
    ]);

    $this->actingAs($this->administrator)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertSee('Eigen administratorbatch')
        ->assertDontSee('Afgeschermde gebruikersbatch')
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->total() === 1
        );
});

test('het persoonlijke overzicht toont de juiste aantallen exemplaren en wijzigingen', function () {
    $batch = ($this->createBatch)($this->owner, [
        'operation' => PersonalCollectionOperation::BulkUpdate,
        'copy_count' => 2,
    ]);

    ($this->createLog)($batch);
    ($this->createLog)($batch, [
        'entity_type' => PersonalCollectionEntityType::Image,
    ]);
    ($this->createCollectibleLog)($batch);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertViewHas('batches', function ($batches) use ($batch) {
            $result = $batches->first();

            return $result->id === $batch->id
                && (int) $result->copy_count === 2
                && (int) $result->logs_count === 3;
        });
});

test('persoonlijke wijzigingsbatches worden chronologisch aflopend gesorteerd', function () {
    $older = ($this->createBatch)($this->owner);
    $newer = ($this->createBatch)($this->owner);
    $oldest = ($this->createBatch)($this->owner);

    $older->forceFill([
        'created_at' => '2026-06-15 12:00:00',
    ])->save();

    $newer->forceFill([
        'created_at' => '2026-06-16 12:00:00',
    ])->save();

    $oldest->forceFill([
        'created_at' => '2026-06-14 12:00:00',
    ])->save();

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->getCollection()->pluck('id')->all()
                === [$newer->id, $older->id, $oldest->id]
        );
});

test('persoonlijke batches met hetzelfde tijdstip worden aflopend op id gesorteerd', function () {
    $first = ($this->createBatch)($this->owner);
    $second = ($this->createBatch)($this->owner);
    $third = ($this->createBatch)($this->owner);

    foreach ([$first, $second, $third] as $batch) {
        $batch->forceFill([
            'created_at' => '2026-06-15 12:00:00',
        ])->save();
    }

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->getCollection()->pluck('id')->all()
                === [$third->id, $second->id, $first->id]
        );
});

test('het persoonlijke geschiedenisoverzicht bevat maximaal 25 batches per pagina', function () {
    for ($index = 1; $index <= 26; $index++) {
        ($this->createBatch)($this->owner, [
            'description' => 'Paginering batch '.$index,
        ]);
    }

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->total() === 26
                && $batches->count() === 25
                && $batches->perPage() === 25
                && $batches->lastPage() === 2
        );

    $this->get(route('backend.personal-collection.history.index', [
        'page' => 2,
    ]))
        ->assertOk()
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->count() === 1
                && $batches->currentPage() === 2
        );
});

/*
|--------------------------------------------------------------------------
| Detailpagina persoonlijke wijzigingsbatch
|--------------------------------------------------------------------------
*/

test('een gebruiker kan zijn eigen persoonlijke wijzigingsbatch bekijken', function () {
    $batch = ($this->createBatch)($this->owner, [
        'description' => 'Eigen historische detailbewerking',
    ]);

    ($this->createLog)($batch);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertViewIs('backend.personal-collection.history.show')
        ->assertSee('Details persoonlijke wijzigingsgeschiedenis')
        ->assertSee('Eigen historische detailbewerking')
        ->assertSee('Historische postzegelnaam')
        ->assertSee('Oude waarde')
        ->assertSee('Nieuwe waarde')
        ->assertSee('Aantal')
        ->assertSee('Gewijzigd');
});

test('een detailpagina toont alle wijzigingen van de geselecteerde batch', function () {
    $batch = ($this->createBatch)($this->owner, [
        'copy_count' => 2,
    ]);

    ($this->createLog)($batch, [
        'object_name' => 'Historische postzegel uit batch',
    ]);

    ($this->createCollectibleLog)($batch, [
        'object_name' => 'Historisch verzamelobject uit batch',
    ]);

    $otherBatch = ($this->createBatch)($this->owner);

    ($this->createLog)($otherBatch, [
        'object_name' => 'Object uit andere wijzigingsbatch',
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertSee('Historische postzegel uit batch')
        ->assertSee('Historisch verzamelobject uit batch')
        ->assertDontSee('Object uit andere wijzigingsbatch')
        ->assertViewHas(
            'logs',
            fn ($logs) => $logs->total() === 2
        );
});

test('een detailpagina toont de juiste batchtellers', function () {
    $batch = ($this->createBatch)($this->owner, [
        'copy_count' => 2,
    ]);

    ($this->createLog)($batch);
    ($this->createLog)($batch);
    ($this->createCollectibleLog)($batch);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertViewHas(
            'batch',
            fn ($result) => (int) $result->copy_count === 2
                && (int) $result->logs_count === 3
        );
});

test('een detailpagina behoudt de oorspronkelijk opgeslagen objectnaam', function () {
    $batch = ($this->createBatch)($this->owner);

    ($this->createLog)($batch, [
        'object_name' => 'Oorspronkelijk geregistreerde objectnaam',
    ]);

    $this->stamp->update([
        'name' => 'Later gewijzigde objectnaam',
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertSee('Oorspronkelijk geregistreerde objectnaam');
});

test('een detailpagina toont de oude en nieuwe historische veldwaarden', function () {
    $batch = ($this->createBatch)($this->owner);

    ($this->createLog)($batch, [
        'old_values' => [
            'notes' => 'Oorspronkelijke historische opmerking',
            'purchase_price' => '12.50',
        ],
        'new_values' => [
            'notes' => 'Gewijzigde historische opmerking',
            'purchase_price' => '18.75',
        ],
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertSee('Oorspronkelijke historische opmerking')
        ->assertSee('Gewijzigde historische opmerking')
        ->assertSee('12,50')
        ->assertSee('18,75')
        ->assertSee('Aankoopprijs');
});

test('historische nulwaarden en booleans zijn zichtbaar op de detailpagina', function () {
    $batch = ($this->createBatch)($this->owner);

    ($this->createLog)($batch, [
        'old_values' => [
            'purchase_price' => '0.00',
            'is_variant' => false,
        ],
        'new_values' => [
            'purchase_price' => '5.00',
            'is_variant' => true,
        ],
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertSee('0,00')
        ->assertSee('5,00')
        ->assertSee('Nee')
        ->assertSee('Ja');
});

test('een detailpagina ondersteunt alle historische entiteitstypen', function (
    PersonalCollectionEntityType $entityType
) {
    $batch = ($this->createBatch)($this->owner);

    ($this->createLog)($batch, [
        'entity_type' => $entityType,
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertSee($entityType->label());
})->with([
    PersonalCollectionEntityType::Copy,
    PersonalCollectionEntityType::Image,
    PersonalCollectionEntityType::Valuation,
    PersonalCollectionEntityType::Translation,
]);

test('een detailpagina ondersteunt alle historische wijzigingsacties', function (
    PersonalCollectionChangeAction $action
) {
    $batch = ($this->createBatch)($this->owner);

    ($this->createLog)($batch, [
        'action' => $action,
        'old_values' => $action === PersonalCollectionChangeAction::Created
            ? null
            : ['notes' => 'Oude historische waarde'],
        'new_values' => $action === PersonalCollectionChangeAction::Deleted
            ? null
            : ['notes' => 'Nieuwe historische waarde'],
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertSee($action->label())
        ->assertSee($action->badgeClasses(), false);
})->with([
    PersonalCollectionChangeAction::Created,
    PersonalCollectionChangeAction::Updated,
    PersonalCollectionChangeAction::Deleted,
]);

test('een detailpagina zonder wijzigingslogs toont een passende melding', function () {
    $batch = ($this->createBatch)($this->owner);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertSee('Geen wijzigingen beschikbaar.')
        ->assertViewHas(
            'logs',
            fn ($logs) => $logs->total() === 0
        );
});

test('een historische wijziging zonder veldwaarden toont een passende melding', function () {
    $batch = ($this->createBatch)($this->owner);

    ($this->createLog)($batch, [
        'old_values' => null,
        'new_values' => null,
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertSee('Geen historische veldwaarden beschikbaar.');
});

test('historische wijzigingslogs worden oplopend op id gesorteerd', function () {
    $batch = ($this->createBatch)($this->owner);

    $first = ($this->createLog)($batch);
    $second = ($this->createLog)($batch);
    $third = ($this->createLog)($batch);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertViewHas(
            'logs',
            fn ($logs) => $logs->getCollection()->pluck('id')->all()
                === [$first->id, $second->id, $third->id]
        );
});

test('een detailpagina bevat maximaal 50 wijzigingslogs per pagina', function () {
    $batch = ($this->createBatch)($this->owner);

    for ($index = 1; $index <= 51; $index++) {
        ($this->createLog)($batch, [
            'object_name' => 'Historische log '.$index,
        ]);
    }

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertViewHas(
            'logs',
            fn ($logs) => $logs->total() === 51
                && $logs->count() === 50
                && $logs->perPage() === 50
        )
        ->assertViewHas(
            'batch',
            fn ($result) => (int) $result->logs_count === 51
        );

    $this->get(route('backend.personal-collection.history.show', [
        'batch' => $batch->id,
        'page' => 2,
    ]))
        ->assertOk()
        ->assertViewHas(
            'logs',
            fn ($logs) => $logs->count() === 1
                && $logs->currentPage() === 2
        )
        ->assertSee('Historische log 51');
});

/*
|--------------------------------------------------------------------------
| Geschiedenis per persoonlijk exemplaar
|--------------------------------------------------------------------------
*/

test('een eigenaar kan de geschiedenis van zijn persoonlijke exemplaar openen', function (
    string $routeName,
    string $copyProperty,
    PersonalCollectionCopyType $copyType
) {
    $copy = $this->{$copyProperty};

    $this->actingAs($this->owner)
        ->get(route($routeName, $copy))
        ->assertOk()
        ->assertViewIs('backend.personal-collection.history.copy')
        ->assertSee('Wijzigingsgeschiedenis persoonlijk exemplaar')
        ->assertSee($copyType->label())
        ->assertViewHas(
            'copy',
            fn ($result) => $result->id === $copy->id
        )
        ->assertViewHas('copyType', $copyType);
})->with([
    'postzegelexemplaar' => [
        'backend.stamp-copies.history.index',
        'stampCopy',
        PersonalCollectionCopyType::StampCopy,
    ],
    'verzamelexemplaar' => [
        'backend.collectible-copies.history.index',
        'collectibleCopy',
        PersonalCollectionCopyType::CollectibleCopy,
    ],
]);

test('een exemplaar zonder geschiedenis toont een passende melding', function (
    string $routeName,
    string $copyProperty
) {
    $this->actingAs($this->owner)
        ->get(route($routeName, $this->{$copyProperty}))
        ->assertOk()
        ->assertSee('Er is nog geen wijzigingsgeschiedenis beschikbaar.')
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->total() === 0
        );
})->with([
    'postzegelexemplaar' => [
        'backend.stamp-copies.history.index',
        'stampCopy',
    ],
    'verzamelexemplaar' => [
        'backend.collectible-copies.history.index',
        'collectibleCopy',
    ],
]);

test('postzegelexemplaren en verzamelexemplaren met hetzelfde id blijven gescheiden', function () {
    $this->collectibleCopy->forceFill([
        'id' => $this->stampCopy->id,
    ])->save();

    expect($this->collectibleCopy->id)
        ->toBe($this->stampCopy->id);

    $stampBatch = ($this->createBatch)($this->owner, [
        'description' => 'Uitsluitend postzegelgeschiedenis',
    ]);

    ($this->createLog)($stampBatch);

    $collectibleBatch = ($this->createBatch)($this->owner, [
        'description' => 'Uitsluitend verzamelobjectgeschiedenis',
    ]);

    ($this->createCollectibleLog)($collectibleBatch);

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.history.index', $this->stampCopy))
        ->assertOk()
        ->assertSee('Uitsluitend postzegelgeschiedenis')
        ->assertDontSee('Uitsluitend verzamelobjectgeschiedenis');

    $this->get(route(
        'backend.collectible-copies.history.index',
        $this->collectibleCopy
    ))
        ->assertOk()
        ->assertSee('Uitsluitend verzamelobjectgeschiedenis')
        ->assertDontSee('Uitsluitend postzegelgeschiedenis');
});

test('exemplaargeschiedenis filtert op het specifieke exemplaar id', function () {
    $secondCopy = StampCopy::create([
        'user_id' => $this->owner->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $firstBatch = ($this->createBatch)($this->owner, [
        'description' => 'Geschiedenis eerste exemplaar',
    ]);

    ($this->createLog)($firstBatch);

    $secondBatch = ($this->createBatch)($this->owner, [
        'description' => 'Geschiedenis tweede exemplaar',
    ]);

    ($this->createLog)($secondBatch, [
        'copy_id' => $secondCopy->id,
        'entity_id' => $secondCopy->id,
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.history.index', $this->stampCopy))
        ->assertOk()
        ->assertSee('Geschiedenis eerste exemplaar')
        ->assertDontSee('Geschiedenis tweede exemplaar');
});

test('exemplaargeschiedenis toont uitsluitend de relevante wijzigingsteller', function () {
    $batch = ($this->createBatch)($this->owner, [
        'operation' => PersonalCollectionOperation::BulkUpdate,
        'copy_count' => 2,
    ]);

    ($this->createLog)($batch);
    ($this->createLog)($batch, [
        'entity_type' => PersonalCollectionEntityType::Image,
    ]);
    ($this->createCollectibleLog)($batch);

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.history.index', $this->stampCopy))
        ->assertOk()
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->total() === 1
                && (int) $batches->first()->logs_count === 2
        );

    $this->get(route(
        'backend.collectible-copies.history.index',
        $this->collectibleCopy
    ))
        ->assertOk()
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->total() === 1
                && (int) $batches->first()->logs_count === 1
        );
});

test('een gemengde batch blijft volledig toegankelijk via de detailpagina', function () {
    $batch = ($this->createBatch)($this->owner, [
        'copy_count' => 2,
    ]);

    ($this->createLog)($batch, [
        'object_name' => 'Postzegel uit gemengde batch',
    ]);

    ($this->createCollectibleLog)($batch, [
        'object_name' => 'Verzamelobject uit gemengde batch',
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.history.index', $this->stampCopy))
        ->assertOk()
        ->assertSee(
            route('backend.personal-collection.history.show', $batch->id),
            false
        );

    $this->get(route(
        'backend.personal-collection.history.show',
        $batch->id
    ))
        ->assertOk()
        ->assertSee('Postzegel uit gemengde batch')
        ->assertSee('Verzamelobject uit gemengde batch');
});

test('exemplaargeschiedenis blijft beperkt tot batches van de eigenaar', function () {
    $ownBatch = ($this->createBatch)($this->owner, [
        'description' => 'Eigen exemplaargeschiedenis',
    ]);

    ($this->createLog)($ownBatch);

    $foreignBatch = ($this->createBatch)($this->otherUser, [
        'description' => 'Afgeschermde vreemde exemplaargeschiedenis',
    ]);

    ($this->createLog)($foreignBatch);

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.history.index', $this->stampCopy))
        ->assertOk()
        ->assertSee('Eigen exemplaargeschiedenis')
        ->assertDontSee('Afgeschermde vreemde exemplaargeschiedenis')
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->total() === 1
        );
});

test('exemplaargeschiedenis bevat maximaal 25 batches per pagina', function (
    string $routeName,
    string $copyProperty,
    string $logCreator
) {
    for ($index = 1; $index <= 26; $index++) {
        $batch = ($this->createBatch)($this->owner);

        ($this->{$logCreator})($batch);
    }

    $copy = $this->{$copyProperty};

    $this->actingAs($this->owner)
        ->get(route($routeName, $copy))
        ->assertOk()
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->total() === 26
                && $batches->count() === 25
                && $batches->perPage() === 25
        );

    $this->get(route($routeName, [
        $copy,
        'page' => 2,
    ]))
        ->assertOk()
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->count() === 1
                && $batches->currentPage() === 2
        );
})->with([
    'postzegelexemplaar' => [
        'backend.stamp-copies.history.index',
        'stampCopy',
        'createLog',
    ],
    'verzamelexemplaar' => [
        'backend.collectible-copies.history.index',
        'collectibleCopy',
        'createCollectibleLog',
    ],
]);

/*
|--------------------------------------------------------------------------
| Verwijderde exemplaren en afbeeldingen
|--------------------------------------------------------------------------
*/

test('de geschiedenis van een verwijderd exemplaar blijft algemeen toegankelijk', function (
    string $routeName,
    string $copyProperty,
    string $logCreator
) {
    $copy = $this->{$copyProperty};
    $copyId = $copy->id;

    $batch = ($this->createBatch)($this->owner, [
        'operation' => PersonalCollectionOperation::Delete,
        'description' => 'Historie verwijderd exemplaar',
    ]);

    ($this->{$logCreator})($batch, [
        'action' => PersonalCollectionChangeAction::Deleted,
        'object_name' => 'Historische naam verwijderd exemplaar',
        'old_values' => [
            'quantity' => 1,
        ],
        'new_values' => null,
    ]);

    $copy->delete();

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertSee('Historie verwijderd exemplaar');

    $this->get(route(
        'backend.personal-collection.history.show',
        $batch->id
    ))
        ->assertOk()
        ->assertSee('Historische naam verwijderd exemplaar')
        ->assertSee('Verwijderd');

    $this->get(route($routeName, $copyId))
        ->assertNotFound();
})->with([
    'postzegelexemplaar' => [
        'backend.stamp-copies.history.index',
        'stampCopy',
        'createLog',
    ],
    'verzamelexemplaar' => [
        'backend.collectible-copies.history.index',
        'collectibleCopy',
        'createCollectibleLog',
    ],
]);

test('een verwijderd historisch afbeeldingspad wordt uitsluitend als tekst weergegeven', function () {
    $batch = ($this->createBatch)($this->owner, [
        'operation' => PersonalCollectionOperation::ImageDelete,
    ]);

    $path = 'private/history/deleted-image.jpg';

    ($this->createLog)($batch, [
        'entity_type' => PersonalCollectionEntityType::Image,
        'action' => PersonalCollectionChangeAction::Deleted,
        'old_values' => [
            'path' => $path,
            'image_type' => 'front',
        ],
        'new_values' => null,
    ]);

    $response = $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id));

    $response
        ->assertOk()
        ->assertSee($path)
        ->assertSee('Voorzijde')
        ->assertDontSee('href="'.$path.'"', false)
        ->assertDontSee('src="'.$path.'"', false)
        ->assertDontSee('href="'.asset('storage/'.$path).'"', false)
        ->assertDontSee('src="'.asset('storage/'.$path).'"', false);
});

/*
|--------------------------------------------------------------------------
| Veilige historische tekstweergave
|--------------------------------------------------------------------------
*/

test('historische veldwaarden worden veilig als html tekst weergegeven', function () {
    $batch = ($this->createBatch)($this->owner);

    $unsafeText = '<script>alert("history-test")</script>';

    ($this->createLog)($batch, [
        'old_values' => [
            'notes' => $unsafeText,
        ],
        'new_values' => [
            'notes' => 'Veilige nieuwe opmerking',
        ],
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertSee($unsafeText)
        ->assertDontSee($unsafeText, false)
        ->assertSee('Veilige nieuwe opmerking');
});

test('historische objectnamen worden veilig als html tekst weergegeven', function () {
    $batch = ($this->createBatch)($this->owner);

    $unsafeName = '<img src=x onerror=alert("history-name")>';

    ($this->createLog)($batch, [
        'object_name' => $unsafeName,
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertSee($unsafeName)
        ->assertDontSee($unsafeName, false);
});

test('historische batchomschrijvingen worden veilig weergegeven', function () {
    $unsafeDescription = '<script>alert("history-description")</script>';

    $batch = ($this->createBatch)($this->owner, [
        'description' => $unsafeDescription,
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertSee($unsafeDescription)
        ->assertDontSee($unsafeDescription, false);

    $this->get(route(
        'backend.personal-collection.history.show',
        $batch->id
    ))
        ->assertOk()
        ->assertSee($unsafeDescription)
        ->assertDontSee($unsafeDescription, false);
});

/*
|--------------------------------------------------------------------------
| Navigatie
|--------------------------------------------------------------------------
*/

test('de persoonlijke geschiedenis is bereikbaar vanuit beide verzamelingsoverzichten', function (
    string $routeName
) {
    $this->actingAs($this->owner)
        ->get(route($routeName))
        ->assertOk()
        ->assertSee(
            route('backend.personal-collection.history.index'),
            false
        );
})->with([
    'backend.stamp-copies.index',
    'backend.collectible-copies.index',
]);

test('de exemplaargeschiedenis is bereikbaar vanuit de persoonlijke exemplaarpagina', function (
    string $routeName,
    string $historyRoute,
    string $copyProperty
) {
    $copy = $this->{$copyProperty};

    $this->actingAs($this->owner)
        ->get(route($routeName, $copy))
        ->assertOk()
        ->assertSee(route($historyRoute, $copy), false);
})->with([
    'postzegeldetails' => [
        'backend.stamp-copies.show',
        'backend.stamp-copies.history.index',
        'stampCopy',
    ],
    'postzegelbewerking' => [
        'backend.stamp-copies.edit',
        'backend.stamp-copies.history.index',
        'stampCopy',
    ],
    'verzamelobjectbewerking' => [
        'backend.collectible-copies.edit',
        'backend.collectible-copies.history.index',
        'collectibleCopy',
    ],
]);

test('het algemene geschiedenisoverzicht bevat teruglinks naar beide verzamelingen', function () {
    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertSee(route('backend.stamp-copies.index'), false)
        ->assertSee(route('backend.collectible-copies.index'), false);
});

test('de batchdetailpagina bevat een teruglink naar het algemene geschiedenisoverzicht', function () {
    $batch = ($this->createBatch)($this->owner);

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $batch->id))
        ->assertOk()
        ->assertSee(
            route('backend.personal-collection.history.index'),
            false
        );
});

test('de exemplaargeschiedenis bevat teruglinks naar het exemplaar en de algemene geschiedenis', function (
    string $historyRoute,
    string $editRoute,
    string $copyProperty
) {
    $copy = $this->{$copyProperty};

    $this->actingAs($this->owner)
        ->get(route($historyRoute, $copy))
        ->assertOk()
        ->assertSee(route($editRoute, $copy), false)
        ->assertSee(
            route('backend.personal-collection.history.index'),
            false
        );
})->with([
    'postzegelexemplaar' => [
        'backend.stamp-copies.history.index',
        'backend.stamp-copies.edit',
        'stampCopy',
    ],
    'verzamelexemplaar' => [
        'backend.collectible-copies.history.index',
        'backend.collectible-copies.edit',
        'collectibleCopy',
    ],
]);

/*
|--------------------------------------------------------------------------
| Gegevensintegriteit
|--------------------------------------------------------------------------
*/

test('het bekijken van persoonlijke geschiedenis wijzigt geen historische gegevens', function () {
    $batch = ($this->createBatch)($this->owner);

    $log = ($this->createLog)($batch, [
        'old_values' => [
            'quantity' => 1,
            'purchase_price' => '12.50',
            'is_variant' => false,
        ],
        'new_values' => [
            'quantity' => 2,
            'purchase_price' => '18.75',
            'is_variant' => true,
        ],
    ]);

    $originalBatch = $batch->fresh()->getAttributes();
    $originalLog = $log->fresh()->getAttributes();
    $originalCopy = $this->stampCopy->fresh()->getAttributes();

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk();

    $this->get(route(
        'backend.personal-collection.history.show',
        $batch->id
    ))->assertOk();

    $this->get(route(
        'backend.stamp-copies.history.index',
        $this->stampCopy
    ))->assertOk();

    expect($batch->fresh()->getAttributes())
        ->toBe($originalBatch)
        ->and($log->fresh()->getAttributes())
        ->toBe($originalLog)
        ->and($this->stampCopy->fresh()->getAttributes())
        ->toBe($originalCopy);
});

test('het bekijken van persoonlijke geschiedenis maakt geen nieuwe wijzigingsbatches aan', function () {
    $batch = ($this->createBatch)($this->owner);

    ($this->createLog)($batch);

    $originalBatchCount = $this->owner
        ->personalCollectionChangeBatches()
        ->count();

    $originalLogCount = $batch->logs()->count();

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk();

    $this->get(route(
        'backend.personal-collection.history.show',
        $batch->id
    ))->assertOk();

    $this->get(route(
        'backend.stamp-copies.history.index',
        $this->stampCopy
    ))->assertOk();

    expect(
        $this->owner->personalCollectionChangeBatches()->count()
    )->toBe($originalBatchCount)
        ->and($batch->logs()->count())
        ->toBe($originalLogCount);
});

/*
|--------------------------------------------------------------------------
| Aanvullende navigatiebeveiliging
|--------------------------------------------------------------------------
*/

test('een administrator ziet de geschiedenisbutton bij zijn eigen exemplaar', function (
    string $routeName,
    string $historyRoute,
    string $copyProperty
) {
    $this->owner->forceFill([
        'is_admin' => true,
    ])->save();

    $copy = $this->{$copyProperty};

    $this->actingAs($this->owner)
        ->get(route($routeName, $copy))
        ->assertOk()
        ->assertSee(
            route($historyRoute, $copy),
            false
        );
})->with([
    'postzegeldetails' => [
        'backend.stamp-copies.show',
        'backend.stamp-copies.history.index',
        'stampCopy',
    ],
    'postzegelbewerking' => [
        'backend.stamp-copies.edit',
        'backend.stamp-copies.history.index',
        'stampCopy',
    ],
    'verzamelobjectbewerking' => [
        'backend.collectible-copies.edit',
        'backend.collectible-copies.history.index',
        'collectibleCopy',
    ],
]);

test('een andere gebruiker krijgt geen geschiedenisbutton van een vreemd exemplaar te zien', function (
    string $routeName,
    string $historyRoute,
    string $copyProperty
) {
    $copy = $this->{$copyProperty};

    $this->actingAs($this->otherUser)
        ->get(route($routeName, $copy))
        ->assertDontSee(
            route($historyRoute, $copy),
            false
        );
})->with([
    'postzegeldetails' => [
        'backend.stamp-copies.show',
        'backend.stamp-copies.history.index',
        'stampCopy',
    ],
    'postzegelbewerking' => [
        'backend.stamp-copies.edit',
        'backend.stamp-copies.history.index',
        'stampCopy',
    ],
    'verzamelobjectbewerking' => [
        'backend.collectible-copies.edit',
        'backend.collectible-copies.history.index',
        'collectibleCopy',
    ],
]);

test('een administrator krijgt geen geschiedenisbutton van een vreemd exemplaar te zien', function (
    string $routeName,
    string $historyRoute,
    string $copyProperty
) {
    $copy = $this->{$copyProperty};

    $this->actingAs($this->administrator)
        ->get(route($routeName, $copy))
        ->assertDontSee(
            route($historyRoute, $copy),
            false
        );
})->with([
    'postzegeldetails' => [
        'backend.stamp-copies.show',
        'backend.stamp-copies.history.index',
        'stampCopy',
    ],
    'postzegelbewerking' => [
        'backend.stamp-copies.edit',
        'backend.stamp-copies.history.index',
        'stampCopy',
    ],
    'verzamelobjectbewerking' => [
        'backend.collectible-copies.edit',
        'backend.collectible-copies.history.index',
        'collectibleCopy',
    ],
]);

/*
|--------------------------------------------------------------------------
| Toelichting gemengde wijzigingsbatches
|--------------------------------------------------------------------------
*/

test('de exemplaargeschiedenis bevat een toelichting over gemengde wijzigingsbatches', function (
    string $routeName,
    string $copyProperty
) {
    $this->actingAs($this->owner)
        ->get(route($routeName, $this->{$copyProperty}))
        ->assertOk()
        ->assertSee(
            'Het aantal wijzigingen heeft uitsluitend betrekking op dit exemplaar.'
        )
        ->assertSee(
            'De detailpagina toont alle wijzigingen binnen de geselecteerde batch, waaronder eventuele wijzigingen aan andere exemplaren in je persoonlijke verzameling.'
        );
})->with([
    'postzegelexemplaar' => [
        'backend.stamp-copies.history.index',
        'stampCopy',
    ],
    'verzamelexemplaar' => [
        'backend.collectible-copies.history.index',
        'collectibleCopy',
    ],
]);

test('de toelichting over gemengde batches blijft zichtbaar bij bestaande geschiedenis', function (
    string $routeName,
    string $copyProperty,
    int $expectedLogCount
) {
    $batch = ($this->createBatch)($this->owner, [
        'operation' => PersonalCollectionOperation::BulkUpdate,
        'copy_count' => 2,
    ]);

    ($this->createLog)($batch);

    ($this->createLog)($batch, [
        'entity_type' => PersonalCollectionEntityType::Image,
    ]);

    ($this->createCollectibleLog)($batch);

    $this->actingAs($this->owner)
        ->get(route($routeName, $this->{$copyProperty}))
        ->assertOk()
        ->assertSee(
            'Het aantal wijzigingen heeft uitsluitend betrekking op dit exemplaar.'
        )
        ->assertSee(
            'De detailpagina toont alle wijzigingen binnen de geselecteerde batch'
        )
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches->total() === 1
                && (int) $batches->first()->logs_count === $expectedLogCount
        );
})->with([
    'postzegelexemplaar' => [
        'backend.stamp-copies.history.index',
        'stampCopy',
        2,
    ],
    'verzamelexemplaar' => [
        'backend.collectible-copies.history.index',
        'collectibleCopy',
        1,
    ],
]);

test('de exemplaarspecifieke toelichting verschijnt niet in het algemene geschiedenisoverzicht', function () {
    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertDontSee(
            'Het aantal wijzigingen heeft uitsluitend betrekking op dit exemplaar.'
        );
});

test('de exemplaarspecifieke toelichting verschijnt niet op de batchdetailpagina', function () {
    $batch = ($this->createBatch)($this->owner);

    ($this->createLog)($batch);

    $this->actingAs($this->owner)
        ->get(route(
            'backend.personal-collection.history.show',
            $batch->id
        ))
        ->assertOk()
        ->assertDontSee(
            'Het aantal wijzigingen heeft uitsluitend betrekking op dit exemplaar.'
        );
});
