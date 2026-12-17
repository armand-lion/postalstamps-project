<?php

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
});

/*
|--------------------------------------------------------------------------
| Scheiding tussen gebruikers
|--------------------------------------------------------------------------
*/

test('persoonlijke postzegelbulkselecties van verschillende gebruikers blijven gescheiden', function () {
    $firstUser = $this->owner;
    $secondUser = User::factory()->create();

    $firstCopy = StampCopy::create([
        'user_id' => $firstUser->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $secondCopy = StampCopy::create([
        'user_id' => $secondUser->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addStampCopies($firstUser->id, [$firstCopy->id]);
    $service->addStampCopies($secondUser->id, [$secondCopy->id]);

    expect($service->getSelectedStampCopyIds($firstUser->id))
        ->toBe([$firstCopy->id])
        ->and($service->getSelectedStampCopyIds($secondUser->id))
        ->toBe([$secondCopy->id]);
});

test('persoonlijke bulkselecties van verzamelexemplaren van verschillende gebruikers blijven gescheiden', function () {
    $firstUser = $this->owner;
    $secondUser = User::factory()->create();

    $firstCopy = CollectibleCopy::create([
        'user_id' => $firstUser->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $secondCopy = CollectibleCopy::create([
        'user_id' => $secondUser->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addCollectibleCopies($firstUser->id, [$firstCopy->id]);
    $service->addCollectibleCopies($secondUser->id, [$secondCopy->id]);

    expect($service->getSelectedCollectibleCopyIds($firstUser->id))
        ->toBe([$firstCopy->id])
        ->and($service->getSelectedCollectibleCopyIds($secondUser->id))
        ->toBe([$secondCopy->id]);
});

/*
|--------------------------------------------------------------------------
| Scheiding tussen beide typen exemplaren
|--------------------------------------------------------------------------
*/

test('postzegel- en verzamelexemplaarselecties blijven binnen dezelfde gebruiker gescheiden', function () {
    $user = $this->owner;

    $stampCopy = StampCopy::create([
        'user_id' => $user->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $collectibleCopy = CollectibleCopy::create([
        'user_id' => $user->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addStampCopies($user->id, [$stampCopy->id]);

    $service->addCollectibleCopies($user->id, [
        $collectibleCopy->id,
    ]);

    expect($service->getSelectedStampCopyIds($user->id))
        ->toBe([$stampCopy->id])
        ->and($service->getSelectedCollectibleCopyIds($user->id))
        ->toBe([$collectibleCopy->id]);
});

/*
|--------------------------------------------------------------------------
| Dubbele selecties voorkomen
|--------------------------------------------------------------------------
*/

test('dubbele postzegelexemplaren worden slechts eenmaal geselecteerd', function () {
    $user = $this->owner;

    $copy = StampCopy::create([
        'user_id' => $user->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addStampCopies($user->id, [$copy->id]);
    $service->addStampCopies($user->id, [$copy->id]);

    expect($service->getSelectedStampCopyIds($user->id))
        ->toBe([$copy->id])
        ->and($service->countStampCopies($user->id))
        ->toBe(1);
});

test('dubbele verzamelexemplaren worden slechts eenmaal geselecteerd', function () {
    $user = $this->owner;

    $copy = CollectibleCopy::create([
        'user_id' => $user->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addCollectibleCopies($user->id, [$copy->id]);
    $service->addCollectibleCopies($user->id, [$copy->id]);

    expect($service->getSelectedCollectibleCopyIds($user->id))
        ->toBe([$copy->id])
        ->and($service->countCollectibleCopies($user->id))
        ->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Verwijderde exemplaren automatisch uit selectie verwijderen
|--------------------------------------------------------------------------
*/

test('verwijderde postzegelexemplaren worden automatisch uit de selectie verwijderd', function () {
    $user = $this->owner;

    $firstCopy = StampCopy::create([
        'user_id' => $user->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $secondCopy = StampCopy::create([
        'user_id' => $user->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addStampCopies($user->id, [
        $firstCopy->id,
        $secondCopy->id,
    ]);

    $firstCopy->delete();

    expect($service->getSelectedStampCopyIds($user->id))
        ->toBe([$secondCopy->id])
        ->and($service->countStampCopies($user->id))
        ->toBe(1);
});

test('verwijderde verzamelexemplaren worden automatisch uit de selectie verwijderd', function () {
    $user = $this->owner;

    $firstCopy = CollectibleCopy::create([
        'user_id' => $user->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $secondCopy = CollectibleCopy::create([
        'user_id' => $user->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addCollectibleCopies($user->id, [
        $firstCopy->id,
        $secondCopy->id,
    ]);

    $firstCopy->delete();

    expect($service->getSelectedCollectibleCopyIds($user->id))
        ->toBe([$secondCopy->id])
        ->and($service->countCollectibleCopies($user->id))
        ->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Selecties gedeeltelijk verwijderen
|--------------------------------------------------------------------------
*/

test('postzegelexemplaren kunnen gedeeltelijk uit de selectie worden verwijderd', function () {
    $user = $this->owner;

    $copies = collect(range(1, 3))->map(
        fn () => StampCopy::create([
            'user_id' => $user->id,
            'stamp_id' => $this->stamp->id,
            'quantity' => 1,
        ])
    );

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addStampCopies($user->id, $copies->pluck('id')->all());

    $service->removeStampCopies($user->id, [
        $copies[1]->id,
    ]);

    expect($service->getSelectedStampCopyIds($user->id))
        ->toBe([
            $copies[0]->id,
            $copies[2]->id,
        ])
        ->and($service->countStampCopies($user->id))
        ->toBe(2);
});

test('verzamelexemplaren kunnen gedeeltelijk uit de selectie worden verwijderd', function () {
    $user = $this->owner;

    $copies = collect(range(1, 3))->map(
        fn () => CollectibleCopy::create([
            'user_id' => $user->id,
            'collectible_id' => $this->collectible->id,
            'quantity' => 1,
        ])
    );

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addCollectibleCopies($user->id, $copies->pluck('id')->all());

    $service->removeCollectibleCopies($user->id, [
        $copies[1]->id,
    ]);

    expect($service->getSelectedCollectibleCopyIds($user->id))
        ->toBe([
            $copies[0]->id,
            $copies[2]->id,
        ])
        ->and($service->countCollectibleCopies($user->id))
        ->toBe(2);
});

/*
|--------------------------------------------------------------------------
| Volledige selecties wissen
|--------------------------------------------------------------------------
*/

test('de volledige postzegelselectie kan worden gewist zonder andere selecties te beïnvloeden', function () {
    $user = $this->owner;

    $stampCopy = StampCopy::create([
        'user_id' => $user->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $collectibleCopy = CollectibleCopy::create([
        'user_id' => $user->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addStampCopies($user->id, [$stampCopy->id]);

    $service->addCollectibleCopies($user->id, [
        $collectibleCopy->id,
    ]);

    $service->clearStampCopies($user->id);

    expect($service->getSelectedStampCopyIds($user->id))
        ->toBe([])
        ->and($service->getSelectedCollectibleCopyIds($user->id))
        ->toBe([$collectibleCopy->id]);
});

test('de volledige verzamelexemplaarselectie kan worden gewist zonder andere selecties te beïnvloeden', function () {
    $user = $this->owner;

    $stampCopy = StampCopy::create([
        'user_id' => $user->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $collectibleCopy = CollectibleCopy::create([
        'user_id' => $user->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addStampCopies($user->id, [$stampCopy->id]);

    $service->addCollectibleCopies($user->id, [
        $collectibleCopy->id,
    ]);

    $service->clearCollectibleCopies($user->id);

    expect($service->getSelectedCollectibleCopyIds($user->id))
        ->toBe([])
        ->and($service->getSelectedStampCopyIds($user->id))
        ->toBe([$stampCopy->id]);
});

/*
|--------------------------------------------------------------------------
| Beveiliging: eigenaarschap van persoonlijke exemplaren
|--------------------------------------------------------------------------
*/

test('postzegelexemplaren van andere gebruikers kunnen niet aan de selectie worden toegevoegd', function () {
    $otherUser = User::factory()->create();

    $otherCopy = StampCopy::create([
        'user_id' => $otherUser->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    expect(fn () => $service->addStampCopies(
        $this->owner->id,
        [$otherCopy->id]
    ))->toThrow(InvalidArgumentException::class);

    expect($service->getSelectedStampCopyIds($this->owner->id))
        ->toBe([]);
});

test('verzamelexemplaren van andere gebruikers kunnen niet aan de selectie worden toegevoegd', function () {
    $otherUser = User::factory()->create();

    $otherCopy = CollectibleCopy::create([
        'user_id' => $otherUser->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    expect(fn () => $service->addCollectibleCopies(
        $this->owner->id,
        [$otherCopy->id]
    ))->toThrow(InvalidArgumentException::class);

    expect($service->getSelectedCollectibleCopyIds($this->owner->id))
        ->toBe([]);
});

/*
|--------------------------------------------------------------------------
| Beveiliging: bestaande selectie beschermen
|--------------------------------------------------------------------------
*/

test('een ongeldige postzegeltoevoeging laat de bestaande selectie intact', function () {
    $validCopy = StampCopy::create([
        'user_id' => $this->owner->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $otherUser = User::factory()->create();

    $foreignCopy = StampCopy::create([
        'user_id' => $otherUser->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addStampCopies($this->owner->id, [$validCopy->id]);

    expect(fn () => $service->addStampCopies(
        $this->owner->id,
        [$foreignCopy->id]
    ))->toThrow(InvalidArgumentException::class);

    expect($service->getSelectedStampCopyIds($this->owner->id))
        ->toBe([$validCopy->id]);
});

test('een ongeldige verzamelexemplaartoevoeging laat de bestaande selectie intact', function () {
    $validCopy = CollectibleCopy::create([
        'user_id' => $this->owner->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $otherUser = User::factory()->create();

    $foreignCopy = CollectibleCopy::create([
        'user_id' => $otherUser->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addCollectibleCopies($this->owner->id, [$validCopy->id]);

    expect(fn () => $service->addCollectibleCopies(
        $this->owner->id,
        [$foreignCopy->id]
    ))->toThrow(InvalidArgumentException::class);

    expect($service->getSelectedCollectibleCopyIds($this->owner->id))
        ->toBe([$validCopy->id]);
});

/*
|--------------------------------------------------------------------------
| Validatie van geselecteerde exemplaren
|--------------------------------------------------------------------------
*/

test('niet-bestaande postzegelexemplaren kunnen niet worden geselecteerd', function () {
    $service = app(PersonalCopyBulkSelectionService::class);

    expect(fn () => $service->addStampCopies(
        $this->owner->id,
        [999999]
    ))->toThrow(InvalidArgumentException::class);

    expect($service->getSelectedStampCopyIds($this->owner->id))
        ->toBe([]);
});

test('niet-bestaande verzamelexemplaren kunnen niet worden geselecteerd', function () {
    $service = app(PersonalCopyBulkSelectionService::class);

    expect(fn () => $service->addCollectibleCopies(
        $this->owner->id,
        [999999]
    ))->toThrow(InvalidArgumentException::class);

    expect($service->getSelectedCollectibleCopyIds($this->owner->id))
        ->toBe([]);
});

test('een gemengde selectie met een postzegelexemplaar van een andere gebruiker wordt volledig geweigerd', function () {
    $validCopy = StampCopy::create([
        'user_id' => $this->owner->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $otherUser = User::factory()->create();

    $foreignCopy = StampCopy::create([
        'user_id' => $otherUser->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    expect(fn () => $service->addStampCopies(
        $this->owner->id,
        [$validCopy->id, $foreignCopy->id]
    ))->toThrow(InvalidArgumentException::class);

    expect($service->getSelectedStampCopyIds($this->owner->id))
        ->toBe([]);
});

test('een gemengde selectie met een verzamelexemplaar van een andere gebruiker wordt volledig geweigerd', function () {
    $validCopy = CollectibleCopy::create([
        'user_id' => $this->owner->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $otherUser = User::factory()->create();

    $foreignCopy = CollectibleCopy::create([
        'user_id' => $otherUser->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    expect(fn () => $service->addCollectibleCopies(
        $this->owner->id,
        [$validCopy->id, $foreignCopy->id]
    ))->toThrow(InvalidArgumentException::class);

    expect($service->getSelectedCollectibleCopyIds($this->owner->id))
        ->toBe([]);
});

/*
|--------------------------------------------------------------------------
| Idempotentie van selectieacties
|--------------------------------------------------------------------------
*/

test('een reeds gedeselecteerd postzegelexemplaar opnieuw verwijderen veroorzaakt geen fout', function () {
    $copy = StampCopy::create([
        'user_id' => $this->owner->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addStampCopies($this->owner->id, [$copy->id]);

    $service->removeStampCopies($this->owner->id, [$copy->id]);

    $service->removeStampCopies($this->owner->id, [$copy->id]);

    expect($service->getSelectedStampCopyIds($this->owner->id))
        ->toBe([]);
});

test('een reeds gedeselecteerd verzamelexemplaar opnieuw verwijderen veroorzaakt geen fout', function () {
    $copy = CollectibleCopy::create([
        'user_id' => $this->owner->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $service = app(PersonalCopyBulkSelectionService::class);

    $service->addCollectibleCopies($this->owner->id, [$copy->id]);

    $service->removeCollectibleCopies($this->owner->id, [$copy->id]);

    $service->removeCollectibleCopies($this->owner->id, [$copy->id]);

    expect($service->getSelectedCollectibleCopyIds($this->owner->id))
        ->toBe([]);
});

test('een lege postzegelselectie kan meerdere keren worden gewist', function () {
    $service = app(PersonalCopyBulkSelectionService::class);

    $service->clearStampCopies($this->owner->id);
    $service->clearStampCopies($this->owner->id);

    expect($service->getSelectedStampCopyIds($this->owner->id))
        ->toBe([])
        ->and($service->countStampCopies($this->owner->id))
        ->toBe(0);
});

test('een lege verzamelexemplaarselectie kan meerdere keren worden gewist', function () {
    $service = app(PersonalCopyBulkSelectionService::class);

    $service->clearCollectibleCopies($this->owner->id);
    $service->clearCollectibleCopies($this->owner->id);

    expect($service->getSelectedCollectibleCopyIds($this->owner->id))
        ->toBe([])
        ->and($service->countCollectibleCopies($this->owner->id))
        ->toBe(0);
});
