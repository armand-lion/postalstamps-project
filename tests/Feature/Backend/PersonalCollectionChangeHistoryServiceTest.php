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
use App\Models\PersonalCollectionChangeLog;
use App\Models\Stamp;
use App\Models\StampCopy;
use App\Models\User;
use App\Services\PersonalCollectionChangeHistoryService;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->service = app(PersonalCollectionChangeHistoryService::class);

    $this->owner = User::factory()->create();
    $this->otherUser = User::factory()->create();

    $this->stamp = Stamp::factory()->create();

    $this->stampCopy = StampCopy::create([
        'user_id' => $this->owner->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ])->refresh();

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
    ])->refresh();
});

test('het aanmaken van een persoonlijk exemplaar wordt geregistreerd', function () {
    DB::transaction(function () {
        $batch = $this->service->createBatch(
            $this->owner,
            PersonalCollectionOperation::Create
        );

        $copy = StampCopy::create([
            'user_id' => $this->owner->id,
            'stamp_id' => $this->stamp->id,
            'quantity' => 3,
            'acquisition_date' => '2026-11-30',
            'purchase_price' => '12.50',
            'purchase_currency' => 'EUR',
            'is_variant' => false,
        ])->refresh();

        $log = $this->service->recordCreation(
            $batch,
            $copy,
            $copy
        );

        $this->service->finalizeBatch($batch);

        $log->refresh();
        $batch->refresh();

        expect($batch->user_id)->toBe($this->owner->id)
            ->and($batch->operation)->toBe(PersonalCollectionOperation::Create)
            ->and($batch->copy_count)->toBe(1)
            ->and($log->copy_type)->toBe(PersonalCollectionCopyType::StampCopy)
            ->and($log->copy_id)->toBe($copy->id)
            ->and($log->object_id)->toBe($this->stamp->id)
            ->and($log->object_name)->toBe($this->stamp->name)
            ->and($log->entity_type)->toBe(PersonalCollectionEntityType::Copy)
            ->and($log->entity_id)->toBe($copy->id)
            ->and($log->action)->toBe(PersonalCollectionChangeAction::Created)
            ->and($log->old_values)->toBeNull()
            ->and($log->new_values['quantity'])->toBe(3)
            ->and($log->new_values['acquisition_date'])->toBe('2026-11-30')
            ->and($log->new_values['purchase_price'])->toBe('12.50')
            ->and($log->new_values['is_variant'])->toBeFalse()
            ->and($log->new_values['notes'])->toBeNull();

        expect($log->new_values)
            ->not->toHaveKey('user_id')
            ->not->toHaveKey('created_at')
            ->not->toHaveKey('updated_at');
    });

    $this->assertDatabaseCount('personal_collection_change_batches', 1);
    $this->assertDatabaseCount('personal_collection_change_logs', 1);
});

test('uitsluitend daadwerkelijk gewijzigde velden worden geregistreerd', function () {
    DB::transaction(function () {
        $batch = $this->service->createBatch(
            $this->owner,
            PersonalCollectionOperation::Update
        );

        $before = $this->service->snapshot($this->stampCopy);

        $this->stampCopy->update([
            'quantity' => 5,
            'notes' => 'Nieuwe persoonlijke opmerking',
        ]);

        $this->stampCopy->refresh();

        $log = $this->service->recordUpdate(
            $batch,
            $this->stampCopy,
            $this->stampCopy,
            $before
        );

        $this->service->finalizeBatch($batch);

        expect($log)->not->toBeNull();

        $log->refresh();

        expect($log->action)->toBe(PersonalCollectionChangeAction::Updated)
            ->and($log->old_values)->toEqual([
                'quantity' => 1,
                'notes' => null,
            ])
            ->and($log->new_values)->toEqual([
                'quantity' => 5,
                'notes' => 'Nieuwe persoonlijke opmerking',
            ])
            ->and($batch->refresh()->copy_count)->toBe(1);
    });

    $this->assertDatabaseCount('personal_collection_change_logs', 1);
});

test('de wijzigingsgeschiedenis blijft behouden na het verwijderen van een exemplaar', function () {
    $copyId = $this->collectibleCopy->id;

    DB::transaction(function () {
        $batch = $this->service->createBatch(
            $this->owner,
            PersonalCollectionOperation::Delete
        );

        $log = $this->service->recordDeletion(
            $batch,
            $this->collectibleCopy,
            $this->collectibleCopy
        );

        $this->collectibleCopy->delete();

        $this->service->finalizeBatch($batch);

        $log->refresh();

        expect($log->action)->toBe(PersonalCollectionChangeAction::Deleted)
            ->and($log->copy_type)->toBe(PersonalCollectionCopyType::CollectibleCopy)
            ->and($log->object_name)->toBe('Test FDC')
            ->and($log->old_values['quantity'])->toBe(1)
            ->and($log->new_values)->toBeNull()
            ->and($batch->refresh()->copy_count)->toBe(1);
    });

    $this->assertDatabaseMissing('collectible_copies', [
        'id' => $copyId,
    ]);

    $this->assertDatabaseHas('personal_collection_change_logs', [
        'copy_type' => 'collectible_copy',
        'copy_id' => $copyId,
        'action' => 'deleted',
    ]);
});

test('ongewijzigde gegevens veroorzaken geen geschiedenis en de lege batch wordt verwijderd', function () {
    DB::transaction(function () {
        $batch = $this->service->createBatch(
            $this->owner,
            PersonalCollectionOperation::Update
        );

        $before = $this->service->snapshot($this->stampCopy);

        $log = $this->service->recordUpdate(
            $batch,
            $this->stampCopy,
            $this->stampCopy,
            $before
        );

        expect($log)->toBeNull();

        $this->service->finalizeBatch($batch);
    });

    $this->assertDatabaseCount('personal_collection_change_batches', 0);
    $this->assertDatabaseCount('personal_collection_change_logs', 0);
});

test('meerdere geschiedenisregels per exemplaar worden slechts eenmaal geteld', function () {
    DB::transaction(function () {
        $batch = $this->service->createBatch(
            $this->owner,
            PersonalCollectionOperation::BulkUpdate
        );

        $before = $this->service->snapshot($this->stampCopy);

        $this->stampCopy->update([
            'quantity' => 2,
        ]);

        $this->service->recordUpdate(
            $batch,
            $this->stampCopy,
            $this->stampCopy,
            $before
        );

        $image = $this->stampCopy->images()->create([
            'path' => 'stamp-copies/test.jpg',
            'image_type' => 'front',
            'is_primary' => false,
        ])->refresh();

        $imageLog = $this->service->recordCreation(
            $batch,
            $this->stampCopy,
            $image
        );

        $before = $this->service->snapshot($this->collectibleCopy);

        $this->collectibleCopy->update([
            'quantity' => 4,
        ]);

        $this->service->recordUpdate(
            $batch,
            $this->collectibleCopy,
            $this->collectibleCopy,
            $before
        );

        $this->service->finalizeBatch($batch);

        expect($batch->refresh()->copy_count)->toBe(2)
            ->and($batch->logs()->count())->toBe(3)
            ->and($imageLog->entity_type)->toBe(PersonalCollectionEntityType::Image)
            ->and($imageLog->entity_id)->toBe($image->id);
    });
});

test('een exemplaar van een andere gebruiker wordt geweigerd', function () {
    expect(function () {
        DB::transaction(function () {
            $batch = $this->service->createBatch(
                $this->otherUser,
                PersonalCollectionOperation::Create
            );

            $this->service->recordCreation(
                $batch,
                $this->stampCopy,
                $this->stampCopy
            );
        });
    })->toThrow(
        LogicException::class,
        'Het persoonlijke exemplaar behoort niet toe aan de eigenaar van de wijzigingsbatch.'
    );

    $this->assertDatabaseCount('personal_collection_change_batches', 0);
    $this->assertDatabaseCount('personal_collection_change_logs', 0);
});

test('een afbeelding van een ander exemplaar wordt geweigerd', function () {
    $otherCopy = StampCopy::create([
        'user_id' => $this->owner->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $image = $otherCopy->images()->create([
        'path' => 'stamp-copies/ander-exemplaar.jpg',
        'image_type' => 'front',
        'is_primary' => false,
    ]);

    expect(function () use ($image) {
        DB::transaction(function () use ($image) {
            $batch = $this->service->createBatch(
                $this->owner,
                PersonalCollectionOperation::ImageCreate
            );

            $this->service->recordCreation(
                $batch,
                $this->stampCopy,
                $image
            );
        });
    })->toThrow(
        LogicException::class,
        'De entiteit behoort niet toe aan het opgegeven persoonlijke exemplaar.'
    );

    $this->assertDatabaseCount('personal_collection_change_batches', 0);
    $this->assertDatabaseCount('personal_collection_change_logs', 0);
});

test('een fout draait zowel de persoonlijke wijziging als de geschiedenis terug', function () {
    expect(function () {
        DB::transaction(function () {
            $batch = $this->service->createBatch(
                $this->owner,
                PersonalCollectionOperation::Update
            );

            $before = $this->service->snapshot($this->stampCopy);

            $this->stampCopy->update([
                'quantity' => 10,
            ]);

            $this->service->recordUpdate(
                $batch,
                $this->stampCopy,
                $this->stampCopy,
                $before
            );

            $this->service->finalizeBatch($batch);

            expect(PersonalCollectionChangeBatch::count())->toBe(1)
                ->and(PersonalCollectionChangeLog::count())->toBe(1);

            throw new RuntimeException('Gesimuleerde fout');
        });
    })->toThrow(
        RuntimeException::class,
        'Gesimuleerde fout'
    );

    expect($this->stampCopy->refresh()->quantity)->toBe(1);

    $this->assertDatabaseCount('personal_collection_change_batches', 0);
    $this->assertDatabaseCount('personal_collection_change_logs', 0);
});
