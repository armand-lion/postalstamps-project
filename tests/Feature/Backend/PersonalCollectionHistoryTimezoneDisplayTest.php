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
use App\Models\Stamp;
use App\Models\StampCopy;
use App\Models\User;

beforeEach(function () {
    app()->setLocale('nl');

    $this->owner = User::factory()->create([
        'is_admin' => false,
    ]);

    $this->owner->forceFill([
        'timezone' => 'Europe/Amsterdam',
    ])->save();

    $this->country = Country::factory()->create();

    $this->stamp = Stamp::factory()->create([
        'country_id' => $this->country->id,
        'name' => 'Tijdzone geschiedenispostzegel',
        'issue_year' => 2026,
    ]);

    $this->stampCopy = StampCopy::create([
        'user_id' => $this->owner->id,
        'stamp_id' => $this->stamp->id,
        'quantity' => 1,
    ]);

    $this->collectibleType = CollectibleType::create([
        'slug' => 'fdc',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->collectible = Collectible::create([
        'collectible_type_id' => $this->collectibleType->id,
        'country_id' => $this->country->id,
        'name' => 'Tijdzone geschiedenisverzamelobject',
        'issue_year' => 2026,
    ]);

    $this->collectibleCopy = CollectibleCopy::create([
        'user_id' => $this->owner->id,
        'collectible_id' => $this->collectible->id,
        'quantity' => 1,
    ]);

    $this->createBatch = function (
        string $utcTimestamp,
        array $attributes = []
    ) {
        $batch = $this->owner
            ->personalCollectionChangeBatches()
            ->create(array_replace([
                'operation' => PersonalCollectionOperation::BulkUpdate,
                'description' => 'Persoonlijke tijdzonegeschiedenis',
                'copy_count' => 2,
            ], $attributes));

        $batch->forceFill([
            'created_at' => $utcTimestamp,
            'updated_at' => $utcTimestamp,
        ])->save();

        $batch->logs()->create([
            'copy_type' => PersonalCollectionCopyType::StampCopy,
            'copy_id' => $this->stampCopy->id,
            'object_id' => $this->stamp->id,
            'object_name' => 'Historische tijdzonepostzegel',
            'entity_type' => PersonalCollectionEntityType::Copy,
            'entity_id' => $this->stampCopy->id,
            'action' => PersonalCollectionChangeAction::Updated,
            'old_values' => [
                'quantity' => 1,
                'acquisition_date' => '2026-12-31',
            ],
            'new_values' => [
                'quantity' => 2,
                'acquisition_date' => '2027-01-01',
            ],
        ]);

        $batch->logs()->create([
            'copy_type' => PersonalCollectionCopyType::CollectibleCopy,
            'copy_id' => $this->collectibleCopy->id,
            'object_id' => $this->collectible->id,
            'object_name' => 'Historisch tijdzoneverzamelobject',
            'entity_type' => PersonalCollectionEntityType::Copy,
            'entity_id' => $this->collectibleCopy->id,
            'action' => PersonalCollectionChangeAction::Updated,
            'old_values' => [
                'quantity' => 1,
            ],
            'new_values' => [
                'quantity' => 2,
            ],
        ]);

        return $batch;
    };

    $this->historyUrls = function (
        PersonalCollectionChangeBatch $batch
    ) {
        return [
            'algemeen overzicht' => route(
                'backend.personal-collection.history.index'
            ),

            'batchdetails' => route(
                'backend.personal-collection.history.show',
                $batch->id
            ),

            'postzegelexemplaar' => route(
                'backend.stamp-copies.history.index',
                $this->stampCopy
            ),

            'verzamelexemplaar' => route(
                'backend.collectible-copies.history.index',
                $this->collectibleCopy
            ),
        ];
    };
});

/*
|--------------------------------------------------------------------------
| Tijdzonedataset
|--------------------------------------------------------------------------
*/

dataset('personal collection history timezones', [
    'Amsterdam wintertijd' => [
        'Europe/Amsterdam',
        '2026-01-15 12:34:56',
        '15-01-2026 13:34:56',
        '+01:00',
    ],

    'Amsterdam zomertijd' => [
        'Europe/Amsterdam',
        '2026-07-15 12:34:56',
        '15-07-2026 14:34:56',
        '+02:00',
    ],

    'Amsterdam volgende kalenderdag' => [
        'Europe/Amsterdam',
        '2026-01-15 23:30:45',
        '16-01-2026 00:30:45',
        '+01:00',
    ],

    'Amsterdam volgend kalenderjaar' => [
        'Europe/Amsterdam',
        '2026-12-31 23:30:45',
        '01-01-2027 00:30:45',
        '+01:00',
    ],

    'Amsterdam voor overgang zomertijd' => [
        'Europe/Amsterdam',
        '2026-03-29 00:59:59',
        '29-03-2026 01:59:59',
        '+01:00',
    ],

    'Amsterdam na overgang zomertijd' => [
        'Europe/Amsterdam',
        '2026-03-29 01:00:00',
        '29-03-2026 03:00:00',
        '+02:00',
    ],

    'Amsterdam eerste dubbele wintertijd' => [
        'Europe/Amsterdam',
        '2026-10-25 00:30:15',
        '25-10-2026 02:30:15',
        '+02:00',
    ],

    'Amsterdam tweede dubbele wintertijd' => [
        'Europe/Amsterdam',
        '2026-10-25 01:30:15',
        '25-10-2026 02:30:15',
        '+01:00',
    ],

    'New York wintertijd' => [
        'America/New_York',
        '2026-01-15 12:34:56',
        '15-01-2026 07:34:56',
        '-05:00',
    ],

    'New York zomertijd' => [
        'America/New_York',
        '2026-07-15 12:34:56',
        '15-07-2026 08:34:56',
        '-04:00',
    ],

    'New York vorige kalenderdag' => [
        'America/New_York',
        '2026-01-15 02:30:45',
        '14-01-2026 21:30:45',
        '-05:00',
    ],

    'New York vorig kalenderjaar' => [
        'America/New_York',
        '2027-01-01 02:30:45',
        '31-12-2026 21:30:45',
        '-05:00',
    ],

    'Kathmandu 45 minuten offset' => [
        'Asia/Kathmandu',
        '2026-06-15 12:34:56',
        '15-06-2026 18:19:56',
        '+05:45',
    ],

    'Kolkata 30 minuten offset' => [
        'Asia/Kolkata',
        '2026-06-15 12:34:56',
        '15-06-2026 18:04:56',
        '+05:30',
    ],

    'Tokyo' => [
        'Asia/Tokyo',
        '2026-06-15 18:34:56',
        '16-06-2026 03:34:56',
        '+09:00',
    ],

    'UTC zonder verschuiving' => [
        'UTC',
        '2026-06-15 12:34:56',
        '15-06-2026 12:34:56',
        '+00:00',
    ],
]);

/*
|--------------------------------------------------------------------------
| Algemeen geschiedenisoverzicht
|--------------------------------------------------------------------------
*/

test('het persoonlijke geschiedenisoverzicht toont het lokale tijdstip', function (
    string $timezone,
    string $utcTimestamp,
    string $expectedLocal,
    string $expectedOffset
) {
    $this->owner->forceFill([
        'timezone' => $timezone,
    ])->save();

    ($this->createBatch)($utcTimestamp);

    $expectedUtc = str_replace(
        ' ',
        'T',
        $utcTimestamp
    ).'.000000Z';

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertSee(
            'datetime="'.$expectedUtc.'"',
            false
        )
        ->assertSee(
            'title="'.$timezone.' (UTC'.$expectedOffset.')"',
            false
        )
        ->assertSee(
            '>'.substr($expectedLocal, 0, 16).'</time>',
            false
        );
})->with('personal collection history timezones');

/*
|--------------------------------------------------------------------------
| Detailpagina wijzigingsbatch
|--------------------------------------------------------------------------
*/

test('de persoonlijke batchdetailpagina toont het lokale tijdstip met seconden', function (
    string $timezone,
    string $utcTimestamp,
    string $expectedLocal,
    string $expectedOffset
) {
    $this->owner->forceFill([
        'timezone' => $timezone,
    ])->save();

    $batch = ($this->createBatch)($utcTimestamp);

    $expectedUtc = str_replace(
        ' ',
        'T',
        $utcTimestamp
    ).'.000000Z';

    $this->actingAs($this->owner)
        ->get(route(
            'backend.personal-collection.history.show',
            $batch->id
        ))
        ->assertOk()
        ->assertSee(
            'datetime="'.$expectedUtc.'"',
            false
        )
        ->assertSee(
            'title="'.$timezone.' (UTC'.$expectedOffset.')"',
            false
        )
        ->assertSee(
            '>'.$expectedLocal.'</time>',
            false
        );
})->with('personal collection history timezones');

/*
|--------------------------------------------------------------------------
| Geschiedenis persoonlijk postzegelexemplaar
|--------------------------------------------------------------------------
*/

test('de geschiedenis van een persoonlijk postzegelexemplaar toont het lokale tijdstip', function (
    string $timezone,
    string $utcTimestamp,
    string $expectedLocal,
    string $expectedOffset
) {
    $this->owner->forceFill([
        'timezone' => $timezone,
    ])->save();

    ($this->createBatch)($utcTimestamp);

    $expectedUtc = str_replace(
        ' ',
        'T',
        $utcTimestamp
    ).'.000000Z';

    $this->actingAs($this->owner)
        ->get(route(
            'backend.stamp-copies.history.index',
            $this->stampCopy
        ))
        ->assertOk()
        ->assertSee(
            'datetime="'.$expectedUtc.'"',
            false
        )
        ->assertSee(
            'title="'.$timezone.' (UTC'.$expectedOffset.')"',
            false
        )
        ->assertSee(
            '>'.substr($expectedLocal, 0, 16).'</time>',
            false
        );
})->with('personal collection history timezones');

/*
|--------------------------------------------------------------------------
| Geschiedenis persoonlijk verzamelobject
|--------------------------------------------------------------------------
*/

test('de geschiedenis van een persoonlijk verzamelobject toont het lokale tijdstip', function (
    string $timezone,
    string $utcTimestamp,
    string $expectedLocal,
    string $expectedOffset
) {
    $this->owner->forceFill([
        'timezone' => $timezone,
    ])->save();

    ($this->createBatch)($utcTimestamp);

    $expectedUtc = str_replace(
        ' ',
        'T',
        $utcTimestamp
    ).'.000000Z';

    $this->actingAs($this->owner)
        ->get(route(
            'backend.collectible-copies.history.index',
            $this->collectibleCopy
        ))
        ->assertOk()
        ->assertSee(
            'datetime="'.$expectedUtc.'"',
            false
        )
        ->assertSee(
            'title="'.$timezone.' (UTC'.$expectedOffset.')"',
            false
        )
        ->assertSee(
            '>'.substr($expectedLocal, 0, 16).'</time>',
            false
        );
})->with('personal collection history timezones');

/*
|--------------------------------------------------------------------------
| Gewijzigde persoonlijke tijdzone
|--------------------------------------------------------------------------
*/

test('een gewijzigde persoonlijke tijdzone wordt op alle geschiedenispaginas toegepast', function () {
    $batch = ($this->createBatch)(
        '2026-07-15 12:34:56'
    );

    $urls = ($this->historyUrls)($batch);

    $this->actingAs($this->owner);

    foreach ($urls as $page => $url) {
        $expected = $page === 'batchdetails'
            ? '15-07-2026 14:34:56'
            : '15-07-2026 14:34';

        $this->get($url)
            ->assertOk()
            ->assertSee('>'.$expected.'</time>', false)
            ->assertSee(
                'title="Europe/Amsterdam (UTC+02:00)"',
                false
            );
    }

    $this->owner->forceFill([
        'timezone' => 'America/New_York',
    ])->save();

    $this->actingAs($this->owner->fresh());

    foreach ($urls as $page => $url) {
        $expected = $page === 'batchdetails'
            ? '15-07-2026 08:34:56'
            : '15-07-2026 08:34';

        $this->get($url)
            ->assertOk()
            ->assertSee('>'.$expected.'</time>', false)
            ->assertSee(
                'title="America/New_York (UTC-04:00)"',
                false
            )
            ->assertSee(
                'datetime="2026-07-15T12:34:56.000000Z"',
                false
            );
    }
});

test('een administrator gebruikt zijn eigen persoonlijke tijdzone', function () {
    $this->owner->forceFill([
        'is_admin' => true,
        'timezone' => 'Asia/Tokyo',
    ])->save();

    $batch = ($this->createBatch)(
        '2026-06-15 12:34:56'
    );

    $this->actingAs($this->owner);

    foreach (($this->historyUrls)($batch) as $page => $url) {
        $expected = $page === 'batchdetails'
            ? '15-06-2026 21:34:56'
            : '15-06-2026 21:34';

        $this->get($url)
            ->assertOk()
            ->assertSee('>'.$expected.'</time>', false)
            ->assertSee(
                'title="Asia/Tokyo (UTC+09:00)"',
                false
            );
    }
});

test('verschillende gebruikers zien hetzelfde utc tijdstip in hun eigen tijdzone', function () {
    $otherUser = User::factory()->create([
        'is_admin' => false,
    ]);

    $otherUser->forceFill([
        'timezone' => 'America/New_York',
    ])->save();

    $ownBatch = ($this->createBatch)(
        '2026-07-15 12:34:56'
    );

    $otherBatch = $otherUser
        ->personalCollectionChangeBatches()
        ->create([
            'operation' => PersonalCollectionOperation::Update,
            'description' => 'Geschiedenis andere tijdzone',
            'copy_count' => 1,
        ]);

    $otherBatch->forceFill([
        'created_at' => '2026-07-15 12:34:56',
        'updated_at' => '2026-07-15 12:34:56',
    ])->save();

    $this->actingAs($this->owner)
        ->get(route(
            'backend.personal-collection.history.show',
            $ownBatch->id
        ))
        ->assertOk()
        ->assertSee(
            '>15-07-2026 14:34:56</time>',
            false
        )
        ->assertSee(
            'datetime="2026-07-15T12:34:56.000000Z"',
            false
        );

    $this->actingAs($otherUser)
        ->get(route(
            'backend.personal-collection.history.show',
            $otherBatch->id
        ))
        ->assertOk()
        ->assertSee(
            '>15-07-2026 08:34:56</time>',
            false
        )
        ->assertSee(
            'datetime="2026-07-15T12:34:56.000000Z"',
            false
        );

    $this->get(route(
        'backend.personal-collection.history.show',
        $ownBatch->id
    ))->assertNotFound();
});

/*
|--------------------------------------------------------------------------
| Kalenderdatums blijven ongewijzigd
|--------------------------------------------------------------------------
*/

test('historische kalenderdatums worden niet naar de persoonlijke tijdzone geconverteerd', function (
    string $timezone
) {
    $this->owner->forceFill([
        'timezone' => $timezone,
    ])->save();

    $batch = ($this->createBatch)(
        '2026-12-31 23:30:45'
    );

    $this->actingAs($this->owner)
        ->get(route(
            'backend.personal-collection.history.show',
            $batch->id
        ))
        ->assertOk()
        ->assertSee('Aankoopdatum')
        ->assertSee('31-12-2026')
        ->assertSee('01-01-2027');

    $log = $batch->logs()
        ->where(
            'copy_type',
            PersonalCollectionCopyType::StampCopy->value
        )
        ->firstOrFail();

    expect($log->old_values['acquisition_date'])
        ->toBe('2026-12-31')
        ->and($log->new_values['acquisition_date'])
        ->toBe('2027-01-01');
})->with([
    'Europe/Amsterdam',
    'America/New_York',
    'Asia/Kathmandu',
    'Asia/Kolkata',
    'Asia/Tokyo',
    'UTC',
]);

test('historische waarderingsdatums blijven kalenderdatums', function (
    string $timezone
) {
    $this->owner->forceFill([
        'timezone' => $timezone,
    ])->save();

    $batch = ($this->createBatch)(
        '2026-12-31 23:30:45'
    );

    $log = $batch->logs()->create([
        'copy_type' => PersonalCollectionCopyType::StampCopy,
        'copy_id' => $this->stampCopy->id,
        'object_id' => $this->stamp->id,
        'object_name' => 'Historische waarderingsdatum',
        'entity_type' => PersonalCollectionEntityType::Valuation,
        'entity_id' => 999,
        'action' => PersonalCollectionChangeAction::Updated,
        'old_values' => [
            'valuation_date' => '2024-02-29',
        ],
        'new_values' => [
            'valuation_date' => '2026-10-25',
        ],
    ]);

    $this->actingAs($this->owner)
        ->get(route(
            'backend.personal-collection.history.show',
            $batch->id
        ))
        ->assertOk()
        ->assertSee('Waarderingsdatum')
        ->assertSee('29-02-2024')
        ->assertSee('25-10-2026');

    $log->refresh();

    expect($log->old_values['valuation_date'])
        ->toBe('2024-02-29')
        ->and($log->new_values['valuation_date'])
        ->toBe('2026-10-25');
})->with([
    'Europe/Amsterdam',
    'America/New_York',
    'Asia/Kathmandu',
    'UTC',
]);

/*
|--------------------------------------------------------------------------
| Chronologische sortering tijdens wintertijd
|--------------------------------------------------------------------------
*/

test('de geschiedenis blijft op utc gesorteerd tijdens de overgang naar wintertijd', function () {
    $earlier = ($this->createBatch)(
        '2026-10-25 00:45:00',
        [
            'description' => 'Eerdere wijziging tijdens zomertijd',
        ]
    );

    $later = ($this->createBatch)(
        '2026-10-25 01:15:00',
        [
            'description' => 'Latere wijziging tijdens wintertijd',
        ]
    );

    $urls = [
        route('backend.personal-collection.history.index'),

        route(
            'backend.stamp-copies.history.index',
            $this->stampCopy
        ),

        route(
            'backend.collectible-copies.history.index',
            $this->collectibleCopy
        ),
    ];

    $this->actingAs($this->owner);

    foreach ($urls as $url) {
        $this->get($url)
            ->assertOk()
            ->assertViewHas(
                'batches',
                fn ($batches) => $batches
                    ->getCollection()
                    ->pluck('id')
                    ->all() === [
                        $later->id,
                        $earlier->id,
                    ]
            )
            ->assertSeeInOrder([
                'Latere wijziging tijdens wintertijd',
                'Eerdere wijziging tijdens zomertijd',
            ])
            ->assertSee('>25-10-2026 02:15</time>', false)
            ->assertSee('>25-10-2026 02:45</time>', false)
            ->assertSee(
                'title="Europe/Amsterdam (UTC+01:00)"',
                false
            )
            ->assertSee(
                'title="Europe/Amsterdam (UTC+02:00)"',
                false
            );
    }
});

test('identieke lokale wintertijdstippen behouden hun verschillende utc tijdstippen', function () {
    $earlier = ($this->createBatch)(
        '2026-10-25 00:30:15'
    );

    $later = ($this->createBatch)(
        '2026-10-25 01:30:15'
    );

    $this->actingAs($this->owner)
        ->get(route('backend.personal-collection.history.index'))
        ->assertOk()
        ->assertViewHas(
            'batches',
            fn ($batches) => $batches
                ->getCollection()
                ->pluck('id')
                ->all() === [
                    $later->id,
                    $earlier->id,
                ]
        )
        ->assertSee(
            'datetime="2026-10-25T00:30:15.000000Z"',
            false
        )
        ->assertSee(
            'datetime="2026-10-25T01:30:15.000000Z"',
            false
        )
        ->assertSee(
            'title="Europe/Amsterdam (UTC+02:00)"',
            false
        )
        ->assertSee(
            'title="Europe/Amsterdam (UTC+01:00)"',
            false
        );

    $this->get(route(
        'backend.personal-collection.history.show',
        $earlier->id
    ))
        ->assertOk()
        ->assertSee(
            '>25-10-2026 02:30:15</time>',
            false
        )
        ->assertSee(
            'title="Europe/Amsterdam (UTC+02:00)"',
            false
        );

    $this->get(route(
        'backend.personal-collection.history.show',
        $later->id
    ))
        ->assertOk()
        ->assertSee(
            '>25-10-2026 02:30:15</time>',
            false
        )
        ->assertSee(
            'title="Europe/Amsterdam (UTC+01:00)"',
            false
        );
});

test('een persoonlijke tijdzonewijziging verandert de chronologische batchvolgorde niet', function () {
    $earlier = ($this->createBatch)(
        '2026-10-25 00:45:00'
    );

    $later = ($this->createBatch)(
        '2026-10-25 01:15:00'
    );

    foreach ([
        'Europe/Amsterdam',
        'America/New_York',
        'Asia/Kathmandu',
        'UTC',
    ] as $timezone) {
        $this->owner->forceFill([
            'timezone' => $timezone,
        ])->save();

        $this->actingAs($this->owner->fresh())
            ->get(route('backend.personal-collection.history.index'))
            ->assertOk()
            ->assertViewHas(
                'batches',
                fn ($batches) => $batches
                    ->getCollection()
                    ->pluck('id')
                    ->all() === [
                        $later->id,
                        $earlier->id,
                    ]
            );
    }
});

test('gelijke utc tijdstippen behouden de aflopende id sortering in iedere tijdzone', function () {
    $first = ($this->createBatch)(
        '2026-06-15 12:34:56'
    );

    $second = ($this->createBatch)(
        '2026-06-15 12:34:56'
    );

    $third = ($this->createBatch)(
        '2026-06-15 12:34:56'
    );

    foreach ([
        'Europe/Amsterdam',
        'America/New_York',
        'Asia/Kolkata',
        'UTC',
    ] as $timezone) {
        $this->owner->forceFill([
            'timezone' => $timezone,
        ])->save();

        $this->actingAs($this->owner->fresh())
            ->get(route('backend.personal-collection.history.index'))
            ->assertOk()
            ->assertViewHas(
                'batches',
                fn ($batches) => $batches
                    ->getCollection()
                    ->pluck('id')
                    ->all() === [
                        $third->id,
                        $second->id,
                        $first->id,
                    ]
            );
    }
});

/*
|--------------------------------------------------------------------------
| Database-integriteit
|--------------------------------------------------------------------------
*/

test('lokale geschiedenisweergave wijzigt de oorspronkelijke utc tijdstippen niet', function (
    string $timezone
) {
    $this->owner->forceFill([
        'timezone' => $timezone,
    ])->save();

    $batch = ($this->createBatch)(
        '2026-12-31 23:30:45'
    );

    $originalBatch = $batch->fresh()->getAttributes();

    $originalLogs = $batch->logs()
        ->orderBy('id')
        ->get()
        ->map(fn ($log) => $log->getAttributes())
        ->all();

    $this->actingAs($this->owner);

    foreach (($this->historyUrls)($batch) as $url) {
        $this->get($url)
            ->assertOk()
            ->assertSee(
                'datetime="2026-12-31T23:30:45.000000Z"',
                false
            );
    }

    $batch->refresh();

    expect($batch->getAttributes())
        ->toBe($originalBatch)
        ->and($batch->getRawOriginal('created_at'))
        ->toBe('2026-12-31 23:30:45')
        ->and($batch->getRawOriginal('updated_at'))
        ->toBe('2026-12-31 23:30:45')
        ->and(
            $batch->logs()
                ->orderBy('id')
                ->get()
                ->map(fn ($log) => $log->getAttributes())
                ->all()
        )
        ->toBe($originalLogs);
})->with([
    'Europe/Amsterdam',
    'America/New_York',
    'Asia/Kathmandu',
    'Asia/Kolkata',
    'UTC',
]);

test('lokale geschiedenisweergave wijzigt de persoonlijke exemplaren niet', function () {
    $batch = ($this->createBatch)(
        '2026-12-31 23:30:45'
    );

    $originalStampCopy = $this->stampCopy
        ->fresh()
        ->getAttributes();

    $originalCollectibleCopy = $this->collectibleCopy
        ->fresh()
        ->getAttributes();

    $this->actingAs($this->owner);

    foreach (($this->historyUrls)($batch) as $url) {
        $this->get($url)->assertOk();
    }

    expect($this->stampCopy->fresh()->getAttributes())
        ->toBe($originalStampCopy)
        ->and($this->collectibleCopy->fresh()->getAttributes())
        ->toBe($originalCollectibleCopy);
});

test('lokale geschiedenisweergave maakt geen aanvullende geschiedenisregistraties aan', function () {
    $batch = ($this->createBatch)(
        '2026-12-31 23:30:45'
    );

    $originalBatchCount = $this->owner
        ->personalCollectionChangeBatches()
        ->count();

    $originalLogCount = $batch->logs()->count();

    $this->actingAs($this->owner);

    foreach (($this->historyUrls)($batch) as $url) {
        $this->get($url)->assertOk();
    }

    expect(
        $this->owner->personalCollectionChangeBatches()->count()
    )->toBe($originalBatchCount)
        ->and($batch->logs()->count())
        ->toBe($originalLogCount);
});

/*
|--------------------------------------------------------------------------
| Globale applicatietijdzone
|--------------------------------------------------------------------------
*/

test('persoonlijke geschiedenisweergave laat de globale applicatietijdzone op utc staan', function (
    string $timezone
) {
    $this->owner->forceFill([
        'timezone' => $timezone,
    ])->save();

    $batch = ($this->createBatch)(
        '2026-06-15 12:34:56'
    );

    expect(config('app.timezone'))
        ->toBe('UTC')
        ->and(date_default_timezone_get())
        ->toBe('UTC');

    $this->actingAs($this->owner);

    foreach (($this->historyUrls)($batch) as $url) {
        $this->get($url)->assertOk();

        expect(config('app.timezone'))
            ->toBe('UTC')
            ->and(date_default_timezone_get())
            ->toBe('UTC');
    }

    expect($this->owner->fresh()->timezone)
        ->toBe($timezone);
})->with([
    'Europe/Amsterdam',
    'America/New_York',
    'Asia/Kathmandu',
    'Asia/Kolkata',
    'Asia/Tokyo',
    'UTC',
]);
