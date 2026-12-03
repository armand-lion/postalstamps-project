<?php

use App\Services\TimestampInventoryService;

test('geldige primaire sleutels worden exact genormaliseerd', function () {
    $service = new TimestampInventoryService;

    $cases = [
        [1, '1'],
        ['000125', '125'],
        ['9223372036854775807', '9223372036854775807'],
        ['9223372036854775808', '9223372036854775808'],
        ['18446744073709551614', '18446744073709551614'],
        ['18446744073709551615', '18446744073709551615'],
    ];

    foreach ($cases as [$input, $expected]) {
        $record = (object) ['id' => $input];

        expect($service->extractRecordKey('stamps', $record))
            ->toBe(['id' => $expected]);
    }
});

test('ongeldige primaire sleutels worden geweigerd', function ($value) {
    $service = new TimestampInventoryService;

    expect(fn () => $service->extractRecordKey(
        'stamps',
        (object) ['id' => $value]
    ))->toThrow(RuntimeException::class);
})->with([
    [0],
    [-1],
    [''],
    ['0000'],
    ['abc'],
    ['12.5'],
    ['12 34'],
    ['+125'],
    ['18446744073709551616'],
    [null],
    [true],
    [12.5],
]);
