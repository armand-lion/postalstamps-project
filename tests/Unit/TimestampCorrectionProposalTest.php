<?php

use App\Data\TimestampCorrection\TimestampCorrectionProposal;
use App\Data\TimestampCorrection\TimestampInventoryItem;
use App\Enums\TimestampCorrectionClassification;

test('een geldig correctievoorstel wordt geaccepteerd', function () {
    $inventoryItem = new TimestampInventoryItem(
        connectionName: 'mysql',
        databaseName: 'postzegels',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: '2026-01-15 12:00:00',
        originalUnixTimestamp: strtotime('2026-01-15 12:00:00 UTC'),
    );

    $proposal = new TimestampCorrectionProposal(
        inventoryItem: $inventoryItem,
        classification: TimestampCorrectionClassification::CorrectionRequired,
        sourceTimezone: 'Europe/Amsterdam',
        historicalLocalTime: '2026-01-15 13:00:00',
        historicalOffsetSeconds: 3600,
        proposedUtc: '2026-01-15 13:00:00',
        proposedUnixTimestamp: strtotime('2026-01-15 13:00:00 UTC'),
        differenceSeconds: 3600,
        isAmbiguous: false,
        reason: 'Gesimuleerd doorslaggevend bewijs.',
        evidence: ['schema_version' => 1],
    );

    expect($proposal->inventoryItem)->toBe($inventoryItem)
        ->and($proposal->classification)
        ->toBe(TimestampCorrectionClassification::CorrectionRequired)
        ->and($proposal->sourceTimezone)->toBe('Europe/Amsterdam')
        ->and($proposal->historicalLocalTime)->toBe('2026-01-15 13:00:00')
        ->and($proposal->historicalOffsetSeconds)->toBe(3600)
        ->and($proposal->proposedUtc)->toBe('2026-01-15 13:00:00')
        ->and($proposal->proposedUnixTimestamp)
        ->toBe(strtotime('2026-01-15 13:00:00 UTC'))
        ->and($proposal->differenceSeconds)->toBe(3600)
        ->and($proposal->isAmbiguous)->toBeFalse()
        ->and($proposal->reason)->toBe('Gesimuleerd doorslaggevend bewijs.')
        ->and($proposal->evidence)->toBe(['schema_version' => 1]);
});

test('een geldige classificatie zonder correctievelden wordt geaccepteerd', function (
    TimestampCorrectionClassification $classification,
    bool $isAmbiguous
) {
    $inventoryItem = new TimestampInventoryItem(
        connectionName: 'mysql',
        databaseName: 'postzegels',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: '2026-10-25 01:30:00',
        originalUnixTimestamp: strtotime('2026-10-25 01:30:00 UTC'),
    );

    $proposal = new TimestampCorrectionProposal(
        inventoryItem: $inventoryItem,
        classification: $classification,
        sourceTimezone: 'Europe/Amsterdam',
        historicalLocalTime: '2026-10-25 02:30:00',
        historicalOffsetSeconds: 3600,
        proposedUtc: null,
        proposedUnixTimestamp: null,
        differenceSeconds: null,
        isAmbiguous: $isAmbiguous,
        reason: 'Gesimuleerde classificatie.',
        evidence: ['schema_version' => 1],
    );

    expect($proposal->classification)->toBe($classification)
        ->and($proposal->proposedUtc)->toBeNull()
        ->and($proposal->proposedUnixTimestamp)->toBeNull()
        ->and($proposal->differenceSeconds)->toBeNull()
        ->and($proposal->isAmbiguous)->toBe($isAmbiguous);
})->with([
    'Reeds correct' => [TimestampCorrectionClassification::AlreadyCorrect, false],
    'Onzeker' => [TimestampCorrectionClassification::Uncertain, false],
    'Dubbelzinnig' => [TimestampCorrectionClassification::Ambiguous, true],
]);

test('een lege timestamp krijgt een geldig leeg classificatievoorstel', function () {
    $inventoryItem = new TimestampInventoryItem(
        connectionName: 'mysql',
        databaseName: 'postzegels',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: null,
        originalUnixTimestamp: null,
    );

    $proposal = new TimestampCorrectionProposal(
        inventoryItem: $inventoryItem,
        classification: TimestampCorrectionClassification::Empty,
        sourceTimezone: null,
        historicalLocalTime: null,
        historicalOffsetSeconds: null,
        proposedUtc: null,
        proposedUnixTimestamp: null,
        differenceSeconds: null,
        isAmbiguous: false,
        reason: 'De oorspronkelijke timestamp is leeg.',
        evidence: ['schema_version' => 1],
    );

    expect($proposal->classification)
        ->toBe(TimestampCorrectionClassification::Empty)
        ->and($proposal->sourceTimezone)->toBeNull()
        ->and($proposal->historicalLocalTime)->toBeNull()
        ->and($proposal->historicalOffsetSeconds)->toBeNull()
        ->and($proposal->proposedUtc)->toBeNull()
        ->and($proposal->proposedUnixTimestamp)->toBeNull()
        ->and($proposal->differenceSeconds)->toBeNull()
        ->and($proposal->isAmbiguous)->toBeFalse();
});

test('een classificatievoorstel zonder motivatie of bewijsstructuur wordt geweigerd', function (
    string $reason,
    array $evidence,
    string $expectedMessage
) {
    $inventoryItem = new TimestampInventoryItem(
        connectionName: 'mysql',
        databaseName: 'postzegels',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: '2026-01-15 12:00:00',
        originalUnixTimestamp: strtotime('2026-01-15 12:00:00 UTC'),
    );

    expect(fn () => new TimestampCorrectionProposal(
        inventoryItem: $inventoryItem,
        classification: TimestampCorrectionClassification::Uncertain,
        sourceTimezone: null,
        historicalLocalTime: null,
        historicalOffsetSeconds: null,
        proposedUtc: null,
        proposedUnixTimestamp: null,
        differenceSeconds: null,
        isAmbiguous: false,
        reason: $reason,
        evidence: $evidence,
    ))->toThrow(InvalidArgumentException::class, $expectedMessage);
})->with([
    'Lege motivatie' => [
        '',
        ['schema_version' => 1],
        'De motivatie van de timestampclassificatie mag niet leeg zijn.',
    ],
    'Motivatie met uitsluitend spaties' => [
        '   ',
        ['schema_version' => 1],
        'De motivatie van de timestampclassificatie mag niet leeg zijn.',
    ],
    'Lege bewijsstructuur' => [
        'Onvoldoende historisch bewijs.',
        [],
        'De bewijsstructuur mag niet leeg zijn.',
    ],
]);

test('een noodzakelijk correctievoorstel met ontbrekende correctievelden wordt geweigerd', function (
    ?string $proposedUtc,
    ?int $proposedUnixTimestamp,
    ?int $differenceSeconds
) {
    $inventoryItem = new TimestampInventoryItem(
        connectionName: 'mysql',
        databaseName: 'postzegels',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: '2026-01-15 12:00:00',
        originalUnixTimestamp: strtotime('2026-01-15 12:00:00 UTC'),
    );

    expect(fn () => new TimestampCorrectionProposal(
        inventoryItem: $inventoryItem,
        classification: TimestampCorrectionClassification::CorrectionRequired,
        sourceTimezone: 'Europe/Amsterdam',
        historicalLocalTime: '2026-01-15 13:00:00',
        historicalOffsetSeconds: 3600,
        proposedUtc: $proposedUtc,
        proposedUnixTimestamp: $proposedUnixTimestamp,
        differenceSeconds: $differenceSeconds,
        isAmbiguous: false,
        reason: 'Gesimuleerd doorslaggevend bewijs.',
        evidence: ['schema_version' => 1],
    ))->toThrow(
        InvalidArgumentException::class,
        'Een noodzakelijke correctie vereist alle correctievelden.'
    );
})->with([
    'Ontbrekende UTC-tijd' => [
        null,
        strtotime('2026-01-15 13:00:00 UTC'),
        3600,
    ],
    'Ontbrekende Unix-timestamp' => [
        '2026-01-15 13:00:00',
        null,
        3600,
    ],
    'Ontbrekend tijdsverschil' => [
        '2026-01-15 13:00:00',
        strtotime('2026-01-15 13:00:00 UTC'),
        null,
    ],
    'Alle correctievelden ontbreken' => [
        null,
        null,
        null,
    ],
]);

test('correctievelden bij een andere classificatie worden geweigerd', function (
    TimestampCorrectionClassification $classification,
    bool $isAmbiguous
) {
    $inventoryItem = new TimestampInventoryItem(
        connectionName: 'mysql',
        databaseName: 'postzegels',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: '2026-01-15 12:00:00',
        originalUnixTimestamp: strtotime('2026-01-15 12:00:00 UTC'),
    );

    expect(fn () => new TimestampCorrectionProposal(
        inventoryItem: $inventoryItem,
        classification: $classification,
        sourceTimezone: 'Europe/Amsterdam',
        historicalLocalTime: '2026-01-15 13:00:00',
        historicalOffsetSeconds: 3600,
        proposedUtc: '2026-01-15 13:00:00',
        proposedUnixTimestamp: strtotime('2026-01-15 13:00:00 UTC'),
        differenceSeconds: 3600,
        isAmbiguous: $isAmbiguous,
        reason: 'Gesimuleerde classificatie.',
        evidence: ['schema_version' => 1],
    ))->toThrow(
        InvalidArgumentException::class,
        'Alleen een noodzakelijke correctie mag ingevulde correctievelden bevatten.'
    );
})->with([
    'Reeds correct' => [TimestampCorrectionClassification::AlreadyCorrect, false],
    'Onzeker' => [TimestampCorrectionClassification::Uncertain, false],
    'Dubbelzinnig' => [TimestampCorrectionClassification::Ambiguous, true],
]);

test('een correctievoorstel met ongeldige tijdwaarden wordt geweigerd', function (
    string $proposedUtc,
    int $proposedUnixTimestamp
) {
    $inventoryItem = new TimestampInventoryItem(
        connectionName: 'mysql',
        databaseName: 'postzegels',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: '2026-01-15 12:00:00',
        originalUnixTimestamp: strtotime('2026-01-15 12:00:00 UTC'),
    );

    expect(fn () => new TimestampCorrectionProposal(
        inventoryItem: $inventoryItem,
        classification: TimestampCorrectionClassification::CorrectionRequired,
        sourceTimezone: 'Europe/Amsterdam',
        historicalLocalTime: '2026-01-15 13:00:00',
        historicalOffsetSeconds: 3600,
        proposedUtc: $proposedUtc,
        proposedUnixTimestamp: $proposedUnixTimestamp,
        differenceSeconds: 3600,
        isAmbiguous: false,
        reason: 'Gesimuleerd correctievoorstel.',
        evidence: ['schema_version' => 1],
    ))->toThrow(
        InvalidArgumentException::class,
        'De voorgestelde UTC-tijd en Unix-timestamp komen niet overeen.'
    );
})->with([
    'Ongeldige datum' => [
        '2026-02-30 13:00:00',
        strtotime('2026-01-15 13:00:00 UTC'),
    ],
    'Ongeldig datumformaat' => [
        '15-01-2026 13:00:00',
        strtotime('2026-01-15 13:00:00 UTC'),
    ],
    'Afwijkende Unix-timestamp' => [
        '2026-01-15 13:00:00',
        strtotime('2026-01-15 14:00:00 UTC'),
    ],
]);

test('een correctievoorstel met een ongeldig tijdsverschil wordt geweigerd', function (
    string $proposedUtc,
    int $differenceSeconds
) {
    $inventoryItem = new TimestampInventoryItem(
        connectionName: 'mysql',
        databaseName: 'postzegels',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: '2026-01-15 12:00:00',
        originalUnixTimestamp: strtotime('2026-01-15 12:00:00 UTC'),
    );

    expect(fn () => new TimestampCorrectionProposal(
        inventoryItem: $inventoryItem,
        classification: TimestampCorrectionClassification::CorrectionRequired,
        sourceTimezone: null,
        historicalLocalTime: null,
        historicalOffsetSeconds: null,
        proposedUtc: $proposedUtc,
        proposedUnixTimestamp: strtotime($proposedUtc.' UTC'),
        differenceSeconds: $differenceSeconds,
        isAmbiguous: false,
        reason: 'Gesimuleerd correctievoorstel.',
        evidence: ['schema_version' => 1],
    ))->toThrow(
        InvalidArgumentException::class,
        'Het voorgestelde tijdsverschil is ongeldig.'
    );
})->with([
    'Geen daadwerkelijk tijdsverschil' => ['2026-01-15 12:00:00', 0],
    'Onjuist positief tijdsverschil' => ['2026-01-15 13:00:00', 7200],
    'Onjuist negatief tijdsverschil' => ['2026-01-15 13:00:00', -3600],
    'Onterecht tijdsverschil van nul' => ['2026-01-15 13:00:00', 0],
]);

test('een inconsistente dubbelzinnigheidsindicator wordt geweigerd', function (
    TimestampCorrectionClassification $classification,
    bool $isAmbiguous
) {
    $inventoryItem = new TimestampInventoryItem(
        connectionName: 'mysql',
        databaseName: 'postzegels',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: '2026-10-25 01:30:00',
        originalUnixTimestamp: strtotime('2026-10-25 01:30:00 UTC'),
    );

    expect(fn () => new TimestampCorrectionProposal(
        inventoryItem: $inventoryItem,
        classification: $classification,
        sourceTimezone: 'Europe/Amsterdam',
        historicalLocalTime: '2026-10-25 02:30:00',
        historicalOffsetSeconds: 3600,
        proposedUtc: null,
        proposedUnixTimestamp: null,
        differenceSeconds: null,
        isAmbiguous: $isAmbiguous,
        reason: 'Gesimuleerde classificatie.',
        evidence: ['schema_version' => 1],
    ))->toThrow(
        InvalidArgumentException::class,
        'De dubbelzinnigheidsindicator komt niet overeen met de classificatie.'
    );
})->with([
    'Dubbelzinnig zonder indicator' => [
        TimestampCorrectionClassification::Ambiguous,
        false,
    ],
    'Onzeker met indicator' => [
        TimestampCorrectionClassification::Uncertain,
        true,
    ],
    'Reeds correct met indicator' => [
        TimestampCorrectionClassification::AlreadyCorrect,
        true,
    ],
]);

test('een onjuiste Empty-classificatie wordt geweigerd', function (
    ?string $originalUtc,
    TimestampCorrectionClassification $classification
) {
    $inventoryItem = new TimestampInventoryItem(
        connectionName: 'mysql',
        databaseName: 'postzegels',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: $originalUtc,
        originalUnixTimestamp: $originalUtc === null
            ? null
            : strtotime($originalUtc.' UTC'),
    );

    expect(fn () => new TimestampCorrectionProposal(
        inventoryItem: $inventoryItem,
        classification: $classification,
        sourceTimezone: null,
        historicalLocalTime: null,
        historicalOffsetSeconds: null,
        proposedUtc: null,
        proposedUnixTimestamp: null,
        differenceSeconds: null,
        isAmbiguous: false,
        reason: 'Gesimuleerde classificatie.',
        evidence: ['schema_version' => 1],
    ))->toThrow(
        InvalidArgumentException::class,
        'De aanwezigheid van een timestamp komt niet overeen met de classificatie Empty.'
    );
})->with([
    'Ingevulde timestamp met Empty' => [
        '2026-01-15 12:00:00',
        TimestampCorrectionClassification::Empty,
    ],
    'Lege timestamp met Uncertain' => [
        null,
        TimestampCorrectionClassification::Uncertain,
    ],
    'Lege timestamp met AlreadyCorrect' => [
        null,
        TimestampCorrectionClassification::AlreadyCorrect,
    ],
]);

test('een individuele Excluded-classificatie wordt geweigerd', function () {
    $inventoryItem = new TimestampInventoryItem(
        connectionName: 'mysql',
        databaseName: 'postzegels',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: '2026-01-15 12:00:00',
        originalUnixTimestamp: strtotime('2026-01-15 12:00:00 UTC'),
    );

    expect(fn () => new TimestampCorrectionProposal(
        inventoryItem: $inventoryItem,
        classification: TimestampCorrectionClassification::Excluded,
        sourceTimezone: null,
        historicalLocalTime: null,
        historicalOffsetSeconds: null,
        proposedUtc: null,
        proposedUnixTimestamp: null,
        differenceSeconds: null,
        isAmbiguous: false,
        reason: 'Gesimuleerde uitsluiting.',
        evidence: ['schema_version' => 1],
    ))->toThrow(
        InvalidArgumentException::class,
        'Uitgesloten timestamps worden uitsluitend op schemaniveau gerapporteerd.'
    );
});

test('onvolledige historische tijdzonegegevens worden geweigerd', function (
    ?string $sourceTimezone,
    ?string $historicalLocalTime,
    ?int $historicalOffsetSeconds
) {
    $inventoryItem = new TimestampInventoryItem(
        connectionName: 'mysql',
        databaseName: 'postzegels',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: '2026-01-15 12:00:00',
        originalUnixTimestamp: strtotime('2026-01-15 12:00:00 UTC'),
    );

    expect(fn () => new TimestampCorrectionProposal(
        inventoryItem: $inventoryItem,
        classification: TimestampCorrectionClassification::Uncertain,
        sourceTimezone: $sourceTimezone,
        historicalLocalTime: $historicalLocalTime,
        historicalOffsetSeconds: $historicalOffsetSeconds,
        proposedUtc: null,
        proposedUnixTimestamp: null,
        differenceSeconds: null,
        isAmbiguous: false,
        reason: 'Gesimuleerde classificatie.',
        evidence: ['schema_version' => 1],
    ))->toThrow(
        InvalidArgumentException::class,
        'Historische tijdzonegegevens moeten volledig ingevuld of volledig leeg zijn.'
    );
})->with([
    'Ontbrekende tijdzone' => [
        null,
        '2026-01-15 13:00:00',
        3600,
    ],
    'Ontbrekende lokale kloktijd' => [
        'Europe/Amsterdam',
        null,
        3600,
    ],
    'Ontbrekende offset' => [
        'Europe/Amsterdam',
        '2026-01-15 13:00:00',
        null,
    ],
]);

test('een lege timestamp met historische tijdzonegegevens wordt geweigerd', function () {
    $inventoryItem = new TimestampInventoryItem(
        connectionName: 'mysql',
        databaseName: 'postzegels',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: null,
        originalUnixTimestamp: null,
    );

    expect(fn () => new TimestampCorrectionProposal(
        inventoryItem: $inventoryItem,
        classification: TimestampCorrectionClassification::Empty,
        sourceTimezone: 'Europe/Amsterdam',
        historicalLocalTime: '2026-01-15 13:00:00',
        historicalOffsetSeconds: 3600,
        proposedUtc: null,
        proposedUnixTimestamp: null,
        differenceSeconds: null,
        isAmbiguous: false,
        reason: 'Gesimuleerde classificatie.',
        evidence: ['schema_version' => 1],
    ))->toThrow(
        InvalidArgumentException::class,
        'Een lege timestamp mag geen historische tijdzonegegevens bevatten.'
    );
});
