<?php

use App\Enums\PersonalCollectionChangeAction;
use App\Enums\PersonalCollectionCopyType;
use App\Enums\PersonalCollectionEntityType;
use App\Enums\PersonalCollectionOperation;
use App\Models\Collectible;
use App\Models\CollectibleType;
use App\Models\Condition;
use App\Models\Country;
use App\Models\PersonalCollectionChangeBatch;
use App\Models\PersonalCollectionChangeLog;
use App\Models\Stamp;
use App\Models\User;
use App\Services\ImageManagementService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('personal-images');
    Storage::fake('public');

    $this->imageService = app(ImageManagementService::class);

    $this->owner = User::factory()->create();

    $this->condition = Condition::create([
        'slug' => 'postfris',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->stamp = Stamp::factory()->create();

    $this->stampCopy = $this->owner->stampCopies()->create([
        'stamp_id' => $this->stamp->id,
        'condition_id' => $this->condition->id,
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

    $this->collectibleCopy = $this->owner->collectibleCopies()->create([
        'collectible_id' => $this->collectible->id,
        'condition_id' => $this->condition->id,
        'quantity' => 1,
    ]);
});

test('een persoonlijke afbeeldingsupload wordt geregistreerd in de wijzigingsgeschiedenis', function (
    string $copyProperty,
    PersonalCollectionCopyType $copyType
) {
    $copy = $this->{$copyProperty};

    $image = $this->imageService->uploadImage(
        $copy,
        UploadedFile::fake()->image('voorzijde.jpg'),
        'front',
        'Voorzijde'
    );

    Storage::disk('personal-images')->assertExists($image->path);

    $this->assertDatabaseCount('personal_collection_change_batches', 1);
    $this->assertDatabaseCount('personal_collection_change_logs', 1);

    $batch = PersonalCollectionChangeBatch::sole();

    expect($batch->user_id)->toBe($this->owner->id)
        ->and($batch->operation)->toBe(PersonalCollectionOperation::ImageCreate)
        ->and($batch->copy_count)->toBe(1);

    $log = PersonalCollectionChangeLog::sole();

    expect($log->personal_collection_change_batch_id)->toBe($batch->id)
        ->and($log->copy_type)->toBe($copyType)
        ->and($log->copy_id)->toBe($copy->id)
        ->and($log->entity_type)->toBe(PersonalCollectionEntityType::Image)
        ->and($log->entity_id)->toBe($image->id)
        ->and($log->action)->toBe(PersonalCollectionChangeAction::Created)
        ->and($log->old_values)->toBeNull()
        ->and($log->new_values)->toEqual([
            'path' => $image->path,
            'image_type' => 'front',
            'alt_text' => 'Voorzijde',
            'is_primary' => false,
        ]);
})->with([
    'persoonlijk postzegelexemplaar' => [
        'stampCopy',
        PersonalCollectionCopyType::StampCopy,
    ],
    'persoonlijk verzamelobject' => [
        'collectibleCopy',
        PersonalCollectionCopyType::CollectibleCopy,
    ],
]);

test('gewijzigde afbeeldingsgegevens en bestandsvervanging worden geregistreerd', function (
    string $copyProperty,
    PersonalCollectionCopyType $copyType
) {
    $copy = $this->{$copyProperty};

    $image = $this->imageService->uploadImage(
        $copy,
        UploadedFile::fake()->image('voorzijde.jpg'),
        'front',
        'Voorzijde'
    );

    $oldPath = $image->path;

    $this->imageService->updateImage(
        $copy,
        $image,
        'back',
        'Achterzijde'
    );

    $image->refresh();

    expect($image->path)->toBe($oldPath);

    $this->imageService->updateImage(
        $copy,
        $image,
        'back',
        'Achterzijde',
        UploadedFile::fake()->image('vervanging.jpg')
    );

    $image->refresh();

    expect($image->path)->not->toBe($oldPath);

    Storage::disk('personal-images')->assertExists($image->path);
    Storage::disk('personal-images')->assertMissing($oldPath);

    $this->assertDatabaseCount('personal_collection_change_batches', 3);
    $this->assertDatabaseCount('personal_collection_change_logs', 3);

    $updateBatches = PersonalCollectionChangeBatch::query()
        ->where('operation', PersonalCollectionOperation::ImageUpdate->value)
        ->orderBy('id')
        ->get();

    expect($updateBatches)->toHaveCount(2);

    $metadataLog = $updateBatches[0]->logs()->sole();

    expect($metadataLog->copy_type)->toBe($copyType)
        ->and($metadataLog->copy_id)->toBe($copy->id)
        ->and($metadataLog->entity_type)->toBe(PersonalCollectionEntityType::Image)
        ->and($metadataLog->entity_id)->toBe($image->id)
        ->and($metadataLog->action)->toBe(PersonalCollectionChangeAction::Updated)
        ->and($metadataLog->old_values)->toEqual([
            'image_type' => 'front',
            'alt_text' => 'Voorzijde',
        ])
        ->and($metadataLog->new_values)->toEqual([
            'image_type' => 'back',
            'alt_text' => 'Achterzijde',
        ]);

    $replacementLog = $updateBatches[1]->logs()->sole();

    expect($replacementLog->copy_type)->toBe($copyType)
        ->and($replacementLog->copy_id)->toBe($copy->id)
        ->and($replacementLog->entity_type)->toBe(PersonalCollectionEntityType::Image)
        ->and($replacementLog->entity_id)->toBe($image->id)
        ->and($replacementLog->action)->toBe(PersonalCollectionChangeAction::Updated)
        ->and($replacementLog->old_values)->toEqual([
            'path' => $oldPath,
        ])
        ->and($replacementLog->new_values)->toEqual([
            'path' => $image->path,
        ]);
})->with([
    'persoonlijk postzegelexemplaar' => [
        'stampCopy',
        PersonalCollectionCopyType::StampCopy,
    ],
    'persoonlijk verzamelobject' => [
        'collectibleCopy',
        PersonalCollectionCopyType::CollectibleCopy,
    ],
]);

test('een verwijderde persoonlijke afbeelding blijft geregistreerd in de wijzigingsgeschiedenis', function (
    string $copyProperty,
    PersonalCollectionCopyType $copyType
) {
    $copy = $this->{$copyProperty};

    $image = $this->imageService->uploadImage(
        $copy,
        UploadedFile::fake()->image('voorzijde.jpg'),
        'front',
        'Voorzijde'
    );

    $imageId = $image->id;
    $path = $image->path;

    $this->imageService->deleteImage($image);

    Storage::disk('personal-images')->assertMissing($path);

    $this->assertDatabaseMissing($image->getTable(), [
        'id' => $imageId,
    ]);

    $this->assertDatabaseHas($copy->getTable(), [
        'id' => $copy->id,
    ]);

    $this->assertDatabaseCount('personal_collection_change_batches', 2);
    $this->assertDatabaseCount('personal_collection_change_logs', 2);

    $batch = PersonalCollectionChangeBatch::query()
        ->where('operation', PersonalCollectionOperation::ImageDelete->value)
        ->sole();

    expect($batch->user_id)->toBe($this->owner->id)
        ->and($batch->copy_count)->toBe(1);

    $log = $batch->logs()->sole();

    expect($log->copy_type)->toBe($copyType)
        ->and($log->copy_id)->toBe($copy->id)
        ->and($log->entity_type)->toBe(PersonalCollectionEntityType::Image)
        ->and($log->entity_id)->toBe($imageId)
        ->and($log->action)->toBe(PersonalCollectionChangeAction::Deleted)
        ->and($log->old_values)->toEqual([
            'path' => $path,
            'image_type' => 'front',
            'alt_text' => 'Voorzijde',
            'is_primary' => false,
        ])
        ->and($log->new_values)->toBeNull();
})->with([
    'persoonlijk postzegelexemplaar' => [
        'stampCopy',
        PersonalCollectionCopyType::StampCopy,
    ],
    'persoonlijk verzamelobject' => [
        'collectibleCopy',
        PersonalCollectionCopyType::CollectibleCopy,
    ],
]);

test('ongewijzigde persoonlijke afbeeldingsgegevens veroorzaken geen nieuwe geschiedenis', function () {
    $image = $this->imageService->uploadImage(
        $this->stampCopy,
        UploadedFile::fake()->image('voorzijde.jpg'),
        'front',
        'Voorzijde'
    );

    $this->imageService->updateImage(
        $this->stampCopy,
        $image,
        'front',
        'Voorzijde'
    );

    $this->assertDatabaseCount('personal_collection_change_batches', 1);
    $this->assertDatabaseCount('personal_collection_change_logs', 1);
});

test('algemene postzegelafbeeldingen veroorzaken geen persoonlijke wijzigingsgeschiedenis', function () {
    $image = $this->imageService->uploadImage(
        $this->stamp,
        UploadedFile::fake()->image('voorzijde.jpg'),
        'front',
        'Voorzijde'
    );

    $this->imageService->updateImage(
        $this->stamp,
        $image,
        'back',
        'Achterzijde'
    );

    $this->imageService->deleteImage($image);

    $this->assertDatabaseCount('personal_collection_change_batches', 0);
    $this->assertDatabaseCount('personal_collection_change_logs', 0);
});

test('een mislukte geschiedenisregistratie draait de afbeeldingsupload volledig terug', function () {
    $originalDispatcher = PersonalCollectionChangeLog::getEventDispatcher();

    PersonalCollectionChangeLog::setEventDispatcher(
        clone $originalDispatcher
    );

    PersonalCollectionChangeLog::creating(function () {
        throw new RuntimeException(
            'Gesimuleerde fout bij geschiedenisregistratie.'
        );
    });

    try {
        expect(fn () => $this->imageService->uploadImage(
            $this->stampCopy,
            UploadedFile::fake()->image('voorzijde.jpg'),
            'front',
            'Voorzijde'
        ))->toThrow(
            RuntimeException::class,
            'Gesimuleerde fout bij geschiedenisregistratie.'
        );
    } finally {
        PersonalCollectionChangeLog::setEventDispatcher(
            $originalDispatcher
        );
    }

    expect($this->stampCopy->images()->count())->toBe(0);

    expect(
        Storage::disk('personal-images')->allFiles()
    )->toBeEmpty();

    $this->assertDatabaseCount('personal_collection_change_batches', 0);
    $this->assertDatabaseCount('personal_collection_change_logs', 0);
});

test('een mislukte geschiedenisregistratie bij afbeeldingsvervanging behoudt de oorspronkelijke afbeelding', function () {
    $image = $this->imageService->uploadImage(
        $this->stampCopy,
        UploadedFile::fake()->image('voorzijde.jpg'),
        'front',
        'Voorzijde'
    );

    $oldPath = $image->path;

    $originalDispatcher = PersonalCollectionChangeLog::getEventDispatcher();

    PersonalCollectionChangeLog::setEventDispatcher(
        clone $originalDispatcher
    );

    PersonalCollectionChangeLog::creating(function () {
        throw new RuntimeException(
            'Gesimuleerde fout bij geschiedenisregistratie.'
        );
    });

    try {
        expect(fn () => $this->imageService->updateImage(
            $this->stampCopy,
            $image,
            'back',
            'Achterzijde',
            UploadedFile::fake()->image('vervanging.jpg')
        ))->toThrow(
            RuntimeException::class,
            'Gesimuleerde fout bij geschiedenisregistratie.'
        );
    } finally {
        PersonalCollectionChangeLog::setEventDispatcher(
            $originalDispatcher
        );
    }

    $image->refresh();

    expect($image->path)->toBe($oldPath)
        ->and($image->image_type)->toBe('front')
        ->and($image->alt_text)->toBe('Voorzijde');

    Storage::disk('personal-images')->assertExists($oldPath);

    expect(
        Storage::disk('personal-images')->allFiles()
    )->toEqual([$oldPath]);

    $this->assertDatabaseCount('personal_collection_change_batches', 1);
    $this->assertDatabaseCount('personal_collection_change_logs', 1);
});

test('een mislukte geschiedenisregistratie bij afbeeldingsverwijdering behoudt de afbeelding', function () {
    $image = $this->imageService->uploadImage(
        $this->stampCopy,
        UploadedFile::fake()->image('voorzijde.jpg'),
        'front',
        'Voorzijde'
    );

    $imageId = $image->id;
    $path = $image->path;

    $originalDispatcher = PersonalCollectionChangeLog::getEventDispatcher();

    PersonalCollectionChangeLog::setEventDispatcher(
        clone $originalDispatcher
    );

    PersonalCollectionChangeLog::creating(function () {
        throw new RuntimeException(
            'Gesimuleerde fout bij geschiedenisregistratie.'
        );
    });

    try {
        expect(fn () => $this->imageService->deleteImage(
            $image
        ))->toThrow(
            RuntimeException::class,
            'Gesimuleerde fout bij geschiedenisregistratie.'
        );
    } finally {
        PersonalCollectionChangeLog::setEventDispatcher(
            $originalDispatcher
        );
    }

    $this->assertDatabaseHas($image->getTable(), [
        'id' => $imageId,
        'path' => $path,
    ]);

    Storage::disk('personal-images')->assertExists($path);

    $this->assertDatabaseCount('personal_collection_change_batches', 1);
    $this->assertDatabaseCount('personal_collection_change_logs', 1);
});
