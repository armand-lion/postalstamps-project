<?php

use App\Models\Condition;
use App\Models\PersonalCollectionChangeLog;
use App\Models\Stamp;
use App\Models\StampCopy;
use App\Models\StampCopyValuation;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Js;

beforeEach(function () {
    $this->owner = User::factory()->create();

    $this->stamp = Stamp::factory()->create([
        'issue_year' => 1950,
        'issue_date' => '1950-06-15',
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
        'acquisition_date' => '2024-02-29',
    ]);

    $this->actingAs($this->owner);

    $this->setTimezone = function (string $timezone): void {
        $this->owner->timezone = $timezone;
        $this->owner->save();
    };

    $this->freezeUtc = function (string $utc): void {
        $instant = CarbonImmutable::parse($utc, 'UTC');

        Carbon::setTestNow($instant);
        CarbonImmutable::setTestNow($instant);
    };

    $this->editUrl = route(
        'backend.stamp-copies.edit',
        $this->stampCopy
    );

    $this->storeUrl = route(
        'backend.stamp-copies.valuations.store',
        $this->stampCopy
    );

    $this->createValuation = function (
        string $date = '2025-01-15'
    ): StampCopyValuation {
        return StampCopyValuation::create([
            'stamp_copy_id' => $this->stampCopy->id,
            'valuation_date' => $date,
            'value' => 25.50,
            'currency' => 'EUR',
            'source' => 'Historische testwaardering',
        ]);
    };

    $this->pickerStates = function (
        string $html,
        string $field
    ): array {
        $document = new DOMDocument;

        $previous = libxml_use_internal_errors(true);

        try {
            $document->loadHTML(
                $html,
                LIBXML_NONET
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $xpath = new DOMXPath($document);

        $inputs = $xpath->query(
            '//input[@type="hidden" and @name="'.$field.'"]'
        );

        $states = [];

        foreach ($inputs as $input) {
            $component = $xpath->query(
                'ancestor::*[@x-data][1]',
                $input
            )->item(0);

            if ($component instanceof DOMElement) {
                $state = $component->getAttribute('x-data');

                $states[] = preg_replace(
                    '/\bselectedDate:[ \t]+/',
                    'selectedDate: ',
                    $state
                ) ?? $state;
            }
        }

        return $states;
    };
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

test('de standaardwaarderingsdatum gebruikt de persoonlijke lokale kalenderdatum', function (
    string $timezone,
    string $utc,
    string $expectedDate
) {
    ($this->setTimezone)($timezone);

    ($this->freezeUtc)($utc);

    $response = $this->get($this->editUrl);

    $response->assertOk();

    $states = ($this->pickerStates)(
        $response->getContent(),
        'valuation_date'
    );

    expect($states)->toHaveCount(1);

    expect($states[0])
        ->toContain(
            'selectedDate: '.Js::from($expectedDate)->toHtml()
        )
        ->toContain(
            'currentMonth: '
            .((int) substr($expectedDate, 5, 2) - 1)
            .','
        )
        ->toContain(
            'currentYear: '
            .((int) substr($expectedDate, 0, 4))
            .','
        );

    $this->assertDatabaseCount('stamp_copy_valuations', 0);
})->with('personal calendar timezones');

test('een bestaande waarderingsdatum wordt niet geconverteerd bij paginaweergave', function (
    string $timezone
) {
    ($this->setTimezone)($timezone);

    $valuation = ($this->createValuation)('2025-01-15');

    ($this->freezeUtc)('2026-12-31 23:30:00');

    $originalAttributes = $valuation->fresh()->getAttributes();

    $response = $this->get($this->editUrl);

    $response->assertOk();

    $states = ($this->pickerStates)(
        $response->getContent(),
        'valuation_date'
    );

    expect($states)->toHaveCount(2);

    expect(implode("\n", $states))
        ->toContain(
            'selectedDate: '.Js::from('2025-01-15')->toHtml()
        );

    expect($valuation->fresh()->getAttributes())
        ->toBe($originalAttributes);
})->with([
    'Europe/Amsterdam',
    'America/New_York',
    'Asia/Tokyo',
    'Pacific/Kiritimati',
    'Pacific/Honolulu',
    'UTC',
]);

test('de bestaande aankoopdatum blijft ongewijzigd in iedere persoonlijke tijdzone', function (
    string $timezone
) {
    ($this->setTimezone)($timezone);

    ($this->freezeUtc)('2026-12-31 23:30:00');

    $response = $this->get($this->editUrl);

    $response->assertOk();

    $states = ($this->pickerStates)(
        $response->getContent(),
        'acquisition_date'
    );

    expect($states)->toHaveCount(1);

    expect($states[0])
        ->toContain(
            'selectedDate: '.Js::from('2024-02-29')->toHtml()
        );

    expect(
        $this->stampCopy->fresh()->acquisition_date->format('Y-m-d')
    )->toBe('2024-02-29');
})->with([
    'Europe/Amsterdam',
    'America/New_York',
    'Asia/Tokyo',
    'Pacific/Kiritimati',
    'Pacific/Honolulu',
    'UTC',
]);

test('een gewijzigde persoonlijke tijdzone verandert de standaardwaarderingsdatum', function () {
    ($this->freezeUtc)('2026-12-31 23:30:00');

    ($this->setTimezone)('Europe/Amsterdam');

    $firstResponse = $this->get($this->editUrl);

    $firstResponse->assertOk();

    $firstStates = ($this->pickerStates)(
        $firstResponse->getContent(),
        'valuation_date'
    );

    ($this->setTimezone)('America/New_York');

    $secondResponse = $this->get($this->editUrl);

    $secondResponse->assertOk();

    $secondStates = ($this->pickerStates)(
        $secondResponse->getContent(),
        'valuation_date'
    );

    expect($firstStates)->toHaveCount(1)
        ->and($secondStates)->toHaveCount(1);

    expect($firstStates[0])
        ->toContain(
            'selectedDate: '.Js::from('2027-01-01')->toHtml()
        )
        ->and($secondStates[0])
        ->toContain(
            'selectedDate: '.Js::from('2026-12-31')->toHtml()
        );
});

test('een ingevoerde waarderingsdatum blijft behouden na een validatiefout', function () {
    ($this->setTimezone)('Asia/Tokyo');

    ($this->freezeUtc)('2026-12-31 18:00:00');

    $response = $this
        ->from($this->editUrl)
        ->post($this->storeUrl, [
            'valuation_date' => '2020-05-15',
            'value' => -10,
            'currency' => 'EUR',
        ]);

    $response
        ->assertRedirect($this->editUrl)
        ->assertSessionHasErrors(['value'])
        ->assertSessionHasInput(
            'valuation_date',
            '2020-05-15'
        );

    $editResponse = $this->get($this->editUrl);

    $editResponse->assertOk();

    $states = ($this->pickerStates)(
        $editResponse->getContent(),
        'valuation_date'
    );

    expect($states)->toHaveCount(1);

    expect($states[0])
        ->toContain(
            'selectedDate: '.Js::from('2020-05-15')->toHtml()
        )
        ->not->toContain(
            'selectedDate: '.Js::from('2027-01-01')->toHtml()
        );

    $this->assertDatabaseCount('stamp_copy_valuations', 0);
});

test('een gewiste verplichte waarderingsdatum wordt niet stilzwijgend opnieuw ingevuld', function () {
    ($this->setTimezone)('Europe/Amsterdam');

    ($this->freezeUtc)('2026-12-31 23:30:00');

    $response = $this
        ->from($this->editUrl)
        ->post($this->storeUrl, [
            'valuation_date' => '',
            'value' => 25.50,
            'currency' => 'EUR',
        ]);

    $response
        ->assertRedirect($this->editUrl)
        ->assertSessionHasErrors(['valuation_date']);

    $editResponse = $this->get($this->editUrl);

    $editResponse->assertOk();

    $states = ($this->pickerStates)(
        $editResponse->getContent(),
        'valuation_date'
    );

    expect($states)->toHaveCount(1);

    expect($states[0])
        ->toContain('selectedDate: null')
        ->not->toContain(
            'selectedDate: '.Js::from('2027-01-01')->toHtml()
        );

    $this->assertDatabaseCount('stamp_copy_valuations', 0);
});

test('een persoonlijke waarderingsdatum wordt zonder tijdzoneverschuiving opgeslagen', function (
    string $timezone,
    string $date
) {
    ($this->setTimezone)($timezone);

    ($this->freezeUtc)('2026-12-31 23:30:00');

    $response = $this->post($this->storeUrl, [
        'valuation_date' => $date,
        'value' => 25.50,
        'currency' => 'EUR',
        'source' => 'Tijdzonetest',
    ]);

    $response
        ->assertRedirect(
            route(
                'backend.stamp-copies.show',
                $this->stampCopy
            )
        )
        ->assertSessionHasNoErrors();

    $valuation = $this->stampCopy->valuations()->sole();

    expect($valuation->valuation_date->format('Y-m-d'))
        ->toBe($date);

    $this->assertDatabaseHas('stamp_copy_valuations', [
        'id' => $valuation->id,
        'valuation_date' => $date.' 00:00:00',
    ]);

    $log = PersonalCollectionChangeLog::sole();

    expect($log->new_values['valuation_date'])
        ->toBe($date);
})->with([
    'Amsterdam' => [
        'Europe/Amsterdam',
        '2027-01-01',
    ],
    'New York' => [
        'America/New_York',
        '2026-12-31',
    ],
    'Tokyo' => [
        'Asia/Tokyo',
        '2027-01-01',
    ],
    'Kiritimati' => [
        'Pacific/Kiritimati',
        '2027-01-01',
    ],
    'Honolulu' => [
        'Pacific/Honolulu',
        '2026-12-31',
    ],
    'historische waarderingsdatum' => [
        'Asia/Tokyo',
        '1950-06-15',
    ],
    'schrikkeldatum' => [
        'America/New_York',
        '2024-02-29',
    ],
]);

test('een gewijzigde waarderingsdatum wordt zonder tijdzoneverschuiving opgeslagen', function (
    string $timezone
) {
    ($this->setTimezone)($timezone);

    $valuation = ($this->createValuation)('2026-12-31');

    ($this->freezeUtc)('2026-12-31 23:30:00');

    $response = $this->put(
        route('backend.stamp-copies.valuations.update', [
            $this->stampCopy,
            $valuation,
        ]),
        [
            'valuation_date' => '2027-01-01',
            'value' => 25.50,
            'currency' => 'EUR',
            'source' => 'Historische testwaardering',
        ]
    );

    $response->assertSessionHasNoErrors();

    expect(
        $valuation->fresh()->valuation_date->format('Y-m-d')
    )->toBe('2027-01-01');

    $this->assertDatabaseHas('stamp_copy_valuations', [
        'id' => $valuation->id,
        'valuation_date' => '2027-01-01 00:00:00',
    ]);

    $log = PersonalCollectionChangeLog::sole();

    expect($log->old_values['valuation_date'])
        ->toBe('2026-12-31')
        ->and($log->new_values['valuation_date'])
        ->toBe('2027-01-01');
})->with([
    'Europe/Amsterdam',
    'America/New_York',
    'Asia/Tokyo',
    'Pacific/Kiritimati',
    'Pacific/Honolulu',
]);

test('paginaweergave verandert geen opgeslagen datumwaarden of geschiedenisgegevens', function () {
    ($this->setTimezone)('Pacific/Kiritimati');

    $valuation = ($this->createValuation)('2025-01-15');

    $originalUser = $this->owner->fresh()->getAttributes();
    $originalStamp = $this->stamp->fresh()->getAttributes();
    $originalCopy = $this->stampCopy->fresh()->getAttributes();
    $originalValuation = $valuation->fresh()->getAttributes();

    ($this->freezeUtc)('2026-12-31 12:00:00');

    $this->get($this->editUrl)->assertOk();

    expect($this->owner->fresh()->getAttributes())
        ->toBe($originalUser)
        ->and($this->stamp->fresh()->getAttributes())
        ->toBe($originalStamp)
        ->and($this->stampCopy->fresh()->getAttributes())
        ->toBe($originalCopy)
        ->and($valuation->fresh()->getAttributes())
        ->toBe($originalValuation);

    $this->assertDatabaseCount('stamp_copy_valuations', 1);
    $this->assertDatabaseCount('personal_collection_change_batches', 0);
    $this->assertDatabaseCount('personal_collection_change_logs', 0);
});

test('de persoonlijke waarderingsdatum wijzigt de globale applicatietijdzone niet', function () {
    ($this->setTimezone)('Asia/Tokyo');

    ($this->freezeUtc)('2026-12-31 18:00:00');

    $originalPhpTimezone = date_default_timezone_get();
    $originalAppTimezone = config('app.timezone');

    $this->get($this->editUrl)->assertOk();

    expect(date_default_timezone_get())
        ->toBe($originalPhpTimezone)
        ->and(config('app.timezone'))
        ->toBe($originalAppTimezone)
        ->toBe('UTC');
});
