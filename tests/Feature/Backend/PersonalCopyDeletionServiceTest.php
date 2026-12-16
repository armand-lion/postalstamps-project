<?php

use App\Models\Collectible;
use App\Models\CollectibleCopy;
use App\Models\CollectibleType;
use App\Models\Country;
use App\Models\Stamp;
use App\Models\StampCopy;
use App\Models\User;
use App\Services\PersonalCollectionChangeHistoryService;
use App\Services\PersonalCopyDeletionService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
});

test('afbeeldingsbestanden worden verwijderd bij het verwijderen van een persoonlijk postzegelexemplaar', function () {
    $frontPath = UploadedFile::fake()
        ->image('voorzijde.jpg')
        ->store('stamp-copies', 'personal-images');

    $backPath = UploadedFile::fake()
        ->image('achterzijde.jpg')
        ->store('stamp-copies', 'personal-images');

    $this->stampCopy->images()->create([
        'path' => $frontPath,
        'image_type' => 'front',
        'is_primary' => false,
    ]);

    $this->stampCopy->images()->create([
        'path' => $backPath,
        'image_type' => 'back',
        'is_primary' => false,
    ]);

    $this->actingAs($this->owner)
        ->delete(route('backend.stamp-copies.destroy', $this->stampCopy))
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseMissing('stamp_copies', [
        'id' => $this->stampCopy->id,
    ]);

    $this->assertDatabaseMissing('stamp_copy_images', [
        'stamp_copy_id' => $this->stampCopy->id,
    ]);

    Storage::disk('personal-images')->assertMissing($frontPath);
    Storage::disk('personal-images')->assertMissing($backPath);

    $this->assertDatabaseHas('stamps', [
        'id' => $this->stamp->id,
    ]);
});

test('afbeeldingsbestanden worden verwijderd bij het verwijderen van een persoonlijk verzamelexemplaar', function () {
    $frontPath = UploadedFile::fake()
        ->image('voorzijde.jpg')
        ->store('collectible-copies', 'personal-images');

    $detailPath = UploadedFile::fake()
        ->image('detail.jpg')
        ->store('collectible-copies', 'personal-images');

    $this->collectibleCopy->images()->create([
        'path' => $frontPath,
        'image_type' => 'front',
        'is_primary' => false,
    ]);

    $this->collectibleCopy->images()->create([
        'path' => $detailPath,
        'image_type' => 'detail',
        'is_primary' => false,
    ]);

    $this->actingAs($this->owner)
        ->delete(route('backend.collectible-copies.destroy', $this->collectibleCopy))
        ->assertRedirect(route('backend.collectible-copies.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseMissing('collectible_copies', [
        'id' => $this->collectibleCopy->id,
    ]);

    $this->assertDatabaseMissing('collectible_copy_images', [
        'collectible_copy_id' => $this->collectibleCopy->id,
    ]);

    Storage::disk('personal-images')->assertMissing($frontPath);
    Storage::disk('personal-images')->assertMissing($detailPath);

    $this->assertDatabaseHas('collectibles', [
        'id' => $this->collectible->id,
    ]);
});

test('afbeeldingsbestanden blijven behouden wanneer een verwijdering wordt teruggedraaid', function () {
    $path = UploadedFile::fake()
        ->image('origineel.jpg')
        ->store('stamp-copies', 'personal-images');

    $image = $this->stampCopy->images()->create([
        'path' => $path,
        'image_type' => 'front',
        'is_primary' => false,
    ]);

    DB::beginTransaction();

    try {
        app(PersonalCopyDeletionService::class)
            ->delete($this->stampCopy, $this->owner);

        $this->assertDatabaseMissing('stamp_copies', [
            'id' => $this->stampCopy->id,
        ]);

        $this->assertDatabaseMissing('stamp_copy_images', [
            'id' => $image->id,
        ]);

        // Voor de definitieve commit moet het bestand behouden blijven.
        Storage::disk('personal-images')->assertExists($path);
    } finally {
        DB::rollBack();
    }

    $this->assertDatabaseHas('stamp_copies', [
        'id' => $this->stampCopy->id,
    ]);

    $this->assertDatabaseHas('stamp_copy_images', [
        'id' => $image->id,
        'path' => $path,
    ]);

    Storage::disk('personal-images')->assertExists($path);
});

test('een mislukte bestandsverwijdering wordt gelogd zonder de databaseverwijdering terug te draaien', function () {
    $path = 'stamp-copies/test-afbeelding.jpg';

    $image = $this->stampCopy->images()->create([
        'path' => $path,
        'image_type' => 'front',
        'is_primary' => false,
    ]);

    $disk = $this->mock(
        FilesystemAdapter::class
    );

    $disk->shouldReceive('exists')
        ->once()
        ->with($path)
        ->andReturnTrue();

    $disk->shouldReceive('delete')
        ->once()
        ->with($path)
        ->andReturnFalse();

    Storage::shouldReceive('disk')
        ->with('personal-images')
        ->andReturn($disk);

    Log::shouldReceive('warning')
        ->once()
        ->with(
            'Afbeeldingsbestand kon niet worden verwijderd.',
            ['path' => $path]
        );

    app(PersonalCopyDeletionService::class)
        ->delete($this->stampCopy, $this->owner);

    $this->assertDatabaseMissing('stamp_copies', [
        'id' => $this->stampCopy->id,
    ]);

    $this->assertDatabaseMissing('stamp_copy_images', [
        'id' => $image->id,
    ]);
});

test('een mislukte geschiedenisregistratie draait de volledige verwijdering terug', function () {
    $this->stampCopy->update([
        'is_variant' => true,
    ]);

    $frontPath = UploadedFile::fake()
        ->image('voorzijde.jpg')
        ->store('stamp-copies', 'personal-images');

    $backPath = UploadedFile::fake()
        ->image('achterzijde.jpg')
        ->store('stamp-copies', 'personal-images');

    $this->stampCopy->images()->createMany([
        [
            'path' => $frontPath,
            'image_type' => 'front',
            'is_primary' => true,
        ],
        [
            'path' => $backPath,
            'image_type' => 'back',
            'is_primary' => false,
        ],
    ]);

    $translation = $this->stampCopy->translations()->create([
        'locale' => 'nl',
        'variant_description' => 'Afwijkende kleur',
    ]);

    $valuation = $this->stampCopy->valuations()->create([
        'valuation_date' => '2026-11-30',
        'value' => '12.50',
        'currency' => 'EUR',
        'source' => 'Eigen waardering',
        'notes' => 'Oorspronkelijke waardering.',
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
        ->delete($this->stampCopy, $this->owner)
    )->toThrow(
        RuntimeException::class,
        'Gesimuleerde fout'
    );

    $this->assertDatabaseHas('stamp_copies', [
        'id' => $this->stampCopy->id,
        'user_id' => $this->owner->id,
        'is_variant' => true,
    ]);

    $this->assertDatabaseHas('stamp_copy_images', [
        'stamp_copy_id' => $this->stampCopy->id,
        'path' => $frontPath,
    ]);

    $this->assertDatabaseHas('stamp_copy_images', [
        'stamp_copy_id' => $this->stampCopy->id,
        'path' => $backPath,
    ]);

    $this->assertDatabaseHas('stamp_copy_translations', [
        'id' => $translation->id,
        'variant_description' => 'Afwijkende kleur',
    ]);

    $this->assertDatabaseHas('stamp_copy_valuations', [
        'id' => $valuation->id,
        'value' => '12.50',
        'currency' => 'EUR',
    ]);

    Storage::disk('personal-images')->assertExists($frontPath);
    Storage::disk('personal-images')->assertExists($backPath);

    $this->assertDatabaseCount('personal_collection_change_batches', 0);
    $this->assertDatabaseCount('personal_collection_change_logs', 0);
});
