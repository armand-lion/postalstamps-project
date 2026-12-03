<?php

use App\Data\TimestampCorrection\TimestampInventoryItem;
use InvalidArgumentException;

test('een geldige timestampinventarisatie wordt aangemaakt', function () {
    $timestamp = strtotime('2026-11-26 12:00:00 UTC');

    $item = new TimestampInventoryItem(
        connectionName: 'mariadb',
        databaseName: 'postzegels',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'updated_at',
        originalUtc: '2026-11-26 12:00:00',
        originalUnixTimestamp: $timestamp,
    );

    expect($item->tableName)->toBe('stamps')
        ->and($item->originalUnixTimestamp)->toBe($timestamp);
});

test('samengestelde recordsleutels worden geaccepteerd', function () {
    $item = new TimestampInventoryItem(
        'mariadb',
        'postzegels',
        'stamp_translations',
        ['stamp_id' => '1', 'locale' => 'nl'],
        'updated_at',
        null,
        null,
    );

    expect($item->recordKey)->toHaveCount(2);
});

test('lege timestampwaarden worden geaccepteerd', function () {
    $item = new TimestampInventoryItem(
        'mariadb',
        'postzegels',
        'stamps',
        ['id' => '1'],
        'created_at',
        null,
        null,
    );

    expect($item->originalUtc)->toBeNull()
        ->and($item->originalUnixTimestamp)->toBeNull();
});

test('lege identificatiegegevens worden geweigerd', function () {
    expect(fn () => new TimestampInventoryItem(
        '', 'postzegels', 'stamps', ['id' => '1'],
        'updated_at', null, null
    ))->toThrow(InvalidArgumentException::class);
});

test('een lege recordsleutel wordt geweigerd', function () {
    expect(fn () => new TimestampInventoryItem(
        'mariadb', 'postzegels', 'stamps', [],
        'updated_at', null, null
    ))->toThrow(InvalidArgumentException::class);
});

test('een onvolledige timestampcombinatie wordt geweigerd', function () {
    expect(fn () => new TimestampInventoryItem(
        'mariadb', 'postzegels', 'stamps', ['id' => '1'],
        'updated_at', '2026-11-26 12:00:00', null
    ))->toThrow(InvalidArgumentException::class);
});

test('een ongeldig UTC-datumformaat wordt geweigerd', function () {
    expect(fn () => new TimestampInventoryItem(
        'mariadb', 'postzegels', 'stamps', ['id' => '1'],
        'updated_at', '26-11-2026', 1795694400
    ))->toThrow(InvalidArgumentException::class);
});

test('een afwijkende Unix-timestamp wordt geweigerd', function () {
    expect(fn () => new TimestampInventoryItem(
        'mariadb', 'postzegels', 'stamps', ['id' => '1'],
        'updated_at', '2026-11-26 12:00:00', 0
    ))->toThrow(InvalidArgumentException::class);
});
