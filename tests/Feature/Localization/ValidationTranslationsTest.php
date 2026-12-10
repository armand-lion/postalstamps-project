<?php

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;

/*
|--------------------------------------------------------------------------
| Datasets
|--------------------------------------------------------------------------
*/

dataset('validation translation locales', [
    'Nederlands' => 'nl',
    'Engels' => 'en',
    'Duits' => 'de',
    'Frans' => 'fr',
    'Spaans' => 'es',
]);

dataset('validation translation expected attributes', [
    'Nederlands' => [
        'nl',
        'tijdzone',
        'catalogusnummer',
        'Nederlandse naam',
        'beschrijving van de afwijking',
    ],
    'Engels' => [
        'en',
        'time zone',
        'catalog number',
        'Dutch name',
        'description of the deviation',
    ],
    'Duits' => [
        'de',
        'Zeitzone',
        'Katalognummer',
        'niederländischer Name',
        'Beschreibung der Abweichung',
    ],
    'Frans' => [
        'fr',
        'fuseau horaire',
        'numéro de catalogue',
        'nom en néerlandais',
        'description de l’anomalie',
    ],
    'Spaans' => [
        'es',
        'zona horaria',
        'número de catálogo',
        'nombre en neerlandés',
        'descripción de la anomalía',
    ],
]);

dataset('validation translation expected custom messages', [
    'Nederlands' => [
        'nl',
        'Het wachtwoord moet minimaal 8 tekens bevatten.',
        'De wachtwoorden komen niet overeen.',
        'De geselecteerde postzegelserie is ongeldig.',
    ],
    'Engels' => [
        'en',
        'The password must be at least 8 characters long.',
        'The passwords do not match.',
        'The selected stamp series is invalid.',
    ],
    'Duits' => [
        'de',
        'Das Passwort muss mindestens 8 Zeichen lang sein.',
        'Die Passwörter stimmen nicht überein.',
        'Die ausgewählte Briefmarkenserie ist ungültig.',
    ],
    'Frans' => [
        'fr',
        'Le mot de passe doit contenir au moins 8 caractères.',
        'Les mots de passe ne correspondent pas.',
        'La série de timbres sélectionnée est invalide.',
    ],
    'Spaans' => [
        'es',
        'La contraseña debe contener al menos 8 caracteres.',
        'Las contraseñas no coinciden.',
        'La serie de sellos seleccionada no es válida.',
    ],
]);

/*
|--------------------------------------------------------------------------
| Hulpfuncties
|--------------------------------------------------------------------------
*/

function loadValidationTranslations(string $locale): array
{
    return require lang_path("{$locale}/validation.php");
}

function flattenValidationTranslations(
    array $translations,
    string $prefix = ''
): array {
    $result = [];

    foreach ($translations as $key => $value) {
        $fullKey = $prefix === ''
            ? (string) $key
            : $prefix.'.'.$key;

        if (is_array($value)) {
            $result += flattenValidationTranslations(
                $value,
                $fullKey
            );
        } else {
            $result[$fullKey] = $value;
        }
    }

    return $result;
}

function validationTranslationPlaceholders(string $value): array
{
    preg_match_all(
        '/:[a-zA-Z_][a-zA-Z0-9_]*/',
        $value,
        $matches
    );

    $placeholders = array_values(
        array_unique($matches[0])
    );

    sort($placeholders);

    return $placeholders;
}

function sortedValidationTranslationKeys(array $translations): array
{
    $keys = array_keys($translations);

    sort($keys, SORT_STRING | SORT_FLAG_CASE);

    return $keys;
}

/*
|--------------------------------------------------------------------------
| Aanwezigheid en structuur
|--------------------------------------------------------------------------
*/

test('het validatiebestand is aanwezig voor iedere ondersteunde taal', function (
    string $locale
) {
    expect(
        is_file(lang_path("{$locale}/validation.php"))
    )->toBeTrue();
})->with('validation translation locales');

test('het validatiebestand bevat de vereiste onderdelen', function (
    string $locale
) {
    $translations = loadValidationTranslations($locale);

    expect($translations)
        ->toBeArray()
        ->toHaveKeys([
            'required',
            'string',
            'integer',
            'numeric',
            'email',
            'boolean',
            'array',
            'date',
            'timezone',
            'min',
            'max',
            'between',
            'size',
            'password',
            'custom',
            'attributes',
        ]);

    expect($translations['custom'])->toBeArray();
    expect($translations['attributes'])->toBeArray();
})->with('validation translation locales');

test('alle validatiebestanden bevatten dezelfde validatiekeys', function (
    string $locale
) {
    $reference = flattenValidationTranslations(
        loadValidationTranslations('nl')
    );

    $translations = flattenValidationTranslations(
        loadValidationTranslations($locale)
    );

    expect(
        sortedValidationTranslationKeys($translations)
    )->toBe(
        sortedValidationTranslationKeys($reference)
    );
})->with('validation translation locales');

test('alle validatiebestanden bevatten dezelfde validatieattributen', function (
    string $locale
) {
    $reference = loadValidationTranslations('nl');
    $translations = loadValidationTranslations($locale);

    expect(
        sortedValidationTranslationKeys(
            $translations['attributes']
        )
    )->toBe(
        sortedValidationTranslationKeys(
            $reference['attributes']
        )
    );
})->with('validation translation locales');

test('alle validatievertalingen bevatten een niet lege tekstwaarde', function (
    string $locale
) {
    $translations = flattenValidationTranslations(
        loadValidationTranslations($locale)
    );

    foreach ($translations as $key => $value) {
        $this->assertIsString(
            $value,
            "Ongeldige vertaalwaarde voor {$locale}: {$key}"
        );

        $this->assertNotSame(
            '',
            trim($value),
            "Lege vertaalwaarde voor {$locale}: {$key}"
        );
    }
})->with('validation translation locales');

/*
|--------------------------------------------------------------------------
| Placeholders
|--------------------------------------------------------------------------
*/

test('alle validatievertalingen bevatten dezelfde unieke placeholders', function (
    string $locale
) {
    $reference = flattenValidationTranslations(
        loadValidationTranslations('nl')
    );

    $translations = flattenValidationTranslations(
        loadValidationTranslations($locale)
    );

    foreach ($reference as $key => $value) {
        $this->assertArrayHasKey(
            $key,
            $translations
        );

        $this->assertSame(
            validationTranslationPlaceholders($value),
            validationTranslationPlaceholders(
                $translations[$key]
            ),
            "Afwijkende placeholders voor {$locale}: {$key}"
        );
    }
})->with('validation translation locales');

/*
|--------------------------------------------------------------------------
| Beschikbaarheid zonder fallback
|--------------------------------------------------------------------------
*/

test('alle validatiemeldingen zijn rechtstreeks beschikbaar in de gekozen taal', function (
    string $locale
) {
    $translations = loadValidationTranslations($locale);

    unset($translations['attributes']);

    $translations = flattenValidationTranslations(
        $translations
    );

    foreach ($translations as $key => $value) {
        $translationKey = "validation.{$key}";

        $this->assertTrue(
            Lang::hasForLocale($translationKey, $locale),
            "Ontbrekende validatiemelding voor {$locale}: {$key}"
        );

        $this->assertSame(
            $value,
            Lang::get(
                $translationKey,
                [],
                $locale,
                false
            ),
            "Afwijkende validatiemelding voor {$locale}: {$key}"
        );
    }
})->with('validation translation locales');

test('alle validatieattributen zijn rechtstreeks beschikbaar zonder fallback', function (
    string $locale
) {
    $translations = loadValidationTranslations($locale);

    $attributes = Lang::get(
        'validation.attributes',
        [],
        $locale,
        false
    );

    expect($attributes)
        ->toBeArray()
        ->toBe($translations['attributes']);
})->with('validation translation locales');

/*
|--------------------------------------------------------------------------
| Applicatiespecifieke attributen
|--------------------------------------------------------------------------
*/

test('de belangrijkste applicatiespecifieke validatieattributen zijn aanwezig', function (
    string $locale
) {
    $attributes = loadValidationTranslations($locale)['attributes'];

    expect($attributes)->toHaveKeys([
        'acquisition_date',
        'acquisition_method',
        'catalog_id',
        'catalog_edition_id',
        'catalog_number',
        'catalog_value',
        'collectible_id',
        'collectible_type_id',
        'condition_id',
        'country_id',
        'currency',
        'designer',
        'edition_name',
        'edition_year',
        'face_value',
        'gum_condition',
        'image',
        'image_type',
        'import_mode',
        'issue_date',
        'issue_year',
        'parent_stamp_id',
        'perforation',
        'printing_method',
        'publication_date',
        'purchase_currency',
        'purchase_price',
        'quantity',
        'source_edition_id',
        'stamp_id',
        'stamp_series_id',
        'timezone',
        'valuation_date',
        'value',
        'variant_description',
        'watermark',
    ]);
})->with('validation translation locales');

test('de verwachte applicatiespecifieke attributen zijn correct vertaald', function (
    string $locale,
    string $timezone,
    string $catalogNumber,
    string $dutchName,
    string $variantDescription
) {
    $attributes = loadValidationTranslations($locale)['attributes'];

    expect($attributes['timezone'])
        ->toBe($timezone);

    expect($attributes['catalog_number'])
        ->toBe($catalogNumber);

    expect($attributes['translations.nl.name'])
        ->toBe($dutchName);

    expect($attributes['variant_description'])
        ->toBe($variantDescription);
})->with('validation translation expected attributes');

test('alle ondersteunde invoertalen hebben eigen validatieattributen', function (
    string $locale
) {
    $attributes = loadValidationTranslations($locale)['attributes'];

    foreach (['nl', 'en', 'de', 'fr', 'es'] as $inputLocale) {
        expect($attributes)->toHaveKeys([
            "translations.{$inputLocale}",
            "translations.{$inputLocale}.name",
            "translations.{$inputLocale}.description",
            "translations.{$inputLocale}.variant_description",
            "newCountryTranslations.{$inputLocale}",
            "newCountryTranslations.{$inputLocale}.name",
            "newCountryTranslations.{$inputLocale}.description",
        ]);
    }
})->with('validation translation locales');

test('de benodigde wildcardattributen zijn aanwezig', function (
    string $locale
) {
    $attributes = loadValidationTranslations($locale)['attributes'];

    expect($attributes)->toHaveKeys([
        'catalog_entries.*.catalog_number',
        'catalog_entries.*.values',
        'catalog_entries.*.values.*',
        'catalog_editions.*.catalog_number',
        'catalog_editions.*.values',
        'catalog_editions.*.values.*',
        'catalog_values.*',
        'conditionRules.*',
        'conditionRules.*.condition_id',
        'conditionRules.*.country_id',
        'conditionRules.*.issue_year_from',
        'conditionRules.*.issue_year_to',
        'conditionRules.*.sort_order',
        'selectedCountries.*',
        'stamp_ids.*',
        'stamps.*',
        'stamps.*.catalog_number',
        'stamps.*.values',
        'stamps.*.values.*',
        'theme_ids.*',
        'translations.*',
        'translations.*.name',
        'translations.*.description',
        'translations.*.variant_description',
    ]);
})->with('validation translation locales');

/*
|--------------------------------------------------------------------------
| Daadwerkelijke Laravel-validatie
|--------------------------------------------------------------------------
*/

test('een verplicht veld gebruikt het vertaalde validatieattribuut', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [],
        [
            'timezone' => ['required'],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = str_replace(
        ':attribute',
        $translations['attributes']['timezone'],
        $translations['required']
    );

    expect($validator->fails())->toBeTrue();

    expect($validator->errors()->first('timezone'))
        ->toBe($expected)
        ->not->toContain(':attribute');
})->with('validation translation locales');

test('een ongeldige tijdzone gebruikt de vertaalde standaardmelding', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'timezone' => 'Invalid/Timezone',
        ],
        [
            'timezone' => ['required', 'timezone'],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = str_replace(
        ':attribute',
        $translations['attributes']['timezone'],
        $translations['timezone']
    );

    expect($validator->fails())->toBeTrue();

    expect($validator->errors()->first('timezone'))
        ->toBe($expected)
        ->not->toContain(':attribute');
})->with('validation translation locales');

test('een geldige tijdzone veroorzaakt geen validatiefout', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'timezone' => 'Europe/Amsterdam',
        ],
        [
            'timezone' => ['required', 'timezone'],
        ]
    );

    expect($validator->passes())->toBeTrue();
})->with('validation translation locales');

test('een minimale numerieke waarde gebruikt de juiste placeholders', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'quantity' => 0,
        ],
        [
            'quantity' => ['required', 'integer', 'min:1'],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = strtr(
        $translations['min']['numeric'],
        [
            ':attribute' => $translations['attributes']['quantity'],
            ':min' => '1',
        ]
    );

    expect($validator->fails())->toBeTrue();

    expect($validator->errors()->first('quantity'))
        ->toBe($expected)
        ->not->toContain(':attribute')
        ->not->toContain(':min');
})->with('validation translation locales');

test('een maximale numerieke waarde gebruikt de juiste placeholders', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'quantity' => 10000,
        ],
        [
            'quantity' => ['required', 'integer', 'max:9999'],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = strtr(
        $translations['max']['numeric'],
        [
            ':attribute' => $translations['attributes']['quantity'],
            ':max' => '9999',
        ]
    );

    expect($validator->fails())->toBeTrue();

    expect($validator->errors()->first('quantity'))
        ->toBe($expected)
        ->not->toContain(':attribute')
        ->not->toContain(':max');
})->with('validation translation locales');

test('een numerieke waarde buiten het bereik gebruikt beide grenswaarden', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'quantity' => 10000,
        ],
        [
            'quantity' => ['required', 'integer', 'between:1,9999'],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = strtr(
        $translations['between']['numeric'],
        [
            ':attribute' => $translations['attributes']['quantity'],
            ':min' => '1',
            ':max' => '9999',
        ]
    );

    expect($validator->fails())->toBeTrue();

    expect($validator->errors()->first('quantity'))
        ->toBe($expected)
        ->not->toContain(':attribute')
        ->not->toContain(':min')
        ->not->toContain(':max');
})->with('validation translation locales');

test('een ongeldige tekenreekslengte gebruikt het vertaalde attribuut', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'iso_code' => 'ABCD',
        ],
        [
            'iso_code' => ['required', 'string', 'max:3'],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = strtr(
        $translations['max']['string'],
        [
            ':attribute' => $translations['attributes']['iso_code'],
            ':max' => '3',
        ]
    );

    expect($validator->fails())->toBeTrue();

    expect($validator->errors()->first('iso_code'))
        ->toBe($expected)
        ->not->toContain(':attribute')
        ->not->toContain(':max');
})->with('validation translation locales');

/*
|--------------------------------------------------------------------------
| Aangepaste validatiemeldingen
|--------------------------------------------------------------------------
*/

test('de aangepaste validatiemeldingen zijn correct vertaald', function (
    string $locale,
    string $minimumPassword,
    string $confirmedPassword,
    string $invalidStampSeries
) {
    expect(
        Lang::get(
            'validation.custom.password.min',
            ['min' => 8],
            $locale,
            false
        )
    )->toBe($minimumPassword);

    expect(
        Lang::get(
            'validation.custom.password.confirmed',
            [],
            $locale,
            false
        )
    )->toBe($confirmedPassword);

    expect(
        Lang::get(
            'validation.custom.stamp_series_id.exists',
            [],
            $locale,
            false
        )
    )->toBe($invalidStampSeries);
})->with('validation translation expected custom messages');

test('een te kort wachtwoord gebruikt de aangepaste validatiemelding', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'password' => 'abc',
        ],
        [
            'password' => ['required', 'string', 'min:8'],
        ]
    );

    $expected = Lang::get(
        'validation.custom.password.min',
        ['min' => 8],
        $locale,
        false
    );

    expect($validator->fails())->toBeTrue();

    expect($validator->errors()->first('password'))
        ->toBe($expected)
        ->not->toContain(':min');
})->with('validation translation locales');

test('een afwijkende wachtwoordbevestiging gebruikt de aangepaste validatiemelding', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'password' => 'Password123',
            'password_confirmation' => 'Password456',
        ],
        [
            'password' => ['required', 'confirmed'],
        ]
    );

    $expected = Lang::get(
        'validation.custom.password.confirmed',
        [],
        $locale,
        false
    );

    expect($validator->fails())->toBeTrue();

    expect($validator->errors()->first('password'))
        ->toBe($expected);
})->with('validation translation locales');

/*
|--------------------------------------------------------------------------
| Geneste velden en wildcardattributen
|--------------------------------------------------------------------------
*/

test('een genest catalogusnummer gebruikt het vertaalde wildcardattribuut', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'stamps' => [
                [
                    'catalog_number' => '',
                ],
            ],
        ],
        [
            'stamps.*.catalog_number' => ['required'],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = str_replace(
        ':attribute',
        $translations['attributes']['stamps.*.catalog_number'],
        $translations['required']
    );

    expect($validator->fails())->toBeTrue();

    expect(
        $validator->errors()->first('stamps.0.catalog_number')
    )->toBe($expected)
        ->not->toContain(':attribute');
})->with('validation translation locales');

test('een geneste waarderingscategorie gebruikt het vertaalde wildcardattribuut', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'conditionRules' => [
                [
                    'condition_id' => null,
                ],
            ],
        ],
        [
            'conditionRules.*.condition_id' => ['required'],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = str_replace(
        ':attribute',
        $translations['attributes']['conditionRules.*.condition_id'],
        $translations['required']
    );

    expect($validator->fails())->toBeTrue();

    expect(
        $validator->errors()->first(
            'conditionRules.0.condition_id'
        )
    )->toBe($expected)
        ->not->toContain(':attribute');
})->with('validation translation locales');

test('een meertalig naamveld gebruikt het specifieke taalattribuut', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'translations' => [
                'nl' => [
                    'name' => '',
                ],
            ],
        ],
        [
            'translations.*.name' => ['required'],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = str_replace(
        ':attribute',
        $translations['attributes']['translations.nl.name'],
        $translations['required']
    );

    expect($validator->fails())->toBeTrue();

    expect(
        $validator->errors()->first('translations.nl.name')
    )->toBe($expected)
        ->not->toContain(':attribute');
})->with('validation translation locales');

test('een meertalige afwijkingsbeschrijving gebruikt het specifieke taalattribuut', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'translations' => [
                'de' => [
                    'variant_description' => '',
                ],
            ],
        ],
        [
            'translations.*.variant_description' => ['required'],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = str_replace(
        ':attribute',
        $translations['attributes']['translations.de.variant_description'],
        $translations['required']
    );

    expect($validator->fails())->toBeTrue();

    expect(
        $validator->errors()->first(
            'translations.de.variant_description'
        )
    )->toBe($expected)
        ->not->toContain(':attribute');
})->with('validation translation locales');

test('een meertalige landnaam gebruikt het specifieke taalattribuut', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'newCountryTranslations' => [
                'fr' => [
                    'name' => '',
                ],
            ],
        ],
        [
            'newCountryTranslations.*.name' => ['required'],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = str_replace(
        ':attribute',
        $translations['attributes']['newCountryTranslations.fr.name'],
        $translations['required']
    );

    expect($validator->fails())->toBeTrue();

    expect(
        $validator->errors()->first(
            'newCountryTranslations.fr.name'
        )
    )->toBe($expected)
        ->not->toContain(':attribute');
})->with('validation translation locales');

/*
|--------------------------------------------------------------------------
| Taalwisselingen
|--------------------------------------------------------------------------
*/

test('een taalwisseling resulteert in een validatiemelding in de gekozen taal', function () {
    $originalLocale = app()->getLocale();

    $messages = [];

    try {
        foreach (['nl', 'en', 'de', 'fr', 'es'] as $locale) {
            app()->setLocale($locale);

            $validator = Validator::make(
                [],
                [
                    'timezone' => ['required'],
                ]
            );

            expect($validator->fails())->toBeTrue();

            $translations = loadValidationTranslations($locale);

            $expected = str_replace(
                ':attribute',
                $translations['attributes']['timezone'],
                $translations['required']
            );

            $message = $validator->errors()->first('timezone');

            expect($message)->toBe($expected);

            $messages[$locale] = $message;
        }

        expect(array_unique($messages))->toHaveCount(5);
    } finally {
        app()->setLocale($originalLocale);
    }
});

/*
|--------------------------------------------------------------------------
| Verwijderde voorbeeldvertalingen
|--------------------------------------------------------------------------
*/

test('de overbodige Laravel voorbeeldvertalingen zijn verwijderd', function (
    string $locale
) {
    $translations = loadValidationTranslations($locale);

    expect($translations['custom'])
        ->not->toHaveKey('attribute-name');

    expect($translations['password'])
        ->not->toHaveKey('password');

    expect($translations)
        ->not->toHaveKey('password_confirmation');
})->with('validation translation locales');

/*
|--------------------------------------------------------------------------
| Bevestiging van bulkbewerkingen
|--------------------------------------------------------------------------
*/

dataset('bulk apply validation expected attributes', [
    'Nederlands' => [
        'nl',
        'bevestiging',
        'controlecode van het voorbeeld',
    ],
    'Engels' => [
        'en',
        'confirmation',
        'preview verification code',
    ],
    'Duits' => [
        'de',
        'Bestätigung',
        'Prüfcode der Vorschau',
    ],
    'Frans' => [
        'fr',
        'confirmation',
        'code de vérification de l’aperçu',
    ],
    'Spaans' => [
        'es',
        'confirmación',
        'código de verificación de la vista previa',
    ],
]);

test('de validatieattributen voor bulkbevestiging zijn correct vertaald', function (
    string $locale,
    string $confirmed,
    string $previewHash
) {
    $attributes = Lang::get(
        'validation.attributes',
        [],
        $locale,
        false
    );

    expect($attributes)
        ->toBeArray()
        ->toHaveKeys([
            'confirmed',
            'preview_hash',
        ]);

    expect($attributes['confirmed'])
        ->toBe($confirmed);

    expect($attributes['preview_hash'])
        ->toBe($previewHash);
})->with('bulk apply validation expected attributes');

test('een ontbrekende bulkbevestiging gebruikt het vertaalde attribuut', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [],
        [
            'confirmed' => [
                'required',
                'accepted',
            ],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = str_replace(
        ':attribute',
        $translations['attributes']['confirmed'],
        $translations['required']
    );

    expect($validator->fails())->toBeTrue();

    expect($validator->errors()->first('confirmed'))
        ->toBe($expected)
        ->not->toContain(':attribute');
})->with('validation translation locales');

test('een geweigerde bulkbevestiging gebruikt de vertaalde validatiemelding', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'confirmed' => false,
        ],
        [
            'confirmed' => [
                'required',
                'accepted',
            ],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = str_replace(
        ':attribute',
        $translations['attributes']['confirmed'],
        $translations['accepted']
    );

    expect($validator->fails())->toBeTrue();

    expect($validator->errors()->first('confirmed'))
        ->toBe($expected)
        ->not->toContain(':attribute');
})->with('validation translation locales');

test('een ontbrekende controlecode gebruikt het vertaalde validatieattribuut', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [],
        [
            'preview_hash' => [
                'required',
                'string',
                'size:64',
                'regex:/\A[a-f0-9]{64}\z/',
            ],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = str_replace(
        ':attribute',
        $translations['attributes']['preview_hash'],
        $translations['required']
    );

    expect($validator->fails())->toBeTrue();

    expect($validator->errors()->first('preview_hash'))
        ->toBe($expected)
        ->not->toContain(':attribute');
})->with('validation translation locales');

test('een controlecode met een ongeldige lengte gebruikt de vertaalde validatiemelding', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'preview_hash' => str_repeat('a', 63),
        ],
        [
            'preview_hash' => [
                'required',
                'string',
                'size:64',
                'regex:/\A[a-f0-9]{64}\z/',
            ],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = strtr(
        $translations['size']['string'],
        [
            ':attribute' => $translations['attributes']['preview_hash'],
            ':size' => '64',
        ]
    );

    expect($validator->fails())->toBeTrue();

    expect($validator->errors()->first('preview_hash'))
        ->toBe($expected)
        ->not->toContain(':attribute')
        ->not->toContain(':size');
})->with('validation translation locales');

test('een controlecode met ongeldige tekens gebruikt de vertaalde validatiemelding', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'preview_hash' => str_repeat('z', 64),
        ],
        [
            'preview_hash' => [
                'required',
                'string',
                'size:64',
                'regex:/\A[a-f0-9]{64}\z/',
            ],
        ]
    );

    $translations = loadValidationTranslations($locale);

    $expected = str_replace(
        ':attribute',
        $translations['attributes']['preview_hash'],
        $translations['regex']
    );

    expect($validator->fails())->toBeTrue();

    expect($validator->errors()->first('preview_hash'))
        ->toBe($expected)
        ->not->toContain(':attribute');
})->with('validation translation locales');

test('een geldige bulkbevestiging en controlecode veroorzaken geen validatiefouten', function (
    string $locale
) {
    app()->setLocale($locale);

    $validator = Validator::make(
        [
            'confirmed' => true,
            'preview_hash' => hash('sha256', 'test-preview'),
        ],
        [
            'confirmed' => [
                'required',
                'accepted',
            ],
            'preview_hash' => [
                'required',
                'string',
                'size:64',
                'regex:/\A[a-f0-9]{64}\z/',
            ],
        ]
    );

    expect($validator->passes())->toBeTrue();
})->with('validation translation locales');
