<?php

use App\Enums\PersonalCollectionOperation;
use App\Models\Collectible;
use App\Models\CollectibleCopy;
use App\Models\CollectibleType;
use App\Models\Country;
use App\Models\Stamp;
use App\Models\StampCopy;
use App\Models\User;
use App\Services\PersonalCopyDeletionService;

beforeEach(function () {
    $this->owner = User::factory()->create();

    $this->stamp = Stamp::factory()->create();

    $this->copies = collect(range(1, 3))->map(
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
});

/*
|--------------------------------------------------------------------------
| Bulkverwijdering persoonlijke postzegels
|--------------------------------------------------------------------------
*/

test('meerdere persoonlijke postzegelexemplaren worden in één bulkbewerking verwijderd', function () {
    $copyIds = $this->copies->pluck('id')->all();

    app(PersonalCopyDeletionService::class)->deleteMany(
        $this->copies->all(),
        $this->owner
    );

    foreach ($copyIds as $copyId) {
        $this->assertDatabaseMissing('stamp_copies', [
            'id' => $copyId,
        ]);

        $this->assertDatabaseHas('personal_collection_change_logs', [
            'copy_type' => 'stamp_copy',
            'copy_id' => $copyId,
            'entity_type' => 'copy',
            'action' => 'deleted',
        ]);
    }

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        1
    );

    $this->assertDatabaseHas('personal_collection_change_batches', [
        'user_id' => $this->owner->id,
        'operation' => PersonalCollectionOperation::BulkDelete->value,
        'copy_count' => 3,
    ]);

    $this->assertDatabaseCount(
        'personal_collection_change_logs',
        3
    );

    $this->assertDatabaseHas('stamps', [
        'id' => $this->stamp->id,
    ]);
});

/*
|--------------------------------------------------------------------------
| Bulkverwijdering persoonlijke verzamelexemplaren
|--------------------------------------------------------------------------
*/

test('meerdere persoonlijke verzamelexemplaren worden in één bulkbewerking verwijderd', function () {
    $copyIds = $this->collectibleCopies->pluck('id')->all();

    app(PersonalCopyDeletionService::class)->deleteMany(
        $this->collectibleCopies->all(),
        $this->owner
    );

    foreach ($copyIds as $copyId) {
        $this->assertDatabaseMissing('collectible_copies', [
            'id' => $copyId,
        ]);

        $this->assertDatabaseHas('personal_collection_change_logs', [
            'copy_type' => 'collectible_copy',
            'copy_id' => $copyId,
            'entity_type' => 'copy',
            'action' => 'deleted',
        ]);
    }

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        1
    );

    $this->assertDatabaseHas('personal_collection_change_batches', [
        'user_id' => $this->owner->id,
        'operation' => PersonalCollectionOperation::BulkDelete->value,
        'copy_count' => 3,
    ]);

    $this->assertDatabaseCount(
        'personal_collection_change_logs',
        3
    );

    $this->assertDatabaseHas('collectibles', [
        'id' => $this->collectible->id,
    ]);
});

/*
|--------------------------------------------------------------------------
| Gemengde bulkverwijdering
|--------------------------------------------------------------------------
*/

test('postzegel- en verzamelexemplaren worden samen in één bulkbewerking verwijderd', function () {
    $stampCopyIds = $this->copies->pluck('id')->all();

    $collectibleCopyIds = $this->collectibleCopies
        ->pluck('id')
        ->all();

    $allCopies = array_merge(
        $this->copies->all(),
        $this->collectibleCopies->all()
    );

    app(PersonalCopyDeletionService::class)->deleteMany(
        $allCopies,
        $this->owner
    );

    foreach ($stampCopyIds as $copyId) {
        $this->assertDatabaseMissing('stamp_copies', [
            'id' => $copyId,
        ]);

        $this->assertDatabaseHas('personal_collection_change_logs', [
            'copy_type' => 'stamp_copy',
            'copy_id' => $copyId,
            'entity_type' => 'copy',
            'action' => 'deleted',
        ]);
    }

    foreach ($collectibleCopyIds as $copyId) {
        $this->assertDatabaseMissing('collectible_copies', [
            'id' => $copyId,
        ]);

        $this->assertDatabaseHas('personal_collection_change_logs', [
            'copy_type' => 'collectible_copy',
            'copy_id' => $copyId,
            'entity_type' => 'copy',
            'action' => 'deleted',
        ]);
    }

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        1
    );

    $this->assertDatabaseHas('personal_collection_change_batches', [
        'user_id' => $this->owner->id,
        'operation' => PersonalCollectionOperation::BulkDelete->value,
        'copy_count' => 6,
    ]);

    $this->assertDatabaseCount(
        'personal_collection_change_logs',
        6
    );

    $this->assertDatabaseHas('stamps', [
        'id' => $this->stamp->id,
    ]);

    $this->assertDatabaseHas('collectibles', [
        'id' => $this->collectible->id,
    ]);
});
