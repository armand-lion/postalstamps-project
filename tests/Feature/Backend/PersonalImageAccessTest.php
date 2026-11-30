<?php

use App\Models\Collectible;
use App\Models\CollectibleCopy;
use App\Models\CollectibleType;
use App\Models\Country;
use App\Models\Stamp;
use App\Models\StampCopy;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('personal-images');
    Storage::fake('public');

    $this->owner = User::factory()->create([
        'is_admin' => false,
    ]);

    $this->otherUser = User::factory()->create([
        'is_admin' => false,
    ]);

    $this->administrator = User::factory()->create([
        'is_admin' => true,
    ]);

    $country = Country::factory()->create();

    $stamp = Stamp::factory()->create([
        'country_id' => $country->id,
        'issue_year' => 2026,
    ]);

    $this->stampCopy = StampCopy::create([
        'user_id' => $this->owner->id,
        'stamp_id' => $stamp->id,
        'quantity' => 1,
    ]);

    $this->otherStampCopy = StampCopy::create([
        'user_id' => $this->owner->id,
        'stamp_id' => $stamp->id,
        'quantity' => 1,
    ]);

    $collectibleType = CollectibleType::create([
        'slug' => 'fdc',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $collectible = Collectible::create([
        'collectible_type_id' => $collectibleType->id,
        'country_id' => $country->id,
        'name' => 'Test FDC',
        'issue_year' => 2026,
    ]);

    $this->collectibleCopy = CollectibleCopy::create([
        'user_id' => $this->owner->id,
        'collectible_id' => $collectible->id,
        'quantity' => 1,
    ]);

    $this->otherCollectibleCopy = CollectibleCopy::create([
        'user_id' => $this->owner->id,
        'collectible_id' => $collectible->id,
        'quantity' => 1,
    ]);

    $stampPath = UploadedFile::fake()
        ->image('postzegel.jpg')
        ->store('stamp-copies', 'personal-images');

    $collectiblePath = UploadedFile::fake()
        ->image('verzamelobject.jpg')
        ->store('collectible-copies', 'personal-images');

    $this->stampImage = $this->stampCopy->images()->create([
        'path' => $stampPath,
        'image_type' => 'front',
        'is_primary' => false,
    ]);

    $this->collectibleImage = $this->collectibleCopy->images()->create([
        'path' => $collectiblePath,
        'image_type' => 'front',
        'is_primary' => false,
    ]);
});

dataset('personal image types', [
    'postzegelexemplaar' => ['stamp'],
    'verzamelexemplaar' => ['collectible'],
]);

test('de eigenaar kan een persoonlijke afbeelding beveiligd bekijken', function (string $type) {
    $copy = $type === 'stamp'
        ? $this->stampCopy
        : $this->collectibleCopy;

    $image = $type === 'stamp'
        ? $this->stampImage
        : $this->collectibleImage;

    $routeName = $type === 'stamp'
        ? 'backend.stamp-copies.images.show'
        : 'backend.collectible-copies.images.show';

    $response = $this->actingAs($this->owner)
        ->get(route($routeName, [$copy, $image]));

    $response->assertOk();
    $response->assertHeader('Content-Type', 'image/jpeg');
    $response->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->assertStringContainsString(
        'private',
        $response->headers->get('Cache-Control')
    );

    $this->assertStringContainsString(
        'no-store',
        $response->headers->get('Cache-Control')
    );

    $this->assertSame(
        Storage::disk('personal-images')->get($image->path),
        $response->streamedContent()
    );

    Storage::disk('public')->assertMissing($image->path);
})->with('personal image types');

test('een andere gebruiker kan geen persoonlijke afbeelding bekijken', function (string $type) {
    $copy = $type === 'stamp'
        ? $this->stampCopy
        : $this->collectibleCopy;

    $image = $type === 'stamp'
        ? $this->stampImage
        : $this->collectibleImage;

    $routeName = $type === 'stamp'
        ? 'backend.stamp-copies.images.show'
        : 'backend.collectible-copies.images.show';

    $this->actingAs($this->otherUser)
        ->get(route($routeName, [$copy, $image]))
        ->assertNotFound();
})->with('personal image types');

test('een administrator kan geen persoonlijke afbeelding van een andere gebruiker bekijken', function (string $type) {
    $copy = $type === 'stamp'
        ? $this->stampCopy
        : $this->collectibleCopy;

    $image = $type === 'stamp'
        ? $this->stampImage
        : $this->collectibleImage;

    $routeName = $type === 'stamp'
        ? 'backend.stamp-copies.images.show'
        : 'backend.collectible-copies.images.show';

    $this->actingAs($this->administrator)
        ->get(route($routeName, [$copy, $image]))
        ->assertNotFound();
})->with('personal image types');

test('een niet ingelogde bezoeker kan geen persoonlijke afbeelding bekijken', function (string $type) {
    $copy = $type === 'stamp'
        ? $this->stampCopy
        : $this->collectibleCopy;

    $image = $type === 'stamp'
        ? $this->stampImage
        : $this->collectibleImage;

    $routeName = $type === 'stamp'
        ? 'backend.stamp-copies.images.show'
        : 'backend.collectible-copies.images.show';

    $this->get(route($routeName, [$copy, $image]))
        ->assertRedirect(route('login'));
})->with('personal image types');

test('een persoonlijke afbeelding kan niet via een ander eigen exemplaar worden bekeken', function (string $type) {
    $copy = $type === 'stamp'
        ? $this->otherStampCopy
        : $this->otherCollectibleCopy;

    $image = $type === 'stamp'
        ? $this->stampImage
        : $this->collectibleImage;

    $routeName = $type === 'stamp'
        ? 'backend.stamp-copies.images.show'
        : 'backend.collectible-copies.images.show';

    $this->actingAs($this->owner)
        ->get(route($routeName, [$copy, $image]))
        ->assertNotFound();
})->with('personal image types');

test('een ontbrekend persoonlijk afbeeldingsbestand geeft een 404 foutmelding', function (string $type) {
    $copy = $type === 'stamp'
        ? $this->stampCopy
        : $this->collectibleCopy;

    $image = $type === 'stamp'
        ? $this->stampImage
        : $this->collectibleImage;

    $routeName = $type === 'stamp'
        ? 'backend.stamp-copies.images.show'
        : 'backend.collectible-copies.images.show';

    Storage::disk('personal-images')->delete($image->path);

    $this->actingAs($this->owner)
        ->get(route($routeName, [$copy, $image]))
        ->assertNotFound();
})->with('personal image types');
