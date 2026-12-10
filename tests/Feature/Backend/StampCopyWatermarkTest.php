<?php

use App\Enums\PersonalCollectionChangeAction;
use App\Enums\PersonalCollectionEntityType;
use App\Enums\PersonalCollectionOperation;
use App\Models\Condition;
use App\Models\Country;
use App\Models\PersonalCollectionChangeBatch;
use App\Models\PersonalCollectionChangeLog;
use App\Models\Stamp;
use App\Models\StampCopy;
use App\Models\User;
use App\Models\Watermark;

beforeEach(function () {
    app()->setLocale('nl');

    $this->owner = User::factory()->create([
        'is_admin' => false,
    ]);

    $this->otherUser = User::factory()->create([
        'is_admin' => false,
    ]);

    $this->administrator = User::factory()->create([
        'is_admin' => true,
    ]);

    $this->country = Country::factory()->create();

    $this->otherCountry = Country::factory()->create();

    $this->stamp = Stamp::factory()->create([
        'country_id' => $this->country->id,
        'name' => 'Testpostzegel watermerk',
        'issue_year' => 2026,
    ]);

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
        'watermark' => null,
        'is_variant' => false,
    ]);

    $this->validWatermark = Watermark::create([
        'country_id' => $this->country->id,
        'slug' => 'posthoorn',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->validWatermark->translations()->create([
        'locale' => 'nl',
        'name' => 'Posthoorn watermerk',
    ]);

    $this->validWatermark->translations()->create([
        'locale' => 'en',
        'name' => 'Post horn watermark',
    ]);

    $this->secondWatermark = Watermark::create([
        'country_id' => $this->country->id,
        'slug' => 'kroon',
        'sort_order' => 2,
        'is_active' => true,
    ]);

    $this->inactiveWatermark = Watermark::create([
        'country_id' => $this->country->id,
        'slug' => 'inactief-watermerk',
        'sort_order' => 3,
        'is_active' => false,
    ]);

    $this->foreignWatermark = Watermark::create([
        'country_id' => $this->otherCountry->id,
        'slug' => 'waffeln',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->foreignWatermark->translations()->create([
        'locale' => 'nl',
        'name' => 'Buitenlands watermerk',
    ]);

    $this->updatePayload = [
        'condition_id' => $this->condition->id,
        'quantity' => 2,
        'is_variant' => false,
    ];

    $this->updateCopy = function (array $attributes = []) {
        return $this->actingAs($this->owner)
            ->put(
                route('backend.stamp-copies.update', $this->stampCopy),
                array_replace($this->updatePayload, $attributes)
            );
    };
});

/*
|--------------------------------------------------------------------------
| Datasets
|--------------------------------------------------------------------------
*/

dataset('bestaande ongeldige watermerken', [
    'watermerk van ander land' => ['waffeln'],
    'inactief watermerk' => ['inactief-watermerk'],
    'onbekend watermerk' => ['verwijderd-watermerk'],
]);

dataset('nieuwe ongeldige watermerken', [
    'watermerk van ander land' => ['waffeln'],
    'inactief watermerk' => ['inactief-watermerk'],
    'onbekend watermerk' => ['onbekend-watermerk'],
]);

dataset('lege watermerkwaarden', [
    'null' => [null],
    'lege tekst' => [''],
    'uitsluitend spaties' => ['   '],
]);

/*
|--------------------------------------------------------------------------
| Aanmaken van persoonlijke postzegelexemplaren
|--------------------------------------------------------------------------
*/

test('een persoonlijk postzegelexemplaar kan zonder watermerk worden aangemaakt', function () {
    $stamp = Stamp::factory()->create([
        'country_id' => $this->country->id,
    ]);

    $this->actingAs($this->owner)
        ->post(route('backend.stamp-copies.store'), [
            'stamp_id' => $stamp->id,
            'condition_id' => $this->condition->id,
            'quantity' => 1,
        ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    $copy = StampCopy::query()
        ->where('user_id', $this->owner->id)
        ->where('stamp_id', $stamp->id)
        ->sole();

    expect($copy->watermark)->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Optionele watermerkvalidatie
|--------------------------------------------------------------------------
*/

test('het aantal kan worden gewijzigd zonder watermerkveld mee te sturen', function () {
    ($this->updateCopy)()
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    $copy = $this->stampCopy->fresh();

    expect($copy->quantity)->toBe(2)
        ->and($copy->watermark)->toBeNull();
});

test('een leeg watermerk wordt geaccepteerd bij het bewerken', function ($value) {
    ($this->updateCopy)([
        'watermark' => $value,
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    $copy = $this->stampCopy->fresh();

    expect($copy->quantity)->toBe(2)
        ->and($copy->watermark)->toBeNull();
})->with('lege watermerkwaarden');

test('een bestaand geldig watermerk kan worden leeggemaakt', function ($value) {
    $this->stampCopy->update([
        'watermark' => 'posthoorn',
    ]);

    ($this->updateCopy)([
        'watermark' => $value,
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    expect($this->stampCopy->fresh()->watermark)->toBeNull();
})->with('lege watermerkwaarden');

test('een geldig watermerk blijft behouden wanneer het veld niet wordt meegestuurd', function () {
    $this->stampCopy->update([
        'watermark' => 'posthoorn',
    ]);

    ($this->updateCopy)()
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    expect($this->stampCopy->fresh()->watermark)
        ->toBe('posthoorn');
});

test('een geldig watermerk van hetzelfde land kan worden geselecteerd', function () {
    ($this->updateCopy)([
        'watermark' => 'posthoorn',
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    expect($this->stampCopy->fresh()->watermark)
        ->toBe('posthoorn');
});

test('een geldig watermerk kan worden vervangen door een ander geldig watermerk', function () {
    $this->stampCopy->update([
        'watermark' => 'posthoorn',
    ]);

    ($this->updateCopy)([
        'watermark' => 'kroon',
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    expect($this->stampCopy->fresh()->watermark)
        ->toBe('kroon');
});

test('een geldig watermerk zonder vertaling kan worden opgeslagen', function () {
    ($this->updateCopy)([
        'watermark' => 'kroon',
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    expect($this->stampCopy->fresh()->watermark)
        ->toBe('kroon');
});

/*
|--------------------------------------------------------------------------
| Ongeldige nieuwe watermerken
|--------------------------------------------------------------------------
*/

test('een nieuw ongeldig watermerk wordt geweigerd', function (string $slug) {
    ($this->updateCopy)([
        'watermark' => $slug,
    ])->assertSessionHasErrors('watermark');

    $copy = $this->stampCopy->fresh();

    expect($copy->watermark)->toBeNull()
        ->and($copy->quantity)->toBe(1);

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        0
    );

    $this->assertDatabaseCount(
        'personal_collection_change_logs',
        0
    );
})->with('nieuwe ongeldige watermerken');

test('een geldig watermerk kan niet worden vervangen door een ongeldig watermerk', function (string $slug) {
    $this->stampCopy->update([
        'watermark' => 'posthoorn',
    ]);

    ($this->updateCopy)([
        'watermark' => $slug,
    ])->assertSessionHasErrors('watermark');

    expect($this->stampCopy->fresh()->watermark)
        ->toBe('posthoorn');

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        0
    );
})->with('nieuwe ongeldige watermerken');

test('een watermerk met een onjuist datatype wordt geweigerd', function ($value) {
    ($this->updateCopy)([
        'watermark' => $value,
    ])->assertSessionHasErrors('watermark');

    expect($this->stampCopy->fresh()->watermark)
        ->toBeNull();
})->with([
    'array' => [['posthoorn']],
    'integer' => [123],
    'boolean' => [true],
]);

test('een watermerk langer dan 150 tekens wordt geweigerd', function () {
    ($this->updateCopy)([
        'watermark' => str_repeat('a', 151),
    ])->assertSessionHasErrors('watermark');

    expect($this->stampCopy->fresh()->watermark)
        ->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Behoud van bestaande ongeldige watermerken
|--------------------------------------------------------------------------
*/

test('een bestaand ongeldig watermerk blokkeert geen wijziging van het aantal', function (string $slug) {
    $this->stampCopy->update([
        'watermark' => $slug,
    ]);

    ($this->updateCopy)([
        'watermark' => $slug,
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    $copy = $this->stampCopy->fresh();

    expect($copy->quantity)->toBe(2)
        ->and($copy->watermark)->toBe($slug);
})->with('bestaande ongeldige watermerken');

test('een bestaand ongeldig watermerk blijft behouden wanneer het veld ontbreekt', function (string $slug) {
    $this->stampCopy->update([
        'watermark' => $slug,
    ]);

    ($this->updateCopy)()
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    expect($this->stampCopy->fresh()->watermark)
        ->toBe($slug);
})->with('bestaande ongeldige watermerken');

test('een bestaand ongeldig watermerk kan bewust worden verwijderd', function (string $slug) {
    $this->stampCopy->update([
        'watermark' => $slug,
    ]);

    ($this->updateCopy)([
        'watermark' => null,
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    expect($this->stampCopy->fresh()->watermark)
        ->toBeNull();
})->with('bestaande ongeldige watermerken');

test('een bestaand ongeldig watermerk kan worden vervangen door een geldig watermerk', function (string $slug) {
    $this->stampCopy->update([
        'watermark' => $slug,
    ]);

    ($this->updateCopy)([
        'watermark' => 'posthoorn',
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    expect($this->stampCopy->fresh()->watermark)
        ->toBe('posthoorn');
})->with('bestaande ongeldige watermerken');

test('een bestaand ongeldig watermerk kan niet worden vervangen door een ander ongeldig watermerk', function (string $slug) {
    $this->stampCopy->update([
        'watermark' => $slug,
    ]);

    ($this->updateCopy)([
        'watermark' => 'ander-onbekend-watermerk',
    ])->assertSessionHasErrors('watermark');

    $copy = $this->stampCopy->fresh();

    expect($copy->watermark)->toBe($slug)
        ->and($copy->quantity)->toBe(1);

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        0
    );
})->with('bestaande ongeldige watermerken');

/*
|--------------------------------------------------------------------------
| Landgebonden watermerken
|--------------------------------------------------------------------------
*/

test('een watermerk met dezelfde slug in twee landen wordt voor het juiste land opgehaald', function () {
    $foreign = Watermark::create([
        'country_id' => $this->otherCountry->id,
        'slug' => 'posthoorn',
        'sort_order' => 2,
        'is_active' => true,
    ]);

    $foreign->translations()->create([
        'locale' => 'nl',
        'name' => 'Posthoorn ander land',
    ]);

    ($this->updateCopy)([
        'watermark' => 'posthoorn',
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.show', $this->stampCopy))
        ->assertOk()
        ->assertSee('Posthoorn watermerk')
        ->assertDontSee('Posthoorn ander land')
        ->assertViewHas(
            'selectedWatermark',
            fn ($watermark) => $watermark->id === $this->validWatermark->id
        );
});

/*
|--------------------------------------------------------------------------
| Detailpagina
|--------------------------------------------------------------------------
*/

test('de detailpagina toont geen waarschuwing bij een leeg watermerk', function () {
    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.show', $this->stampCopy))
        ->assertOk()
        ->assertSee('Watermerk')
        ->assertDontSee('Niet meer beschikbaar')
        ->assertViewHas('selectedWatermark', null);
});

test('de detailpagina toont de vertaalde naam van een geldig watermerk', function () {
    $this->stampCopy->update([
        'watermark' => 'posthoorn',
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.show', $this->stampCopy))
        ->assertOk()
        ->assertSee('Posthoorn watermerk')
        ->assertDontSee('Niet meer beschikbaar')
        ->assertViewHas(
            'selectedWatermark',
            fn ($watermark) => $watermark->id === $this->validWatermark->id
        );
});

test('de detailpagina toont de slug wanneer een geldig watermerk geen vertaling heeft', function () {
    $this->stampCopy->update([
        'watermark' => 'kroon',
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.show', $this->stampCopy))
        ->assertOk()
        ->assertSee('kroon')
        ->assertDontSee('Niet meer beschikbaar');
});

test('de detailpagina toont een waarschuwing bij een bestaand ongeldig watermerk', function (string $slug) {
    $this->stampCopy->update([
        'watermark' => $slug,
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.show', $this->stampCopy))
        ->assertOk()
        ->assertSee($slug)
        ->assertSee('Niet meer beschikbaar')
        ->assertViewHas('selectedWatermark', null);
})->with('bestaande ongeldige watermerken');

test('de detailpagina toont niet de vertaalde naam van een watermerk van een ander land', function () {
    $this->stampCopy->update([
        'watermark' => 'waffeln',
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.show', $this->stampCopy))
        ->assertOk()
        ->assertSee('waffeln')
        ->assertSee('Niet meer beschikbaar')
        ->assertDontSee('Buitenlands watermerk');
});

test('een verwijderd watermerk blijft herkenbaar op de detailpagina', function () {
    $this->stampCopy->update([
        'watermark' => 'posthoorn',
    ]);

    $this->validWatermark->delete();

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.show', $this->stampCopy))
        ->assertOk()
        ->assertSee('posthoorn')
        ->assertSee('Niet meer beschikbaar');
});

/*
|--------------------------------------------------------------------------
| Bewerkpagina
|--------------------------------------------------------------------------
*/

test('de bewerkpagina bevat uitsluitend actieve watermerken van het juiste land', function () {
    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.edit', $this->stampCopy))
        ->assertOk()
        ->assertViewHas(
            'watermarks',
            fn ($watermarks) => $watermarks
                ->pluck('slug')
                ->values()
                ->all() === ['posthoorn', 'kroon']
        );
});

test('de bewerkpagina ondersteunt een lege watermerkselectie', function () {
    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.edit', $this->stampCopy))
        ->assertOk()
        ->assertSee('Selecteer een watermerk')
        ->assertSee('name="watermark"', false);
});

test('de bewerkpagina toont de vertaalde naam van een geldig watermerk', function () {
    $this->stampCopy->update([
        'watermark' => 'posthoorn',
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.edit', $this->stampCopy))
        ->assertOk()
        ->assertSee('Posthoorn watermerk')
        ->assertSee('name="watermark"', false);
});

test('de bewerkpagina maakt een bestaand ongeldig watermerk zichtbaar', function (string $slug) {
    $this->stampCopy->update([
        'watermark' => $slug,
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.edit', $this->stampCopy))
        ->assertOk()
        ->assertSee($slug.' (Niet meer beschikbaar)')
        ->assertSee(
            'Dit watermerk is niet meer beschikbaar voor dit land.'
        )
        ->assertSee('name="watermark"', false);
})->with('bestaande ongeldige watermerken');

test('het openen van de bewerkpagina verwijdert geen bestaand ongeldig watermerk', function (string $slug) {
    $this->stampCopy->update([
        'watermark' => $slug,
    ]);

    $before = $this->stampCopy->fresh()->getRawOriginal();

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.edit', $this->stampCopy))
        ->assertOk();

    expect($this->stampCopy->fresh()->getRawOriginal())
        ->toBe($before);

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        0
    );
})->with('bestaande ongeldige watermerken');

/*
|--------------------------------------------------------------------------
| Watermerkvertalingen
|--------------------------------------------------------------------------
*/

test('een watermerk gebruikt de vertaling van de actieve taal', function (
    string $locale,
    string $expected
) {
    app()->setLocale($locale);

    expect(
        $this->validWatermark
            ->translationWithFallback()
            ?->name
    )->toBe($expected);
})->with([
    'Nederlands' => ['nl', 'Posthoorn watermerk'],
    'Engels' => ['en', 'Post horn watermark'],
]);

test('een watermerk gebruikt de ingestelde fallbacktaal wanneer een vertaling ontbreekt', function () {
    config(['app.fallback_locale' => 'nl']);

    app()->setLocale('de');

    expect(
        $this->validWatermark
            ->translationWithFallback()
            ?->name
    )->toBe('Posthoorn watermerk');
});

/*
|--------------------------------------------------------------------------
| Persoonlijke wijzigingsgeschiedenis
|--------------------------------------------------------------------------
*/

test('het selecteren van een watermerk wordt correct geregistreerd', function () {
    ($this->updateCopy)([
        'quantity' => 1,
        'watermark' => 'posthoorn',
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    $batch = PersonalCollectionChangeBatch::sole();

    $log = $batch->logs()->sole();

    expect($batch->operation)
        ->toBe(PersonalCollectionOperation::Update)
        ->and($batch->copy_count)->toBe(1)
        ->and($log->action)
        ->toBe(PersonalCollectionChangeAction::Updated)
        ->and($log->entity_type)
        ->toBe(PersonalCollectionEntityType::Copy)
        ->and($log->old_values)->toBe([
            'watermark' => null,
        ])
        ->and($log->new_values)->toBe([
            'watermark' => 'posthoorn',
        ]);
});

test('het verwijderen van een watermerk wordt correct geregistreerd', function (string $slug) {
    $this->stampCopy->update([
        'watermark' => $slug,
    ]);

    ($this->updateCopy)([
        'quantity' => 1,
        'watermark' => null,
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    $log = PersonalCollectionChangeLog::sole();

    expect($log->old_values)->toBe([
        'watermark' => $slug,
    ])->and($log->new_values)->toBe([
        'watermark' => null,
    ]);
})->with([
    'geldig watermerk' => ['posthoorn'],
    'watermerk ander land' => ['waffeln'],
    'inactief watermerk' => ['inactief-watermerk'],
    'verwijderd watermerk' => ['verwijderd-watermerk'],
]);

test('het vervangen van een bestaand ongeldig watermerk wordt correct geregistreerd', function (string $slug) {
    $this->stampCopy->update([
        'watermark' => $slug,
    ]);

    ($this->updateCopy)([
        'quantity' => 1,
        'watermark' => 'posthoorn',
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    $log = PersonalCollectionChangeLog::sole();

    expect($log->old_values)->toBe([
        'watermark' => $slug,
    ])->and($log->new_values)->toBe([
        'watermark' => 'posthoorn',
    ]);
})->with('bestaande ongeldige watermerken');

test('een ongewijzigd ongeldig watermerk veroorzaakt geen watermerkwijziging in de geschiedenis', function (string $slug) {
    $this->stampCopy->update([
        'watermark' => $slug,
    ]);

    ($this->updateCopy)([
        'watermark' => $slug,
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    $log = PersonalCollectionChangeLog::sole();

    expect($log->old_values)->toBe([
        'quantity' => 1,
    ])->and($log->new_values)->toBe([
        'quantity' => 2,
    ]);
})->with('bestaande ongeldige watermerken');

test('een volledig ongewijzigd exemplaar met een ongeldig watermerk veroorzaakt geen geschiedenisbatch', function (string $slug) {
    $this->stampCopy->update([
        'watermark' => $slug,
    ]);

    ($this->updateCopy)([
        'quantity' => 1,
        'watermark' => $slug,
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        0
    );

    $this->assertDatabaseCount(
        'personal_collection_change_logs',
        0
    );
})->with('bestaande ongeldige watermerken');

/*
|--------------------------------------------------------------------------
| Gegevensintegriteit en rollback
|--------------------------------------------------------------------------
*/

test('een mislukte watermerkvalidatie laat alle exemplaargegevens ongewijzigd', function (string $slug) {
    $before = $this->stampCopy->fresh()->getRawOriginal();

    ($this->updateCopy)([
        'watermark' => $slug,
        'quantity' => 10,
        'perforation' => '14',
        'purchase_price' => '25.50',
        'purchase_currency' => 'EUR',
    ])->assertSessionHasErrors('watermark');

    expect($this->stampCopy->fresh()->getRawOriginal())
        ->toBe($before);

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        0
    );

    $this->assertDatabaseCount(
        'personal_collection_change_logs',
        0
    );
})->with('nieuwe ongeldige watermerken');

test('een watermerkwijziging wordt teruggedraaid wanneer de geschiedenisregistratie mislukt', function () {
    $this->stampCopy->update([
        'watermark' => 'waffeln',
    ]);

    $before = $this->stampCopy->fresh()->getRawOriginal();

    $this->withoutExceptionHandling();

    $originalDispatcher =
        PersonalCollectionChangeLog::getEventDispatcher();

    PersonalCollectionChangeLog::setEventDispatcher(
        clone $originalDispatcher
    );

    PersonalCollectionChangeLog::creating(function () {
        throw new RuntimeException(
            'Gesimuleerde fout bij watermerkgeschiedenis.'
        );
    });

    try {
        expect(fn () => ($this->updateCopy)([
            'watermark' => 'posthoorn',
        ]))->toThrow(
            RuntimeException::class,
            'Gesimuleerde fout bij watermerkgeschiedenis.'
        );
    } finally {
        PersonalCollectionChangeLog::setEventDispatcher(
            $originalDispatcher
        );
    }

    expect($this->stampCopy->fresh()->getRawOriginal())
        ->toBe($before);

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        0
    );

    $this->assertDatabaseCount(
        'personal_collection_change_logs',
        0
    );
});

/*
|--------------------------------------------------------------------------
| Verouderde formuliergegevens
|--------------------------------------------------------------------------
*/

test('een eerder verwijderd ongeldig watermerk kan niet via een verouderd formulier worden teruggezet', function () {
    $this->stampCopy->update([
        'watermark' => 'waffeln',
    ]);

    $this->actingAs($this->owner)
        ->get(route('backend.stamp-copies.edit', $this->stampCopy))
        ->assertOk()
        ->assertSee('waffeln (Niet meer beschikbaar)');

    // Een andere aanvraag heeft het watermerk inmiddels verwijderd.
    ($this->updateCopy)([
        'quantity' => 1,
        'watermark' => null,
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    // Het eerder geopende formulier bevat nog de oude waarde.
    ($this->updateCopy)([
        'watermark' => 'waffeln',
    ])->assertSessionHasErrors('watermark');

    $copy = $this->stampCopy->fresh();

    expect($copy->watermark)->toBeNull()
        ->and($copy->quantity)->toBe(1);

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        1
    );

    $this->assertDatabaseCount(
        'personal_collection_change_logs',
        1
    );
});

test('een eerder vervangen ongeldig watermerk kan niet via een verouderd formulier worden teruggezet', function () {
    $this->stampCopy->update([
        'watermark' => 'waffeln',
    ]);

    ($this->updateCopy)([
        'quantity' => 1,
        'watermark' => 'posthoorn',
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    ($this->updateCopy)([
        'watermark' => 'waffeln',
    ])->assertSessionHasErrors('watermark');

    expect($this->stampCopy->fresh()->watermark)
        ->toBe('posthoorn');

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        1
    );
});

/*
|--------------------------------------------------------------------------
| Autorisatie
|--------------------------------------------------------------------------
*/

test('een andere gebruiker kan het watermerk van een vreemd exemplaar niet wijzigen', function () {
    $this->actingAs($this->otherUser)
        ->put(
            route('backend.stamp-copies.update', $this->stampCopy),
            array_replace($this->updatePayload, [
                'watermark' => 'posthoorn',
            ])
        )
        ->assertNotFound();

    expect($this->stampCopy->fresh()->watermark)
        ->toBeNull();

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        0
    );
});

test('een administrator kan het watermerk van een vreemd exemplaar niet wijzigen', function () {
    $this->actingAs($this->administrator)
        ->put(
            route('backend.stamp-copies.update', $this->stampCopy),
            array_replace($this->updatePayload, [
                'watermark' => 'posthoorn',
            ])
        )
        ->assertNotFound();

    expect($this->stampCopy->fresh()->watermark)
        ->toBeNull();

    $this->assertDatabaseCount(
        'personal_collection_change_batches',
        0
    );
});

test('een niet ingelogde gebruiker kan geen watermerk wijzigen', function () {
    $this->put(
        route('backend.stamp-copies.update', $this->stampCopy),
        array_replace($this->updatePayload, [
            'watermark' => 'posthoorn',
        ])
    )->assertRedirect(route('login'));

    expect($this->stampCopy->fresh()->watermark)
        ->toBeNull();
});

test('een administrator kan het watermerk van zijn eigen exemplaar wijzigen', function () {
    $this->owner->forceFill([
        'is_admin' => true,
    ])->save();

    ($this->updateCopy)([
        'watermark' => 'posthoorn',
    ])
        ->assertRedirect(route('backend.stamp-copies.index'))
        ->assertSessionHasNoErrors();

    expect($this->stampCopy->fresh()->watermark)
        ->toBe('posthoorn');
});
