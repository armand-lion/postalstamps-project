<?php

use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Js;
use Illuminate\View\ViewException;

beforeEach(function () {
    $this->renderPicker = function (
        ?string $value = null,
        ?string $livewireModel = null
    ): string {
        request()->setLaravelSession(
            app('session')->driver()
        );

        $html = Blade::render(
            '<x-forms.date-picker
                name="issue_date"
                label="Uitgiftedatum"
                :value="$value"
                :livewire-model="$livewireModel"
            />',
            [
                'value' => $value,
                'livewireModel' => $livewireModel,
            ]
        );

        return preg_replace(
            '/\bselectedDate:[ \t]+/',
            'selectedDate: ',
            $html
        ) ?? $html;
    };

    $this->freezeUtc = function (string $utc): void {
        $instant = CarbonImmutable::parse($utc, 'UTC');

        Carbon::setTestNow($instant);
        CarbonImmutable::setTestNow($instant);
    };

    $this->createTimezoneUser = function (string $timezone): User {
        $user = User::factory()->create();

        $user->timezone = $timezone;
        $user->save();

        return $user;
    };
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

test('de datepicker initialiseert de kalender vanuit de persoonlijke tijdzone', function (
    string $timezone,
    string $utc,
    string $expectedDate
) {
    $user = ($this->createTimezoneUser)($timezone);

    $this->actingAs($user);

    ($this->freezeUtc)($utc);

    $expectedYear = (int) substr($expectedDate, 0, 4);
    $expectedMonth = (int) substr($expectedDate, 5, 2) - 1;

    $html = ($this->renderPicker)();

    expect($html)
        ->toContain('currentMonth: '.$expectedMonth.',')
        ->toContain('currentYear: '.$expectedYear.',')
        ->toContain('selectedDate: null')
        ->not->toContain('currentMonth: new Date().getMonth()')
        ->not->toContain('currentYear: new Date().getFullYear()');
})->with('personal calendar timezones');

test('de datepicker behoudt bestaande datumwaarden zonder tijdzoneconversie', function (
    string $timezone,
    string $date
) {
    $this->actingAs(
        ($this->createTimezoneUser)($timezone)
    );

    ($this->freezeUtc)('2026-12-31 23:30:00');

    $html = ($this->renderPicker)($date);

    expect($html)
        ->toContain(
            'selectedDate: '.Js::from($date)->toHtml()
        )
        ->toContain("this.selectedDate.split('-')")
        ->toContain('this.currentYear = year;')
        ->toContain('this.currentMonth = month - 1;');
})->with([
    'historische uitgiftedatum Amsterdam' => [
        'Europe/Amsterdam',
        '1840-05-06',
    ],
    'historische uitgiftedatum New York' => [
        'America/New_York',
        '1840-05-06',
    ],
    'historische uitgiftedatum Tokyo' => [
        'Asia/Tokyo',
        '1840-05-06',
    ],
    'schrikkeldatum' => [
        'Pacific/Kiritimati',
        '2024-02-29',
    ],
    'eerste dag kalenderjaar' => [
        'Pacific/Honolulu',
        '2026-01-01',
    ],
    'laatste dag kalenderjaar' => [
        'Asia/Tokyo',
        '2026-12-31',
    ],
    'toekomstige publicatiedatum' => [
        'Europe/Amsterdam',
        '2030-01-01',
    ],
]);

test('de datepicker behoudt een eerder ingevoerde datum na een validatiefout', function () {
    $this->actingAs(
        ($this->createTimezoneUser)('Asia/Tokyo')
    );

    ($this->freezeUtc)('2026-12-31 23:30:00');

    $this->withSession([
        '_old_input' => [
            'issue_date' => '1950-06-15',
        ],
    ]);

    $html = ($this->renderPicker)('2000-01-01');

    expect($html)
        ->toContain(
            'selectedDate: '.Js::from('1950-06-15')->toHtml()
        )
        ->not->toContain(
            'selectedDate: '.Js::from('2000-01-01')->toHtml()
        )
        ->toContain('currentMonth: 0,')
        ->toContain('currentYear: 2027,');
});

test('de datepicker behoudt een expliciet gewiste datum na een validatiefout', function (
    mixed $emptyValue
) {
    $this->actingAs(
        ($this->createTimezoneUser)('Europe/Amsterdam')
    );

    ($this->freezeUtc)('2026-12-31 23:30:00');

    $this->withSession([
        '_old_input' => [
            'issue_date' => $emptyValue,
        ],
    ]);

    $html = ($this->renderPicker)('1950-06-15');

    expect($html)
        ->toContain(
            'selectedDate: '.Js::from($emptyValue)->toHtml()
        )
        ->not->toContain(
            'selectedDate: '.Js::from('1950-06-15')->toHtml()
        )
        ->toContain('currentMonth: 0,')
        ->toContain('currentYear: 2027,');
})->with([
    'lege tekenreeks' => [''],
    'null' => [null],
]);

test('de datepicker ondersteunt een lege geselecteerde datum', function () {
    $this->actingAs(
        ($this->createTimezoneUser)('America/New_York')
    );

    ($this->freezeUtc)('2027-01-01 02:00:00');

    $html = ($this->renderPicker)('');

    expect($html)
        ->toContain(
            'selectedDate: '.Js::from('')->toHtml()
        )
        ->toContain('currentMonth: 11,')
        ->toContain('currentYear: 2026,');
});

test('de datepicker behoudt de bestaande Livewire koppeling', function () {
    $this->actingAs(
        ($this->createTimezoneUser)('Asia/Tokyo')
    );

    ($this->freezeUtc)('2026-12-31 18:00:00');

    $html = ($this->renderPicker)(
        '1950-06-15',
        'publication_date'
    );

    expect($html)
        ->toContain(
            '$wire.entangle('
            .Js::from('publication_date')->toHtml()
            .')'
        )
        ->toContain('currentMonth: 0,')
        ->toContain('currentYear: 2027,')
        ->toContain('this.currentYear = year;')
        ->toContain('this.currentMonth = month - 1;');
});

test('de datepicker gebruikt zonder ingelogde gebruiker UTC', function () {
    ($this->freezeUtc)('2026-12-31 23:30:00');

    $html = ($this->renderPicker)();

    expect($html)
        ->toContain('currentMonth: 11,')
        ->toContain('currentYear: 2026,')
        ->toContain('selectedDate: null');
});

test('de datepicker gebruikt de persoonlijke tijdzone van iedere afzonderlijke gebruiker', function () {
    $amsterdam = ($this->createTimezoneUser)(
        'Europe/Amsterdam'
    );

    $newYork = ($this->createTimezoneUser)(
        'America/New_York'
    );

    ($this->freezeUtc)('2026-12-31 23:30:00');

    $this->actingAs($amsterdam);

    $amsterdamHtml = ($this->renderPicker)();

    $this->actingAs($newYork);

    $newYorkHtml = ($this->renderPicker)();

    $this->actingAs($amsterdam);

    $repeatedHtml = ($this->renderPicker)();

    expect($amsterdamHtml)
        ->toContain('currentMonth: 0,')
        ->toContain('currentYear: 2027,')
        ->and($newYorkHtml)
        ->toContain('currentMonth: 11,')
        ->toContain('currentYear: 2026,')
        ->and($repeatedHtml)
        ->toContain('currentMonth: 0,')
        ->toContain('currentYear: 2027,');
});

test('de datepicker past een gewijzigde persoonlijke tijdzone onmiddellijk toe', function () {
    $user = ($this->createTimezoneUser)(
        'Europe/Amsterdam'
    );

    $this->actingAs($user);

    ($this->freezeUtc)('2026-12-31 23:30:00');

    $originalHtml = ($this->renderPicker)();

    $user->timezone = 'America/New_York';
    $user->save();

    $updatedHtml = ($this->renderPicker)();

    expect($originalHtml)
        ->toContain('currentMonth: 0,')
        ->toContain('currentYear: 2027,')
        ->and($updatedHtml)
        ->toContain('currentMonth: 11,')
        ->toContain('currentYear: 2026,');
});

test('de datepicker weigert een ongeldige persoonlijke tijdzone', function () {
    $user = User::factory()->create();

    $user->timezone = 'Europe/Onbekend';

    $this->actingAs($user);

    expect(fn () => ($this->renderPicker)())
        ->toThrow(
            ViewException::class,
            'Ongeldige IANA-tijdzone'
        );
});

test('de datepicker wijzigt de globale applicatietijdzone niet', function () {
    $this->actingAs(
        ($this->createTimezoneUser)('Pacific/Kiritimati')
    );

    ($this->freezeUtc)('2026-12-31 12:00:00');

    $originalPhpTimezone = date_default_timezone_get();
    $originalAppTimezone = config('app.timezone');

    ($this->renderPicker)();

    expect(date_default_timezone_get())
        ->toBe($originalPhpTimezone)
        ->and(config('app.timezone'))
        ->toBe($originalAppTimezone);
});

test('de datepicker wijzigt de opgeslagen gebruikersgegevens niet', function () {
    $user = ($this->createTimezoneUser)('Asia/Tokyo');

    $this->actingAs($user);

    $originalAttributes = $user->fresh()->getAttributes();

    ($this->freezeUtc)('2026-12-31 18:00:00');

    ($this->renderPicker)('1950-06-15');

    expect($user->fresh()->getAttributes())
        ->toBe($originalAttributes);
});

test('de datepicker behoudt de bestaande datumselectie en kalenderberekeningen', function () {
    $this->actingAs(User::factory()->create());

    $html = ($this->renderPicker)('2024-02-29');

    expect($html)
        ->toContain('minYear: 1840')
        ->toContain('maxYear: 2200')
        ->toContain('get firstDayOffset()')
        ->toContain('get daysInMonth()')
        ->toContain('get calendarDays()')
        ->toContain('selectDate(day)')
        ->toContain('isSelected(day)')
        ->toContain('this.selectedDate = `${year}-${month}-${selectedDay}`;')
        ->toContain('name="issue_date"')
        ->toContain('x-model="selectedDate"')
        ->toContain('readonly')
        ->toContain("selectedDate = ''; open = false");
});

test('de kalenderpopup bevat geen overbodig aanhalingsteken', function () {
    $this->actingAs(User::factory()->create());

    $html = ($this->renderPicker)();

    expect($html)
        ->toContain('shadow-xl">')
        ->not->toContain('shadow-xl"">');
});
