<?php

use App\Enums\PersonalCollectionOperation;
use App\Models\Collectible;
use App\Models\CollectibleCopy;
use App\Models\CollectibleType;
use App\Models\Country;
use App\Models\Stamp;
use App\Models\StampCopy;
use App\Models\User;
use App\Services\PersonalCopyBulkSelectionService;

beforeEach(function () {
    $this->owner = User::factory()->create();

    $this->stamp = Stamp::factory()->create();

    $this->stampCopies = collect(range(1, 3))->map(
        fn () => StampCopy::create([
            'user_id' => $this->owner->id,
            'stamp_id' => $this->stamp->id,
            'quantity' => 1,
        ])
    );

    $country = Country::factory()->create();

    $collectibleType = CollectibleType::create([
        'slug' => 'fdc',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->collectible = Collectible::create([
        'collectible_type_id' => $collectibleType->id,
        'country_id' => $country->id,
        'name' => 'Test FDC',
        'issue_year' => 2026,
    ]);

    $this->collectibleCopies = collect(range(1, 3))->map(
        fn () => CollectibleCopy::create([
            'user_id' => $this->owner->id,
            'collectible_id' => $this->collectible->id,
            'quantity' => 1,
        ])
    );

    $this->actingAs($this->owner);
});

/*
|--------------------------------------------------------------------------
| Toegangsbeveiliging
|--------------------------------------------------------------------------
*/

test('een niet ingelogde gebruiker kan geen persoonlijke bulkacties uitvoeren', function () {
    auth()->logout();

    $this->post(
        route('backend.personal-collection.stamp-copies.selection.add'),
        ['stamp_copy_ids' => [$this->stampCopies[0]->id]]
    )->assertRedirect(route('login'));

    $this->post(
        route('backend.personal-collection.collectible-copies.selection.add'),
        ['collectible_copy_ids' => [$this->collectibleCopies[0]->id]]
    )->assertRedirect(route('login'));

    $this->delete(
        route('backend.personal-collection.stamp-copies.bulk-destroy')
    )->assertRedirect(route('login'));

    $this->delete(
        route('backend.personal-collection.collectible-copies.bulk-destroy')
    )->assertRedirect(route('login'));
});

/*
|--------------------------------------------------------------------------
| Selectie persoonlijke postzegelexemplaren
|--------------------------------------------------------------------------
*/

test('persoonlijke postzegelexemplaren kunnen via HTTP worden geselecteerd en gedeselecteerd', function () {
    $ids = [
        $this->stampCopies[0]->id,
        $this->stampCopies[1]->id,
    ];

    $service = app(PersonalCopyBulkSelectionService::class);

    $this->post(
        route('backend.personal-collection.stamp-copies.selection.add'),
        ['stamp_copy_ids' => $ids]
    )->assertRedirect();

    expect($service->getSelectedStampCopyIds($this->owner->id))
        ->toBe($ids);

    $this->delete(
        route('backend.personal-collection.stamp-copies.selection.remove'),
        ['stamp_copy_ids' => [$ids[0]]]
    )->assertRedirect();

    expect($service->getSelectedStampCopyIds($this->owner->id))
        ->toBe([$ids[1]]);
});

/*
|--------------------------------------------------------------------------
| Selectie persoonlijke verzamelexemplaren
|--------------------------------------------------------------------------
*/

test('persoonlijke verzamelexemplaren kunnen via HTTP worden geselecteerd en gedeselecteerd', function () {
    $ids = [
        $this->collectibleCopies[0]->id,
        $this->collectibleCopies[1]->id,
    ];

    $service = app(PersonalCopyBulkSelectionService::class);

    $this->post(
        route('backend.personal-collection.collectible-copies.selection.add'),
        ['collectible_copy_ids' => $ids]
    )->assertRedirect();

    expect($service->getSelectedCollectibleCopyIds($this->owner->id))
        ->toBe($ids);

    $this->delete(
        route('backend.personal-collection.collectible-copies.selection.remove'),
        ['collectible_copy_ids' => [$ids[0]]]
    )->assertRedirect();

    expect($service->getSelectedCollectibleCopyIds($this->owner->id))
        ->toBe([$ids[1]]);
});

/*
|--------------------------------------------------------------------------
| Bulkverwijdering persoonlijke postzegels
|--------------------------------------------------------------------------
*/

test('geselecteerde persoonlijke postzegelexemplaren kunnen via HTTP gezamenlijk worden verwijderd', function () {
    $ids = $this->stampCopies->pluck('id')->all();

    $service = app(PersonalCopyBulkSelectionService::class);

    $this->post(
        route('backend.personal-collection.stamp-copies.selection.add'),
        ['stamp_copy_ids' => $ids]
    )->assertRedirect();

    $this->delete(
        route('backend.personal-collection.stamp-copies.bulk-destroy')
    )
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHas('success');

    foreach ($ids as $id) {
        $this->assertDatabaseMissing('stamp_copies', [
            'id' => $id,
        ]);

        $this->assertDatabaseHas('personal_collection_change_logs', [
            'copy_type' => 'stamp_copy',
            'copy_id' => $id,
            'entity_type' => 'copy',
            'action' => 'deleted',
        ]);
    }

    $this->assertDatabaseHas('personal_collection_change_batches', [
        'user_id' => $this->owner->id,
        'operation' => PersonalCollectionOperation::BulkDelete->value,
        'copy_count' => 3,
    ]);

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        1
    );

    expect($service->getSelectedStampCopyIds($this->owner->id))
        ->toBe([]);
});

/*
|--------------------------------------------------------------------------
| Bulkverwijdering persoonlijke verzamelexemplaren
|--------------------------------------------------------------------------
*/

test('geselecteerde persoonlijke verzamelexemplaren kunnen via HTTP gezamenlijk worden verwijderd', function () {
    $ids = $this->collectibleCopies->pluck('id')->all();

    $service = app(PersonalCopyBulkSelectionService::class);

    $this->post(
        route('backend.personal-collection.collectible-copies.selection.add'),
        ['collectible_copy_ids' => $ids]
    )->assertRedirect();

    $this->delete(
        route('backend.personal-collection.collectible-copies.bulk-destroy')
    )
        ->assertRedirect(route('backend.collectible-copies.index'))
        ->assertSessionHas('success');

    foreach ($ids as $id) {
        $this->assertDatabaseMissing('collectible_copies', [
            'id' => $id,
        ]);

        $this->assertDatabaseHas('personal_collection_change_logs', [
            'copy_type' => 'collectible_copy',
            'copy_id' => $id,
            'entity_type' => 'copy',
            'action' => 'deleted',
        ]);
    }

    $this->assertDatabaseHas('personal_collection_change_batches', [
        'user_id' => $this->owner->id,
        'operation' => PersonalCollectionOperation::BulkDelete->value,
        'copy_count' => 3,
    ]);

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        1
    );

    expect($service->getSelectedCollectibleCopyIds($this->owner->id))
        ->toBe([]);
});

/*
|--------------------------------------------------------------------------
| Validatie
|--------------------------------------------------------------------------
*/

test('een lege selectie kan niet via HTTP worden verwijderd', function () {
    $this->delete(
        route('backend.personal-collection.stamp-copies.bulk-destroy')
    )->assertSessionHasErrors([
        'selection' => __('Er zijn geen postzegelexemplaren geselecteerd.'),
    ]);

    $this->delete(
        route('backend.personal-collection.collectible-copies.bulk-destroy')
    )->assertSessionHasErrors([
        'selection' => __('Er zijn geen verzamelexemplaren geselecteerd.'),
    ]);

    $this->assertDatabaseCount(
        'stamp_copies',
        3
    );

    $this->assertDatabaseCount(
        'collectible_copies',
        3
    );

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        0
    );

    $this->assertDatabaseCount(
        'personal_collection_change_logs',
        0
    );
});

test('een onvolledige selectie van persoonlijke verzamelexemplaren kan niet via HTTP worden verwijderd', function () {
    $existingId = (int) $this->collectibleCopies[0]->id;

    $missingId = (int) CollectibleCopy::query()->max('id') + 1;

    $this->assertDatabaseMissing('collectible_copies', [
        'id' => $missingId,
    ]);

    $selectionService = $this->mock(
        PersonalCopyBulkSelectionService::class
    );

    $selectionService
        ->shouldReceive('getSelectedCollectibleCopyIds')
        ->once()
        ->with((int) $this->owner->id)
        ->andReturn([
            $existingId,
            $missingId,
        ]);

    $selectionService
        ->shouldReceive('clearCollectibleCopies')
        ->with((int) $this->owner->id)
        ->andReturnNull();

    $this->delete(
        route('backend.personal-collection.collectible-copies.bulk-destroy')
    )
        ->assertSessionHasErrors([
            'selection' => __(
                'Een of meerdere geselecteerde verzamelexemplaren zijn niet meer beschikbaar. Probeer het opnieuw.'
            ),
        ])
        ->assertSessionMissing('success');

    foreach ($this->collectibleCopies as $copy) {
        $this->assertDatabaseHas('collectible_copies', [
            'id' => $copy->id,
            'user_id' => $this->owner->id,
            'quantity' => 1,
        ]);
    }

    $this->assertDatabaseCount(
        'collectible_copies',
        3
    );

    $this->assertDatabaseCount(
        'stamp_copies',
        3
    );

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        0
    );

    $this->assertDatabaseCount(
        'personal_collection_change_logs',
        0
    );

    $selectionService
        ->shouldNotHaveReceived('clearCollectibleCopies');
});

test('ongeldige selectiegegevens worden door de HTTP-controller geweigerd', function () {
    $this->post(
        route('backend.personal-collection.stamp-copies.selection.add'),
        ['stamp_copy_ids' => [-1]]
    )->assertSessionHasErrors('stamp_copy_ids.0');

    $this->post(
        route('backend.personal-collection.collectible-copies.selection.add'),
        ['collectible_copy_ids' => [-1]]
    )->assertSessionHasErrors('collectible_copy_ids.0');

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        0
    );
});

/*
|--------------------------------------------------------------------------
| Eigendomsbeveiliging persoonlijke postzegelexemplaren
|--------------------------------------------------------------------------
*/

test('postzegelexemplaren van andere gebruikers worden volledig geweigerd', function () {
    $otherUser = User::factory()->create();

    $foreignCopy = StampCopy::create([
        'user_id' => $otherUser->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $existingId = $this->stampCopies[2]->id;

    $service->addStampCopies(
        $this->owner->id,
        [$existingId]
    );

    // Een vreemd exemplaar mag niet worden toegevoegd.
    $this->post(
        route('backend.personal-collection.stamp-copies.selection.add'),
        ['stamp_copy_ids' => [$foreignCopy->id]]
    )->assertSessionHasErrors('stamp_copy_ids');

    expect($service->getSelectedStampCopyIds($this->owner->id))
        ->toBe([$existingId]);

    // Ook een gemengde aanvraag moet volledig worden geweigerd.
    $this->post(
        route('backend.personal-collection.stamp-copies.selection.add'),
        [
            'stamp_copy_ids' => [
                $this->stampCopies[0]->id,
                $foreignCopy->id,
            ],
        ]
    )->assertSessionHasErrors('stamp_copy_ids');

    expect($service->getSelectedStampCopyIds($this->owner->id))
        ->toBe([$existingId]);
});

/*
|--------------------------------------------------------------------------
| Eigendomsbeveiliging persoonlijke verzamelexemplaren
|--------------------------------------------------------------------------
*/

test('verzamelexemplaren van andere gebruikers worden volledig geweigerd', function () {
    $otherUser = User::factory()->create();

    $foreignCopy = CollectibleCopy::create([
        'user_id' => $otherUser->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $existingId = $this->collectibleCopies[2]->id;

    $service->addCollectibleCopies(
        $this->owner->id,
        [$existingId]
    );

    // Een vreemd exemplaar mag niet worden toegevoegd.
    $this->post(
        route('backend.personal-collection.collectible-copies.selection.add'),
        ['collectible_copy_ids' => [$foreignCopy->id]]
    )->assertSessionHasErrors('collectible_copy_ids');

    expect($service->getSelectedCollectibleCopyIds($this->owner->id))
        ->toBe([$existingId]);

    // Ook een gemengde aanvraag moet volledig worden geweigerd.
    $this->post(
        route('backend.personal-collection.collectible-copies.selection.add'),
        [
            'collectible_copy_ids' => [
                $this->collectibleCopies[0]->id,
                $foreignCopy->id,
            ],
        ]
    )->assertSessionHasErrors('collectible_copy_ids');

    expect($service->getSelectedCollectibleCopyIds($this->owner->id))
        ->toBe([$existingId]);
});
