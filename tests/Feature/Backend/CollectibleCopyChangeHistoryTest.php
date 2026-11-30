<?php

use App\Enums\PersonalCollectionChangeAction;
use App\Enums\PersonalCollectionEntityType;
use App\Enums\PersonalCollectionOperation;
use App\Models\Collectible;
use App\Models\CollectibleType;
use App\Models\Condition;
use App\Models\Country;
use App\Models\PersonalCollectionChangeBatch;
use App\Models\PersonalCollectionChangeLog;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create();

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

    $this->condition = Condition::create([
        'slug' => 'postfris',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->collectibleCopy = $this->owner->collectibleCopies()->create([
        'collectible_id' => $this->collectible->id,
        'condition_id' => $this->condition->id,
        'quantity' => 1,
        'is_variant' => false,
    ]);
});

test('nieuwe gewijzigde en verwijderde variantvertalingen worden geregistreerd', function () {
    $this->collectibleCopy->update([
        'is_variant' => true,
    ]);

    $dutchTranslation = $this->collectibleCopy->translations()->create([
        'locale' => 'nl',
        'variant_description' => 'Afwijkende kleur',
    ]);

    $germanTranslation = $this->collectibleCopy->translations()->create([
        'locale' => 'de',
        'variant_description' => 'Abweichende Farbe',
    ]);

    $response = $this
        ->actingAs($this->owner)
        ->put(route('backend.collectible-copies.update', $this->collectibleCopy), [
            'collectible_id' => $this->collectible->id,
            'condition_id' => $this->condition->id,
            'quantity' => 1,
            'is_variant' => true,
            'translations' => [
                'nl' => [
                    'variant_description' => 'Donkerdere kleur',
                ],
                'en' => [
                    'variant_description' => 'Darker colour',
                ],
                'de' => [
                    'variant_description' => '',
                ],
            ],
        ]);

    $response->assertRedirect(route('backend.collectible-copies.index'));
    $response->assertSessionHasNoErrors();

    $this->assertDatabaseCount('personal_collection_change_batches', 1);
    $this->assertDatabaseCount('personal_collection_change_logs', 3);

    $batch = PersonalCollectionChangeBatch::sole();

    expect($batch->operation)->toBe(PersonalCollectionOperation::Update)
        ->and($batch->copy_count)->toBe(1);

    $updatedLog = $batch->logs()
        ->where('action', PersonalCollectionChangeAction::Updated->value)
        ->sole();

    expect($updatedLog->entity_type)->toBe(PersonalCollectionEntityType::Translation)
        ->and($updatedLog->entity_id)->toBe($dutchTranslation->id)
        ->and($updatedLog->old_values)->toEqual([
            'variant_description' => 'Afwijkende kleur',
        ])
        ->and($updatedLog->new_values)->toEqual([
            'variant_description' => 'Donkerdere kleur',
        ]);

    $createdLog = $batch->logs()
        ->where('action', PersonalCollectionChangeAction::Created->value)
        ->sole();

    expect($createdLog->entity_type)->toBe(PersonalCollectionEntityType::Translation)
        ->and($createdLog->old_values)->toBeNull()
        ->and($createdLog->new_values)->toEqual([
            'locale' => 'en',
            'variant_description' => 'Darker colour',
        ]);

    $deletedLog = $batch->logs()
        ->where('action', PersonalCollectionChangeAction::Deleted->value)
        ->sole();

    expect($deletedLog->entity_type)->toBe(PersonalCollectionEntityType::Translation)
        ->and($deletedLog->entity_id)->toBe($germanTranslation->id)
        ->and($deletedLog->old_values)->toEqual([
            'locale' => 'de',
            'variant_description' => 'Abweichende Farbe',
        ])
        ->and($deletedLog->new_values)->toBeNull();

    $this->assertDatabaseHas('collectible_copy_translations', [
        'id' => $dutchTranslation->id,
        'variant_description' => 'Donkerdere kleur',
    ]);

    $this->assertDatabaseHas('collectible_copy_translations', [
        'collectible_copy_id' => $this->collectibleCopy->id,
        'locale' => 'en',
        'variant_description' => 'Darker colour',
    ]);

    $this->assertDatabaseMissing('collectible_copy_translations', [
        'id' => $germanTranslation->id,
    ]);
});

test('ongewijzigde persoonlijke verzamelobjecten veroorzaken geen wijzigingsgeschiedenis', function () {
    $response = $this
        ->actingAs($this->owner)
        ->put(route('backend.collectible-copies.update', $this->collectibleCopy), [
            'collectible_id' => $this->collectible->id,
            'condition_id' => $this->condition->id,
            'quantity' => 1,
            'is_variant' => false,
        ]);

    $response->assertRedirect(route('backend.collectible-copies.index'));
    $response->assertSessionHasNoErrors();

    $this->assertDatabaseCount('personal_collection_change_batches', 0);
    $this->assertDatabaseCount('personal_collection_change_logs', 0);
});

test('bij het uitschakelen van een variant worden alle verwijderde vertalingen geregistreerd', function () {
    $this->collectibleCopy->update([
        'is_variant' => true,
    ]);

    $dutchTranslation = $this->collectibleCopy->translations()->create([
        'locale' => 'nl',
        'variant_description' => 'Afwijkende kleur',
    ]);

    $englishTranslation = $this->collectibleCopy->translations()->create([
        'locale' => 'en',
        'variant_description' => 'Different colour',
    ]);

    $response = $this
        ->actingAs($this->owner)
        ->put(route('backend.collectible-copies.update', $this->collectibleCopy), [
            'collectible_id' => $this->collectible->id,
            'condition_id' => $this->condition->id,
            'quantity' => 1,
            'is_variant' => false,
        ]);

    $response->assertRedirect(route('backend.collectible-copies.index'));
    $response->assertSessionHasNoErrors();

    $this->assertDatabaseHas('collectible_copies', [
        'id' => $this->collectibleCopy->id,
        'is_variant' => false,
    ]);

    $this->assertDatabaseCount('collectible_copy_translations', 0);
    $this->assertDatabaseCount('personal_collection_change_batches', 1);
    $this->assertDatabaseCount('personal_collection_change_logs', 3);

    $batch = PersonalCollectionChangeBatch::sole();

    expect($batch->operation)->toBe(PersonalCollectionOperation::Update)
        ->and($batch->copy_count)->toBe(1);

    $copyLog = $batch->logs()
        ->where('entity_type', PersonalCollectionEntityType::Copy->value)
        ->sole();

    expect($copyLog->action)->toBe(PersonalCollectionChangeAction::Updated)
        ->and($copyLog->old_values)->toEqual([
            'is_variant' => true,
        ])
        ->and($copyLog->new_values)->toEqual([
            'is_variant' => false,
        ]);

    $translationLogs = $batch->logs()
        ->where('entity_type', PersonalCollectionEntityType::Translation->value)
        ->get()
        ->keyBy('entity_id');

    expect($translationLogs)->toHaveCount(2);

    $dutchLog = $translationLogs->get($dutchTranslation->id);

    expect($dutchLog->action)->toBe(PersonalCollectionChangeAction::Deleted)
        ->and($dutchLog->old_values)->toEqual([
            'locale' => 'nl',
            'variant_description' => 'Afwijkende kleur',
        ])
        ->and($dutchLog->new_values)->toBeNull();

    $englishLog = $translationLogs->get($englishTranslation->id);

    expect($englishLog->action)->toBe(PersonalCollectionChangeAction::Deleted)
        ->and($englishLog->old_values)->toEqual([
            'locale' => 'en',
            'variant_description' => 'Different colour',
        ])
        ->and($englishLog->new_values)->toBeNull();
});

test('een mislukte geschiedenisregistratie draait exemplaarwijzigingen en variant vertalingen terug', function () {
    $this->withoutExceptionHandling();

    $this->collectibleCopy->update([
        'is_variant' => true,
    ]);

    $translation = $this->collectibleCopy->translations()->create([
        'locale' => 'nl',
        'variant_description' => 'Afwijkende kleur',
    ]);

    $originalDispatcher = PersonalCollectionChangeLog::getEventDispatcher();

    PersonalCollectionChangeLog::setEventDispatcher(
        clone $originalDispatcher
    );

    PersonalCollectionChangeLog::creating(function ($log) {
        if ($log->entity_type === PersonalCollectionEntityType::Translation) {
            throw new RuntimeException(
                'Gesimuleerde fout bij geschiedenisregistratie.'
            );
        }
    });

    try {
        expect(fn () => $this
            ->actingAs($this->owner)
            ->put(route('backend.collectible-copies.update', $this->collectibleCopy), [
                'collectible_id' => $this->collectible->id,
                'condition_id' => $this->condition->id,
                'quantity' => 5,
                'is_variant' => true,
                'translations' => [
                    'nl' => [
                        'variant_description' => 'Donkerdere kleur',
                    ],
                ],
            ])
        )->toThrow(
            RuntimeException::class,
            'Gesimuleerde fout bij geschiedenisregistratie.'
        );
    } finally {
        PersonalCollectionChangeLog::setEventDispatcher(
            $originalDispatcher
        );
    }

    $this->assertDatabaseHas('collectible_copies', [
        'id' => $this->collectibleCopy->id,
        'quantity' => 1,
        'is_variant' => true,
    ]);

    $this->assertDatabaseHas('collectible_copy_translations', [
        'id' => $translation->id,
        'variant_description' => 'Afwijkende kleur',
    ]);

    $this->assertDatabaseCount('personal_collection_change_batches', 0);
    $this->assertDatabaseCount('personal_collection_change_logs', 0);
});
