<?php

use App\Enums\PersonalCollectionOperation;
use App\Models\Collectible;
use App\Models\CollectibleCopy;
use App\Models\CollectibleType;
use App\Models\Country;
use App\Models\Stamp;
use App\Models\StampCopy;
use App\Models\User;

beforeEach(function () {
    app()->setLocale('nl');

    // Maak de eigenaar aan.
    $this->owner = User::factory()->create([
        'is_admin' => false,
    ]);

    // Maak een andere gebruiker aan.
    $this->otherUser = User::factory()->create([
        'is_admin' => false,
    ]);

    // Maak een administrator aan.
    $this->administrator = User::factory()->create([
        'is_admin' => true,
    ]);

    // Maak een land aan.
    $country = Country::factory()->create();

    // Maak een postzegel aan.
    $stamp = Stamp::factory()->create([
        'country_id' => $country->id,
        'issue_year' => 2026,
    ]);

    // Maak een persoonlijk postzegelexemplaar aan.
    $this->stampCopy = StampCopy::create([
        'user_id' => $this->owner->id,
        'stamp_id' => $stamp->id,
        'quantity' => 1,
    ]);

    // Maak een verzamelobjecttype aan.
    $collectibleType = CollectibleType::create([
        'slug' => 'fdc',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    // Maak een verzamelobject aan.
    $collectible = Collectible::create([
        'collectible_type_id' => $collectibleType->id,
        'country_id' => $country->id,
        'name' => 'Test FDC',
        'issue_year' => 2026,
    ]);

    // Maak een persoonlijk verzamelexemplaar aan.
    $this->collectibleCopy = CollectibleCopy::create([
        'user_id' => $this->owner->id,
        'collectible_id' => $collectible->id,
        'quantity' => 1,
    ]);

    // Maak een persoonlijke wijzigingsbatch aan.
    $this->batch = $this->owner->personalCollectionChangeBatches()->create([
        'operation' => PersonalCollectionOperation::Create,
        'description' => 'Persoonlijke testwijziging',
        'copy_count' => 1,
    ]);
});

test('een niet ingelogde bezoeker kan het persoonlijke geschiedenisoverzicht niet openen', function () {
    $this->get(route('backend.personal-collection.history.index'))
        ->assertRedirect(route('login'));
});

test('een niet ingelogde bezoeker kan geen persoonlijke wijzigingsbatch bekijken', function () {
    $this->get(route('backend.personal-collection.history.show', $this->batch))
        ->assertRedirect(route('login'));
});

test('een niet ingelogde bezoeker kan geen geschiedenis van een persoonlijk exemplaar bekijken', function (string $type) {
    $copy = $type === 'stamp'
        ? $this->stampCopy
        : $this->collectibleCopy;

    $routeName = $type === 'stamp'
        ? 'backend.stamp-copies.history.index'
        : 'backend.collectible-copies.history.index';

    $this->get(route($routeName, $copy))
        ->assertRedirect(route('login'));
})->with([
    'postzegelexemplaar' => ['stamp'],
    'verzamelexemplaar' => ['collectible'],
]);

test('een andere gebruiker kan geen persoonlijke wijzigingsbatch bekijken', function () {
    $this->actingAs($this->otherUser)
        ->get(route('backend.personal-collection.history.show', $this->batch))
        ->assertNotFound();
});

test('een andere gebruiker kan geen geschiedenis van een persoonlijk exemplaar bekijken', function (string $type) {
    $copy = $type === 'stamp'
        ? $this->stampCopy
        : $this->collectibleCopy;

    $routeName = $type === 'stamp'
        ? 'backend.stamp-copies.history.index'
        : 'backend.collectible-copies.history.index';

    $this->actingAs($this->otherUser)
        ->get(route($routeName, $copy))
        ->assertNotFound();
})->with([
    'postzegelexemplaar' => ['stamp'],
    'verzamelexemplaar' => ['collectible'],
]);

test('een administrator kan geen persoonlijke wijzigingsbatch van een andere gebruiker bekijken', function () {
    $this->actingAs($this->administrator)
        ->get(route('backend.personal-collection.history.show', $this->batch))
        ->assertNotFound();
});

test('een administrator kan geen geschiedenis van een persoonlijk exemplaar van een andere gebruiker bekijken', function (string $type) {
    $copy = $type === 'stamp'
        ? $this->stampCopy
        : $this->collectibleCopy;

    $routeName = $type === 'stamp'
        ? 'backend.stamp-copies.history.index'
        : 'backend.collectible-copies.history.index';

    $this->actingAs($this->administrator)
        ->get(route($routeName, $copy))
        ->assertNotFound();
})->with([
    'postzegelexemplaar' => ['stamp'],
    'verzamelexemplaar' => ['collectible'],
]);

test('een gebruiker kan geen niet bestaande persoonlijke wijzigingsbatch bekijken', function () {
    $missingBatchId = $this->batch->id + 1000000;

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.show', $missingBatchId))
        ->assertNotFound();
});

test('een gebruiker kan geen geschiedenis van een niet bestaand persoonlijk exemplaar bekijken', function (string $type) {
    $copy = $type === 'stamp'
        ? $this->stampCopy
        : $this->collectibleCopy;

    $routeName = $type === 'stamp'
        ? 'backend.stamp-copies.history.index'
        : 'backend.collectible-copies.history.index';

    $missingCopyId = $copy->id + 1000000;

    $this->actingAs($this->owner)
        ->get(route($routeName, $missingCopyId))
        ->assertNotFound();
})->with([
    'postzegelexemplaar' => ['stamp'],
    'verzamelexemplaar' => ['collectible'],
]);
