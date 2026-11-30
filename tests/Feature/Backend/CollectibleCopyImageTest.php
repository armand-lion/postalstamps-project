<?php

use App\Models\Collectible;
use App\Models\CollectibleCopy;
use App\Models\CollectibleType;
use App\Models\Country;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('personal-images');

    $this->owner = User::factory()->create();

    $this->country = Country::factory()->create();

    $collectibleType = CollectibleType::create([
        'slug' => 'fdc',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->collectible = Collectible::create([
        'collectible_type_id' => $collectibleType->id,
        'country_id' => $this->country->id,
        'name' => 'Test FDC',
        'issue_year' => 2026,
    ]);

    $this->copy = CollectibleCopy::create([
        'user_id' => $this->owner->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);
});

test('een afbeelding kan worden toegevoegd aan een persoonlijk verzamelexemplaar', function () {
    $response = $this->actingAs($this->owner)->post(
        route('backend.collectible-copies.images.store', $this->copy),
        [
            'image' => UploadedFile::fake()->image('test-fdc.jpg'),
            'image_type' => 'front',
            'alt_text' => 'Voorzijde FDC',
        ]
    );

    $response->assertRedirect(
        route('backend.collectible-copies.edit', $this->copy)
    );

    $response->assertSessionHasNoErrors();
    $response->assertSessionHas('success');

    $image = $this->copy->images()->firstOrFail();

    $this->assertDatabaseHas('collectible_copy_images', [
        'id' => $image->id,
        'collectible_copy_id' => $this->copy->id,
        'image_type' => 'front',
        'alt_text' => 'Voorzijde FDC',
        'is_primary' => false,
    ]);

    Storage::disk('personal-images')->assertExists($image->path);

    $this->assertStringStartsWith(
        'collectible-copies/'
            .$this->country->slug.'/'
            .$this->collectible->issue_year.'/'
            .$this->copy->id.'/',
        $image->path
    );
});

test('afbeeldingsgegevens kunnen worden gewijzigd zonder het bestand te vervangen', function () {
    $path = UploadedFile::fake()
        ->image('origineel.jpg')
        ->store('collectible-copies', 'personal-images');

    $image = $this->copy->images()->create([
        'path' => $path,
        'image_type' => 'front',
        'alt_text' => 'Originele afbeelding',
        'is_primary' => false,
    ]);

    $response = $this->actingAs($this->owner)->put(
        route('backend.collectible-copies.images.update', [
            $this->copy,
            $image,
        ]),
        [
            'image_type' => 'back',
            'alt_text' => 'Gewijzigde achterzijde',
        ]
    );

    $response->assertRedirect(
        route('backend.collectible-copies.edit', $this->copy)
    );

    $response->assertSessionHasNoErrors();
    $response->assertSessionHas('success');

    $this->assertDatabaseHas('collectible_copy_images', [
        'id' => $image->id,
        'path' => $path,
        'image_type' => 'back',
        'alt_text' => 'Gewijzigde achterzijde',
    ]);

    Storage::disk('personal-images')->assertExists($path);
});

test('een afbeelding kan worden vervangen', function () {
    $oldPath = UploadedFile::fake()
        ->image('oud.jpg')
        ->store('collectible-copies', 'personal-images');

    $image = $this->copy->images()->create([
        'path' => $oldPath,
        'image_type' => 'front',
        'is_primary' => false,
    ]);

    $response = $this->actingAs($this->owner)->put(
        route('backend.collectible-copies.images.update', [
            $this->copy,
            $image,
        ]),
        [
            'image' => UploadedFile::fake()->image('nieuw.jpg'),
            'image_type' => 'detail',
            'alt_text' => 'Nieuwe afbeelding',
        ]
    );

    $response->assertRedirect(
        route('backend.collectible-copies.edit', $this->copy)
    );

    $response->assertSessionHasNoErrors();
    $response->assertSessionHas('success');

    $image->refresh();

    $this->assertNotSame($oldPath, $image->path);

    $this->assertDatabaseHas('collectible_copy_images', [
        'id' => $image->id,
        'path' => $image->path,
        'image_type' => 'detail',
        'alt_text' => 'Nieuwe afbeelding',
    ]);

    Storage::disk('personal-images')->assertExists($image->path);
    Storage::disk('personal-images')->assertMissing($oldPath);
});

test('een afbeelding kan worden verwijderd zonder het verzamelexemplaar te verwijderen', function () {
    $path = UploadedFile::fake()
        ->image('verwijderen.jpg')
        ->store('collectible-copies', 'personal-images');

    $image = $this->copy->images()->create([
        'path' => $path,
        'image_type' => 'front',
        'is_primary' => false,
    ]);

    $response = $this->actingAs($this->owner)->delete(
        route('backend.collectible-copies.images.destroy', [
            $this->copy,
            $image,
        ])
    );

    $response->assertRedirect(
        route('backend.collectible-copies.edit', $this->copy)
    );

    $response->assertSessionHas('success');

    $this->assertDatabaseMissing('collectible_copy_images', [
        'id' => $image->id,
    ]);

    $this->assertDatabaseHas('collectible_copies', [
        'id' => $this->copy->id,
    ]);

    Storage::disk('personal-images')->assertMissing($path);
});

test('een ongeldig afbeeldingsbestand wordt geweigerd', function () {
    $response = $this->actingAs($this->owner)->post(
        route('backend.collectible-copies.images.store', $this->copy),
        [
            'image' => UploadedFile::fake()->create(
                'ongeldig.txt',
                10,
                'text/plain'
            ),
            'image_type' => 'front',
        ]
    );

    $response->assertSessionHasErrors(['image']);

    $this->assertDatabaseCount('collectible_copy_images', 0);

    $this->assertSame([], Storage::disk('personal-images')->allFiles());
});

test('afbeeldingen van andere gebruikers kunnen niet worden beheerd', function (bool $isAdmin) {
    $otherUser = User::factory()->create([
        'is_admin' => $isAdmin,
    ]);

    $path = UploadedFile::fake()
        ->image('origineel.jpg')
        ->store('collectible-copies', 'personal-images');

    $image = $this->copy->images()->create([
        'path' => $path,
        'image_type' => 'front',
        'alt_text' => 'Originele afbeelding',
        'is_primary' => false,
    ]);

    $this->actingAs($otherUser)->post(
        route('backend.collectible-copies.images.store', $this->copy),
        [
            'image' => UploadedFile::fake()->image('onbevoegd.jpg'),
            'image_type' => 'front',
        ]
    )->assertNotFound();

    $this->actingAs($otherUser)->put(
        route('backend.collectible-copies.images.update', [
            $this->copy,
            $image,
        ]),
        [
            'image_type' => 'back',
            'alt_text' => 'Onbevoegde wijziging',
        ]
    )->assertNotFound();

    $this->actingAs($otherUser)->delete(
        route('backend.collectible-copies.images.destroy', [
            $this->copy,
            $image,
        ])
    )->assertNotFound();

    $this->assertDatabaseCount('collectible_copy_images', 1);

    $this->assertDatabaseHas('collectible_copy_images', [
        'id' => $image->id,
        'collectible_copy_id' => $this->copy->id,
        'path' => $path,
        'image_type' => 'front',
        'alt_text' => 'Originele afbeelding',
    ]);

    Storage::disk('personal-images')->assertExists($path);

    $this->assertSame([$path], Storage::disk('personal-images')->allFiles());
})->with([
    'gewone gebruiker' => [false],
    'administrator' => [true],
]);

test('een afbeelding kan niet via een ander eigen verzamelexemplaar worden beheerd', function () {
    $secondCopy = CollectibleCopy::create([
        'user_id' => $this->owner->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $path = UploadedFile::fake()
        ->image('origineel.jpg')
        ->store('collectible-copies', 'personal-images');

    $image = $this->copy->images()->create([
        'path' => $path,
        'image_type' => 'front',
        'alt_text' => 'Originele afbeelding',
        'is_primary' => false,
    ]);

    $this->actingAs($this->owner)->put(
        route('backend.collectible-copies.images.update', [
            $secondCopy,
            $image,
        ]),
        [
            'image_type' => 'back',
            'alt_text' => 'Onjuiste wijziging',
        ]
    )->assertNotFound();

    $this->actingAs($this->owner)->delete(
        route('backend.collectible-copies.images.destroy', [
            $secondCopy,
            $image,
        ])
    )->assertNotFound();

    $this->assertDatabaseHas('collectible_copy_images', [
        'id' => $image->id,
        'collectible_copy_id' => $this->copy->id,
        'path' => $path,
        'image_type' => 'front',
        'alt_text' => 'Originele afbeelding',
    ]);

    Storage::disk('personal-images')->assertExists($path);
});
