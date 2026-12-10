<?php

use App\Models\Country;
use App\Models\Stamp;
use App\Models\StampSeries;
use App\Models\User;
use Illuminate\Support\Facades\Lang;

/*
|--------------------------------------------------------------------------
| Dataset
|--------------------------------------------------------------------------
*/

dataset('user feedback expected messages', [
    'Nederlands' => [
        'nl',
        [
            'stamp_created' => "Postzegel ':name' is toegevoegd.",
            'stamp_updated' => "Postzegel ':name' is bijgewerkt.",
            'stamp_delete_blocked' => "Postzegel ':name' kan niet worden verwijderd, omdat er nog gekoppelde gegevens bestaan.",
            'stamp_deleted' => "Postzegel ':name' is verwijderd.",
            'series_created' => 'Postzegelserie is aangemaakt.',
            'series_updated' => 'Postzegelserie is bijgewerkt.',
            'series_delete_blocked' => "Postzegelserie ':name' kan niet worden verwijderd, omdat er nog postzegels of cataloguswaarden aan gekoppeld zijn.",
            'series_deleted' => "Postzegelserie ':name' is verwijderd.",
        ],
    ],

    'Engels' => [
        'en',
        [
            'stamp_created' => "Stamp ':name' has been added.",
            'stamp_updated' => "Stamp ':name' has been updated.",
            'stamp_delete_blocked' => "Stamp ':name' cannot be deleted because related data still exists.",
            'stamp_deleted' => "Stamp ':name' has been deleted.",
            'series_created' => 'Stamp series has been created.',
            'series_updated' => 'Stamp series has been updated.',
            'series_delete_blocked' => "Stamp series ':name' cannot be deleted because stamps or catalog values are still linked to it.",
            'series_deleted' => "Stamp series ':name' has been deleted.",
        ],
    ],

    'Duits' => [
        'de',
        [
            'stamp_created' => "Die Briefmarke ':name' wurde hinzugefügt.",
            'stamp_updated' => "Die Briefmarke ':name' wurde aktualisiert.",
            'stamp_delete_blocked' => "Die Briefmarke ':name' kann nicht gelöscht werden, da noch verknüpfte Daten vorhanden sind.",
            'stamp_deleted' => "Die Briefmarke ':name' wurde gelöscht.",
            'series_created' => 'Die Briefmarkenserie wurde erstellt.',
            'series_updated' => 'Die Briefmarkenserie wurde aktualisiert.',
            'series_delete_blocked' => "Die Briefmarkenserie ':name' kann nicht gelöscht werden, da noch Briefmarken oder Katalogwerte mit ihr verknüpft sind.",
            'series_deleted' => "Die Briefmarkenserie ':name' wurde gelöscht.",
        ],
    ],

    'Frans' => [
        'fr',
        [
            'stamp_created' => "Le timbre ':name' a été ajouté.",
            'stamp_updated' => "Le timbre ':name' a été mis à jour.",
            'stamp_delete_blocked' => "Le timbre ':name' ne peut pas être supprimé, car des données y sont encore associées.",
            'stamp_deleted' => "Le timbre ':name' a été supprimé.",
            'series_created' => 'La série de timbres a été créée.',
            'series_updated' => 'La série de timbres a été mise à jour.',
            'series_delete_blocked' => "La série de timbres ':name' ne peut pas être supprimée, car des timbres ou des valeurs de catalogue y sont encore associés.",
            'series_deleted' => "La série de timbres ':name' a été supprimée.",
        ],
    ],

    'Spaans' => [
        'es',
        [
            'stamp_created' => "El sello ':name' se ha añadido.",
            'stamp_updated' => "El sello ':name' se ha actualizado.",
            'stamp_delete_blocked' => "El sello ':name' no se puede eliminar porque todavía tiene datos asociados.",
            'stamp_deleted' => "El sello ':name' se ha eliminado.",
            'series_created' => 'La serie de sellos se ha creado.',
            'series_updated' => 'La serie de sellos se ha actualizado.',
            'series_delete_blocked' => "La serie de sellos ':name' no se puede eliminar porque todavía tiene sellos o valores de catálogo asociados.",
            'series_deleted' => "La serie de sellos ':name' se ha eliminado.",
        ],
    ],
]);

/*
|--------------------------------------------------------------------------
| Testvoorbereiding
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->actingAs(
        User::factory()->create([
            'is_admin' => true,
        ])
    );
});

/*
|--------------------------------------------------------------------------
| Beschikbaarheid zonder fallback
|--------------------------------------------------------------------------
*/

test('gebruikersmeldingen zijn rechtstreeks beschikbaar in iedere taal', function (
    string $locale,
    array $messages
) {
    $keys = [
        'stamp_created' => "Postzegel ':name' is toegevoegd.",
        'stamp_updated' => "Postzegel ':name' is bijgewerkt.",
        'stamp_delete_blocked' => "Postzegel ':name' kan niet worden verwijderd, omdat er nog gekoppelde gegevens bestaan.",
        'stamp_deleted' => "Postzegel ':name' is verwijderd.",
        'series_created' => 'Postzegelserie is aangemaakt.',
        'series_updated' => 'Postzegelserie is bijgewerkt.',
        'series_delete_blocked' => "Postzegelserie ':name' kan niet worden verwijderd, omdat er nog postzegels of cataloguswaarden aan gekoppeld zijn.",
        'series_deleted' => "Postzegelserie ':name' is verwijderd.",
    ];

    foreach ($keys as $identifier => $key) {
        expect(Lang::hasForLocale($key, $locale))
            ->toBeTrue();

        expect(Lang::get($key, [], $locale, false))
            ->toBe($messages[$identifier]);
    }
})->with('user feedback expected messages');

/*
|--------------------------------------------------------------------------
| Postzegel aanmaken
|--------------------------------------------------------------------------
*/

test('een succesvol aangemaakte postzegel toont een melding in de gekozen taal', function (
    string $locale,
    array $messages
) {
    $country = Country::factory()->create();

    $name = "Édition d'été – 2026";

    $originalCount = Stamp::count();

    $response = $this
        ->withSession(['locale' => $locale])
        ->post(route('backend.stamps.store'), [
            'country_id' => $country->id,
            'issue_year' => 2026,
            'translations' => [
                $locale => [
                    'name' => $name,
                ],
            ],
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('backend.stamps.index'))
        ->assertSessionHas(
            'success',
            str_replace(':name', $name, $messages['stamp_created'])
        )
        ->assertSessionMissing('error');

    expect(Stamp::count())
        ->toBe($originalCount + 1);

    $stamp = Stamp::query()
        ->where('country_id', $country->id)
        ->where('name', $name)
        ->sole();

    expect($stamp->name)->toBe($name);

    expect(
        $stamp->translations()
            ->where('locale', $locale)
            ->value('name')
    )->toBe($name);
})->with('user feedback expected messages');

/*
|--------------------------------------------------------------------------
| Postzegel wijzigen
|--------------------------------------------------------------------------
*/

test('een succesvol gewijzigde postzegel toont een melding in de gekozen taal', function (
    string $locale,
    array $messages
) {
    $stamp = Stamp::factory()->create();

    $name = "Édition d'été – gewijzigd";

    $originalCount = Stamp::count();

    $response = $this
        ->withSession(['locale' => $locale])
        ->put(route('backend.stamps.update', $stamp), [
            'country_id' => $stamp->country_id,
            'issue_year' => $stamp->issue_year,
            'translations' => [
                $locale => [
                    'name' => $name,
                ],
            ],
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('backend.stamps.index'))
        ->assertSessionHas(
            'success',
            str_replace(':name', $name, $messages['stamp_updated'])
        )
        ->assertSessionMissing('error');

    expect(Stamp::count())
        ->toBe($originalCount);

    expect($stamp->refresh()->name)
        ->toBe($name);

    expect(
        $stamp->translations()
            ->where('locale', $locale)
            ->value('name')
    )->toBe($name);
})->with('user feedback expected messages');

/*
|--------------------------------------------------------------------------
| Verwijdering gekoppelde postzegel blokkeren
|--------------------------------------------------------------------------
*/

test('een geblokkeerde postzegelverwijdering toont een melding in de gekozen taal', function (
    string $locale,
    array $messages
) {
    $stamp = Stamp::factory()->create([
        'name' => "Édition d'été – hoofdpostzegel",
    ]);

    $variant = Stamp::factory()->create([
        'country_id' => $stamp->country_id,
        'parent_stamp_id' => $stamp->id,
    ]);

    $originalStamp = $stamp->refresh()->getRawOriginal();
    $originalVariant = $variant->refresh()->getRawOriginal();

    $originalCount = Stamp::count();

    $response = $this
        ->withSession(['locale' => $locale])
        ->delete(route('backend.stamps.destroy', $stamp));

    $response
        ->assertRedirect(route('backend.stamps.index'))
        ->assertSessionHas(
            'error',
            str_replace(
                ':name',
                $stamp->name,
                $messages['stamp_delete_blocked']
            )
        )
        ->assertSessionMissing('success');

    expect(Stamp::count())
        ->toBe($originalCount);

    expect($stamp->refresh()->getRawOriginal())
        ->toBe($originalStamp);

    expect($variant->refresh()->getRawOriginal())
        ->toBe($originalVariant);

    expect($stamp->variants()->whereKey($variant->id)->exists())
        ->toBeTrue();
})->with('user feedback expected messages');

/*
|--------------------------------------------------------------------------
| Postzegel verwijderen
|--------------------------------------------------------------------------
*/

test('een succesvol verwijderde postzegel toont een melding in de gekozen taal', function (
    string $locale,
    array $messages
) {
    $stamp = Stamp::factory()->create([
        'name' => "Édition d'été – postzegel",
    ]);

    $name = $stamp->name;
    $originalCount = Stamp::count();

    $response = $this
        ->withSession(['locale' => $locale])
        ->delete(route('backend.stamps.destroy', $stamp));

    $response
        ->assertRedirect(route('backend.stamps.index'))
        ->assertSessionHas(
            'success',
            str_replace(':name', $name, $messages['stamp_deleted'])
        )
        ->assertSessionMissing('error');

    $this->assertModelMissing($stamp);

    expect(Stamp::count())
        ->toBe($originalCount - 1);
})->with('user feedback expected messages');

/*
|--------------------------------------------------------------------------
| Postzegelserie aanmaken
|--------------------------------------------------------------------------
*/

test('een succesvol aangemaakte postzegelserie toont een melding in de gekozen taal', function (
    string $locale,
    array $messages
) {
    $country = Country::factory()->create();

    $name = "Série d'été – 2026";

    $originalCount = StampSeries::count();

    $response = $this
        ->withSession(['locale' => $locale])
        ->post(route('backend.stamp-series.store'), [
            'country_id' => $country->id,
            'name' => $name,
            'issue_year' => 2026,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('backend.stamp-series.index'))
        ->assertSessionHas('success', $messages['series_created'])
        ->assertSessionMissing('error');

    expect(StampSeries::count())
        ->toBe($originalCount + 1);

    $this->assertDatabaseHas('stamp_series', [
        'country_id' => $country->id,
        'name' => $name,
        'issue_year' => 2026,
    ]);
})->with('user feedback expected messages');

/*
|--------------------------------------------------------------------------
| Postzegelserie wijzigen
|--------------------------------------------------------------------------
*/

test('een succesvol gewijzigde postzegelserie toont een melding in de gekozen taal', function (
    string $locale,
    array $messages
) {
    $country = Country::factory()->create();

    $series = StampSeries::create([
        'country_id' => $country->id,
        'name' => 'Oorspronkelijke testserie',
        'issue_year' => 2026,
    ]);

    $name = "Série d'été – gewijzigd";

    $originalCount = StampSeries::count();

    $response = $this
        ->withSession(['locale' => $locale])
        ->put(route('backend.stamp-series.update', $series), [
            'country_id' => $country->id,
            'name' => $name,
            'issue_year' => 2027,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('backend.stamp-series.index'))
        ->assertSessionHas('success', $messages['series_updated'])
        ->assertSessionMissing('error');

    expect(StampSeries::count())
        ->toBe($originalCount);

    $this->assertDatabaseHas('stamp_series', [
        'id' => $series->id,
        'country_id' => $country->id,
        'name' => $name,
        'issue_year' => 2027,
    ]);
})->with('user feedback expected messages');

/*
|--------------------------------------------------------------------------
| Verwijdering gekoppelde postzegelserie blokkeren
|--------------------------------------------------------------------------
*/

test('een geblokkeerde serieverwijdering toont een melding in de gekozen taal', function (
    string $locale,
    array $messages
) {
    $country = Country::factory()->create();

    $series = StampSeries::create([
        'country_id' => $country->id,
        'name' => "Série d'été – gekoppeld",
        'issue_year' => 2026,
    ]);

    $stamp = Stamp::factory()->create([
        'country_id' => $country->id,
        'stamp_series_id' => $series->id,
        'issue_year' => 2026,
    ]);

    $originalSeries = $series->refresh()->getRawOriginal();
    $originalStamp = $stamp->refresh()->getRawOriginal();

    $originalCount = StampSeries::count();

    $response = $this
        ->withSession(['locale' => $locale])
        ->delete(route('backend.stamp-series.destroy', $series));

    $response
        ->assertRedirect(route('backend.stamp-series.index'))
        ->assertSessionHas(
            'error',
            str_replace(
                ':name',
                $series->name,
                $messages['series_delete_blocked']
            )
        )
        ->assertSessionMissing('success');

    expect(StampSeries::count())
        ->toBe($originalCount);

    expect($series->refresh()->getRawOriginal())
        ->toBe($originalSeries);

    expect($stamp->refresh()->getRawOriginal())
        ->toBe($originalStamp);

    expect($series->stamps()->whereKey($stamp->id)->exists())
        ->toBeTrue();
})->with('user feedback expected messages');

/*
|--------------------------------------------------------------------------
| Postzegelserie verwijderen
|--------------------------------------------------------------------------
*/

test('een succesvol verwijderde postzegelserie toont een melding in de gekozen taal', function (
    string $locale,
    array $messages
) {
    $country = Country::factory()->create();

    $series = StampSeries::create([
        'country_id' => $country->id,
        'name' => "Série d'été – verwijderen",
        'issue_year' => 2026,
    ]);

    $name = $series->name;
    $originalCount = StampSeries::count();

    $response = $this
        ->withSession(['locale' => $locale])
        ->delete(route('backend.stamp-series.destroy', $series));

    $response
        ->assertRedirect(route('backend.stamp-series.index'))
        ->assertSessionHas(
            'success',
            str_replace(':name', $name, $messages['series_deleted'])
        )
        ->assertSessionMissing('error');

    $this->assertModelMissing($series);

    expect(StampSeries::count())
        ->toBe($originalCount - 1);
})->with('user feedback expected messages');
