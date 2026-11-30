<?php

use App\Enums\PersonalCollectionChangeAction;
use App\Enums\PersonalCollectionEntityType;
use App\Enums\PersonalCollectionOperation;
use App\Models\Condition;
use App\Models\PersonalCollectionChangeBatch;
use App\Models\PersonalCollectionChangeLog;
use App\Models\Stamp;
use App\Models\StampCopy;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create();

    $this->stamp = Stamp::factory()->create();

    $this->condition = Condition::create([
        'slug' => 'postfris',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->stampCopy = StampCopy::create([
        'user_id' => $this->owner->id,
        'stamp_id' => $this->stamp->id,
        'condition_id' => $this->condition->id,
        'quantity' => 1,
        'is_variant' => false,
    ]);
});

test('nieuwe en gewijzigde variant vertalingen worden geregistreerd in de persoonlijke wijzigingsgeschiedenis', function () {
    $this->stampCopy->update([
        'is_variant' => true,
    ]);

    $translation = $this->stampCopy->translations()->create([
        'locale' => 'nl',
        'variant_description' => 'Afwijkende kleur',
    ]);

    $response = $this
        ->actingAs($this->owner)
        ->put(route('backend.stamp-copies.update', $this->stampCopy), [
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
            ],
        ]);

    $response->assertRedirect(route('backend.stamp-copies.index'));
    $response->assertSessionHasNoErrors();

    $this->assertDatabaseCount('personal_collection_change_batches', 1);
    $this->assertDatabaseCount('personal_collection_change_logs', 5);

    $batch = PersonalCollectionChangeBatch::sole();

    expect($batch->operation)->toBe(PersonalCollectionOperation::Update)
        ->and($batch->copy_count)->toBe(1);

    $updatedLog = $batch->logs()
        ->where('entity_type', PersonalCollectionEntityType::Translation->value)
        ->where('action', PersonalCollectionChangeAction::Updated->value)
        ->sole();

    expect($updatedLog->entity_id)->toBe($translation->id)
        ->and($updatedLog->old_values)->toEqual([
            'variant_description' => 'Afwijkende kleur',
        ])
        ->and($updatedLog->new_values)->toEqual([
            'variant_description' => 'Donkerdere kleur',
        ]);

    $englishTranslation = $this->stampCopy->translations()
        ->where('locale', 'en')
        ->sole();

    $createdLog = $batch->logs()
        ->where('entity_type', PersonalCollectionEntityType::Translation->value)
        ->where('entity_id', $englishTranslation->id)
        ->where('action', PersonalCollectionChangeAction::Created->value)
        ->sole();

    expect($createdLog->old_values)->toBeNull()
        ->and($createdLog->new_values)->toEqual([
            'locale' => 'en',
            'variant_description' => 'Darker colour',
        ]);

    $this->assertDatabaseHas('stamp_copy_translations', [
        'id' => $translation->id,
        'variant_description' => 'Donkerdere kleur',
    ]);
});

test('ongewijzigde persoonlijke postzegelexemplaren veroorzaken geen wijzigingsgeschiedenis', function () {
    $response = $this
        ->actingAs($this->owner)
        ->put(route('backend.stamp-copies.update', $this->stampCopy), [
            'condition_id' => $this->condition->id,
            'quantity' => 1,
            'is_variant' => false,
        ]);

    $response->assertRedirect(route('backend.stamp-copies.index'));
    $response->assertSessionHasNoErrors();

    $this->assertDatabaseCount('personal_collection_change_batches', 0);
    $this->assertDatabaseCount('personal_collection_change_logs', 0);
});

test('bij verwijdering worden ook afbeeldingen waarderingen en variantvertalingen geregistreerd', function () {
    $this->stampCopy->update([
        'is_variant' => true,
    ]);

    $image = $this->stampCopy->images()->create([
        'path' => 'stamp-copies/test.jpg',
        'image_type' => 'front',
        'alt_text' => 'Voorzijde',
        'is_primary' => true,
    ]);

    $valuation = $this->stampCopy->valuations()->create([
        'valuation_date' => '2026-11-30',
        'value' => '12.50',
        'currency' => 'EUR',
        'source' => 'Eigen waardering',
    ]);

    $translation = $this->stampCopy->translations()->create([
        'locale' => 'nl',
        'variant_description' => 'Afwijkende kleur',
    ]);

    $response = $this
        ->actingAs($this->owner)
        ->delete(route('backend.stamp-copies.destroy', $this->stampCopy));

    $response->assertRedirect(route('backend.stamp-copies.index'));

    $this->assertDatabaseMissing('stamp_copies', [
        'id' => $this->stampCopy->id,
    ]);

    $this->assertDatabaseMissing('stamp_copy_images', [
        'id' => $image->id,
    ]);

    $this->assertDatabaseMissing('stamp_copy_valuations', [
        'id' => $valuation->id,
    ]);

    $this->assertDatabaseMissing('stamp_copy_translations', [
        'id' => $translation->id,
    ]);

    $this->assertDatabaseCount('personal_collection_change_batches', 1);
    $this->assertDatabaseCount('personal_collection_change_logs', 4);

    $batch = PersonalCollectionChangeBatch::sole();

    expect($batch->operation)->toBe(PersonalCollectionOperation::Delete)
        ->and($batch->copy_count)->toBe(1);

    $logs = $batch->logs()->get();

    foreach ($logs as $log) {
        expect($log->copy_id)->toBe($this->stampCopy->id)
            ->and($log->action)->toBe(PersonalCollectionChangeAction::Deleted)
            ->and($log->new_values)->toBeNull();
    }

    $imageLog = $batch->logs()
        ->where('entity_type', PersonalCollectionEntityType::Image->value)
        ->sole();

    expect($imageLog->entity_id)->toBe($image->id)
        ->and($imageLog->old_values['path'])->toBe('stamp-copies/test.jpg')
        ->and($imageLog->old_values['image_type'])->toBe('front')
        ->and($imageLog->old_values['is_primary'])->toBeTrue();

    $valuationLog = $batch->logs()
        ->where('entity_type', PersonalCollectionEntityType::Valuation->value)
        ->sole();

    expect($valuationLog->entity_id)->toBe($valuation->id)
        ->and($valuationLog->old_values['value'])->toBe('12.50')
        ->and($valuationLog->old_values['currency'])->toBe('EUR')
        ->and($valuationLog->old_values['valuation_date'])->toBe('2026-11-30');

    $translationLog = $batch->logs()
        ->where('entity_type', PersonalCollectionEntityType::Translation->value)
        ->sole();

    expect($translationLog->entity_id)->toBe($translation->id)
        ->and($translationLog->old_values['locale'])->toBe('nl')
        ->and($translationLog->old_values['variant_description'])->toBe('Afwijkende kleur');

    $copyLog = $batch->logs()
        ->where('entity_type', PersonalCollectionEntityType::Copy->value)
        ->sole();

    expect($copyLog->entity_id)->toBe($this->stampCopy->id)
        ->and($copyLog->old_values['quantity'])->toBe(1)
        ->and($copyLog->old_values['is_variant'])->toBeTrue();
});

test('een mislukte geschiedenisregistratie draait de wijziging van het persoonlijke postzegelexemplaar terug', function () {
    $this->withoutExceptionHandling();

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
        expect(fn () => $this
            ->actingAs($this->owner)
            ->put(route('backend.stamp-copies.update', $this->stampCopy), [
                'condition_id' => $this->condition->id,
                'quantity' => 5,
                'is_variant' => false,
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

    $this->assertDatabaseHas('stamp_copies', [
        'id' => $this->stampCopy->id,
        'user_id' => $this->owner->id,
        'quantity' => 1,
    ]);

    $this->assertDatabaseCount('personal_collection_change_batches', 0);
    $this->assertDatabaseCount('personal_collection_change_logs', 0);
});
