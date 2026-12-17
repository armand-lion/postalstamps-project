<?php

use App\Enums\PersonalCollectionOperation;
use App\Models\Collectible;
use App\Models\CollectibleCopy;
use App\Models\CollectibleType;
use App\Models\Country;
use App\Models\Stamp;
use App\Models\StampCopy;
use App\Models\User;
use App\Services\PersonalCollectionChangeHistoryService;
use App\Services\PersonalCopyDeletionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('personal-images');

    $this->owner = User::factory()->create();

    $this->stamp = Stamp::factory()->create();

    $this->stampCopy = StampCopy::create([
        'user_id' => $this->owner->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $this->secondStamp = Stamp::factory()->create();

    $this->secondStampCopy = StampCopy::create([
        'user_id' => $this->owner->id,
        'stamp_id' => $this->secondStamp->id,
        'quantity' => 2,
    ]);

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

    $this->collectibleCopy = CollectibleCopy::create([
        'user_id' => $this->owner->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $this->secondCollectible = Collectible::create([
        'collectible_type_id' => $collectibleType->id,
        'country_id' => $country->id,
        'name' => 'Test FDC 2',
        'issue_year' => 2026,
    ]);

    $this->secondCollectibleCopy = CollectibleCopy::create([
        'user_id' => $this->owner->id,
        'collectible_id' => $this->secondCollectible->id,
        'quantity' => 2,
    ]);
});

test('meerdere persoonlijke postzegelexemplaren worden gezamenlijk verwijderd', function () {
    $copies = [
        $this->stampCopy,
        $this->secondStampCopy,
    ];

    $paths = [];

    foreach ($copies as $index => $copy) {
        $path = UploadedFile::fake()
            ->image("postzegel-{$index}.jpg")
            ->store('stamp-copies', 'personal-images');

        $copy->images()->create([
            'path' => $path,
            'image_type' => 'front',
            'is_primary' => false,
        ]);

        $paths[] = $path;
    }

    app(PersonalCopyDeletionService::class)
        ->deleteMany($copies, $this->owner);

    foreach ($copies as $copy) {
        $this->assertDatabaseMissing('stamp_copies', [
            'id' => $copy->id,
        ]);
    }

    foreach ($paths as $path) {
        Storage::disk('personal-images')->assertMissing($path);
    }

    $this->assertDatabaseHas('personal_collection_change_batches', [
        'user_id' => $this->owner->id,
        'operation' => PersonalCollectionOperation::BulkDelete->value,
        'copy_count' => 2,
    ]);

    $this->assertDatabaseCount('personal_collection_change_batches', 1);

    // Per exemplaar één afbeelding en één exemplaarregistratie.
    $this->assertDatabaseCount('personal_collection_change_logs', 4);

    $this->assertDatabaseHas('stamps', [
        'id' => $this->stamp->id,
    ]);

    $this->assertDatabaseHas('stamps', [
        'id' => $this->secondStamp->id,
    ]);
});

test('meerdere persoonlijke verzamelexemplaren worden gezamenlijk verwijderd', function () {
    $copies = [
        $this->collectibleCopy,
        $this->secondCollectibleCopy,
    ];

    $paths = [];

    foreach ($copies as $index => $copy) {
        $path = UploadedFile::fake()
            ->image("verzamelobject-{$index}.jpg")
            ->store('collectible-copies', 'personal-images');

        $copy->images()->create([
            'path' => $path,
            'image_type' => 'front',
            'is_primary' => false,
        ]);

        $paths[] = $path;
    }

    app(PersonalCopyDeletionService::class)
        ->deleteMany($copies, $this->owner);

    foreach ($copies as $copy) {
        $this->assertDatabaseMissing('collectible_copies', [
            'id' => $copy->id,
        ]);
    }

    foreach ($paths as $path) {
        Storage::disk('personal-images')->assertMissing($path);
    }

    $this->assertDatabaseHas('personal_collection_change_batches', [
        'user_id' => $this->owner->id,
        'operation' => PersonalCollectionOperation::BulkDelete->value,
        'copy_count' => 2,
    ]);

    $this->assertDatabaseCount('personal_collection_change_batches', 1);
    $this->assertDatabaseCount('personal_collection_change_logs', 4);

    $this->assertDatabaseHas('collectibles', [
        'id' => $this->collectible->id,
    ]);

    $this->assertDatabaseHas('collectibles', [
        'id' => $this->secondCollectible->id,
    ]);
});

test('postzegelexemplaren en verzamelexemplaren kunnen gezamenlijk worden verwijderd', function () {
    $copies = [
        $this->stampCopy,
        $this->collectibleCopy,
    ];

    $stampPath = UploadedFile::fake()
        ->image('postzegel.jpg')
        ->store('stamp-copies', 'personal-images');

    $collectiblePath = UploadedFile::fake()
        ->image('verzamelobject.jpg')
        ->store('collectible-copies', 'personal-images');

    $this->stampCopy->images()->create([
        'path' => $stampPath,
        'image_type' => 'front',
        'is_primary' => false,
    ]);

    $this->collectibleCopy->images()->create([
        'path' => $collectiblePath,
        'image_type' => 'front',
        'is_primary' => false,
    ]);

    app(PersonalCopyDeletionService::class)
        ->deleteMany($copies, $this->owner);

    $this->assertDatabaseMissing('stamp_copies', [
        'id' => $this->stampCopy->id,
    ]);

    $this->assertDatabaseMissing('collectible_copies', [
        'id' => $this->collectibleCopy->id,
    ]);

    Storage::disk('personal-images')->assertMissing($stampPath);
    Storage::disk('personal-images')->assertMissing($collectiblePath);

    $this->assertDatabaseHas('personal_collection_change_batches', [
        'user_id' => $this->owner->id,
        'operation' => PersonalCollectionOperation::BulkDelete->value,
        'copy_count' => 2,
    ]);

    $this->assertDatabaseCount('personal_collection_change_batches', 1);
    $this->assertDatabaseCount('personal_collection_change_logs', 4);

    // De algemene catalogusobjecten blijven behouden.
    $this->assertDatabaseHas('stamps', [
        'id' => $this->stamp->id,
    ]);

    $this->assertDatabaseHas('collectibles', [
        'id' => $this->collectible->id,
    ]);
});

test('een mislukte bulkgeschiedenisregistratie draait alle verwijderingen terug', function () {
    $stampPath = UploadedFile::fake()
        ->image('postzegel.jpg')
        ->store('stamp-copies', 'personal-images');

    $collectiblePath = UploadedFile::fake()
        ->image('verzamelobject.jpg')
        ->store('collectible-copies', 'personal-images');

    $this->stampCopy->images()->create([
        'path' => $stampPath,
        'image_type' => 'front',
        'is_primary' => false,
    ]);

    $this->collectibleCopy->images()->create([
        'path' => $collectiblePath,
        'image_type' => 'front',
        'is_primary' => false,
    ]);

    $historyService = Mockery::mock(
        PersonalCollectionChangeHistoryService::class
    )->makePartial();

    $historyService->shouldReceive('finalizeBatch')
        ->once()
        ->andThrow(new RuntimeException('Gesimuleerde fout'));

    $this->app->instance(
        PersonalCollectionChangeHistoryService::class,
        $historyService
    );

    expect(fn () => app(PersonalCopyDeletionService::class)
        ->deleteMany([
            $this->stampCopy,
            $this->collectibleCopy,
        ], $this->owner)
    )->toThrow(
        RuntimeException::class,
        'Gesimuleerde fout'
    );

    // Beide persoonlijke exemplaren moeten behouden blijven.
    $this->assertDatabaseHas('stamp_copies', [
        'id' => $this->stampCopy->id,
        'user_id' => $this->owner->id,
    ]);

    $this->assertDatabaseHas('collectible_copies', [
        'id' => $this->collectibleCopy->id,
        'user_id' => $this->owner->id,
    ]);

    // Ook de bijbehorende afbeeldingen moeten behouden blijven.
    $this->assertDatabaseHas('stamp_copy_images', [
        'stamp_copy_id' => $this->stampCopy->id,
        'path' => $stampPath,
    ]);

    $this->assertDatabaseHas('collectible_copy_images', [
        'collectible_copy_id' => $this->collectibleCopy->id,
        'path' => $collectiblePath,
    ]);

    Storage::disk('personal-images')->assertExists($stampPath);
    Storage::disk('personal-images')->assertExists($collectiblePath);

    // Er mogen geen gedeeltelijke geschiedenisregistraties achterblijven.
    $this->assertDatabaseCount('personal_collection_change_batches', 0);
    $this->assertDatabaseCount('personal_collection_change_logs', 0);
});

test('een bulkverwijdering zonder geselecteerde exemplaren wordt geweigerd', function () {
    expect(fn () => app(PersonalCopyDeletionService::class)
        ->deleteMany([], $this->owner)
    )->toThrow(
        InvalidArgumentException::class,
        'Er zijn geen persoonlijke exemplaren geselecteerd.'
    );

    $this->assertDatabaseHas('stamp_copies', [
        'id' => $this->stampCopy->id,
    ]);

    $this->assertDatabaseHas('collectible_copies', [
        'id' => $this->collectibleCopy->id,
    ]);

    $this->assertDatabaseCount('personal_collection_change_batches', 0);
    $this->assertDatabaseCount('personal_collection_change_logs', 0);
});
