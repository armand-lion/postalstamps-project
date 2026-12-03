<?php

use App\Data\TimestampCorrection\TimestampHistoricalEvidence;
use App\Data\TimestampCorrection\TimestampInventoryItem;

function historicalEvidenceData(): array
{
    return [
        'inventoryItem' => new TimestampInventoryItem(
            connectionName: 'mysql',
            databaseName: 'postzegels_test',
            tableName: 'stamps',
            recordKey: ['id' => '1'],
            columnName: 'created_at',
            originalUtc: '2026-01-15 11:00:00',
            originalUnixTimestamp: 1768474800,
        ),
        'verifiedUtc' => '2026-01-15 12:00:00',
        'verifiedUnixTimestamp' => 1768478400,
        'sources' => [
            [
                'type' => 'test_source',
                'reference' => 'test-reference-001',
                'reliability' => 'conclusive',
                'finding' => 'Vastgesteld UTC-tijdstip voor de test.',
                'supports' => ['verified_timestamp'],
                'limitations' => [],
            ],
        ],
        'identityChecks' => [
            [
                'type' => 'record_identity',
                'reference' => 'test-reference-001',
                'passed' => true,
                'finding' => 'De recordidentiteit komt overeen.',
            ],
        ],
        'chronologyChecks' => [],
        'contradictions' => [],
        'limitations' => [],
    ];
}

test('geldige historische bewijsvoering wordt geaccepteerd', function () {
    $data = historicalEvidenceData();

    $evidence = new TimestampHistoricalEvidence(...$data);

    expect($evidence->inventoryItem)->toBe($data['inventoryItem'])
        ->and($evidence->verifiedUtc)->toBe($data['verifiedUtc'])
        ->and($evidence->verifiedUnixTimestamp)->toBe($data['verifiedUnixTimestamp'])
        ->and($evidence->sources)->toBe($data['sources'])
        ->and($evidence->identityChecks)->toBe($data['identityChecks'])
        ->and($evidence->chronologyChecks)->toBe([])
        ->and($evidence->contradictions)->toBe([])
        ->and($evidence->limitations)->toBe([]);
});

test('ongeldige vastgestelde tijdwaarden worden geweigerd', function (
    string $utc,
    int $unixTimestamp
) {
    $data = historicalEvidenceData();

    $data['verifiedUtc'] = $utc;
    $data['verifiedUnixTimestamp'] = $unixTimestamp;

    expect(fn () => new TimestampHistoricalEvidence(...$data))
        ->toThrow(
            InvalidArgumentException::class,
            'De vastgestelde UTC-tijd en Unix-timestamp komen niet overeen.'
        );
})->with([
    'ongeldig datumformaat' => ['15-01-2026 12:00:00', 1768478400],
    'ongeldige kalenderdatum' => ['2026-02-30 12:00:00', 1768478400],
    'afwijkende Unix-timestamp' => ['2026-01-15 12:00:00', 1768478401],
    'lege UTC-waarde' => ['', 1768478400],
]);

test('historische bewijsvoering voor een lege oorspronkelijke timestamp wordt geweigerd', function () {
    $data = historicalEvidenceData();

    $data['inventoryItem'] = new TimestampInventoryItem(
        connectionName: 'mysql',
        databaseName: 'postzegels_test',
        tableName: 'stamps',
        recordKey: ['id' => '1'],
        columnName: 'created_at',
        originalUtc: null,
        originalUnixTimestamp: null,
    );

    expect(fn () => new TimestampHistoricalEvidence(...$data))
        ->toThrow(
            InvalidArgumentException::class,
            'Historische bewijsvoering vereist een bestaande oorspronkelijke timestamp.'
        );
});

test('ontbrekende verplichte bewijsgegevens worden geweigerd', function (
    string $field,
    string $message
) {
    $data = historicalEvidenceData();

    $data[$field] = [];

    expect(fn () => new TimestampHistoricalEvidence(...$data))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'geen bewijsbronnen' => [
        'sources',
        'Historische bewijsvoering vereist minimaal één bewijsbron.',
    ],
    'geen identiteitscontroles' => [
        'identityChecks',
        'Historische bewijsvoering vereist minimaal één identiteitscontrole.',
    ],
]);

test('ongeldige bewijsbronnen worden geweigerd', function (
    mixed $source,
    string $message
) {
    $data = historicalEvidenceData();

    $data['sources'] = [$source];

    expect(fn () => new TimestampHistoricalEvidence(...$data))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'geen array' => [
        'ongeldige bron',
        'Iedere bewijsbron moet een array zijn.',
    ],
    'ontbrekend type' => [
        [],
        'De bewijsbron bevat geen geldige waarde voor type.',
    ],
    'ontbrekende referentie' => [
        ['type' => 'test_source'],
        'De bewijsbron bevat geen geldige waarde voor reference.',
    ],
    'ontbrekend betrouwbaarheidsniveau' => [
        [
            'type' => 'test_source',
            'reference' => 'test-reference-001',
        ],
        'De bewijsbron bevat geen geldige waarde voor reliability.',
    ],
    'ontbrekende bevinding' => [
        [
            'type' => 'test_source',
            'reference' => 'test-reference-001',
            'reliability' => 'conclusive',
        ],
        'De bewijsbron bevat geen geldige waarde voor finding.',
    ],
]);

test('ongeldige eigenschappen van bewijsbronnen worden geweigerd', function (
    string $field,
    mixed $value,
    string $message
) {
    $data = historicalEvidenceData();

    $data['sources'][0][$field] = $value;

    expect(fn () => new TimestampHistoricalEvidence(...$data))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'leeg type' => [
        'type',
        ' ',
        'De bewijsbron bevat geen geldige waarde voor type.',
    ],
    'numerieke referentie' => [
        'reference',
        123,
        'De bewijsbron bevat geen geldige waarde voor reference.',
    ],
    'onbekend betrouwbaarheidsniveau' => [
        'reliability',
        'unknown',
        'De bewijsbron bevat een onbekend betrouwbaarheidsniveau.',
    ],
    'supports is geen array' => [
        'supports',
        'verified_timestamp',
        'De bewijsbron bevat geen geldige array voor supports.',
    ],
    'limitations is geen array' => [
        'limitations',
        false,
        'De bewijsbron bevat geen geldige array voor limitations.',
    ],
    'ongeldige supports waarde' => [
        'supports',
        [123],
        'De bewijsbron bevat een ongeldige tekstwaarde voor supports.',
    ],
    'lege limitations waarde' => [
        'limitations',
        [' '],
        'De bewijsbron bevat een ongeldige tekstwaarde voor limitations.',
    ],
]);

test('ongeldige identiteitscontroles worden geweigerd', function (
    mixed $check,
    string $message
) {
    $data = historicalEvidenceData();

    $data['identityChecks'] = [$check];

    expect(fn () => new TimestampHistoricalEvidence(...$data))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'geen array' => [
        'ongeldige controle',
        'Iedere identiteitscontrole moet een array zijn.',
    ],
    'ontbrekend type' => [
        [],
        'De identiteitscontrole bevat geen geldige waarde voor type.',
    ],
    'ontbrekende referentie' => [
        ['type' => 'record_identity'],
        'De identiteitscontrole bevat geen geldige waarde voor reference.',
    ],
    'ontbrekende bevinding' => [
        [
            'type' => 'record_identity',
            'reference' => 'test-reference-001',
        ],
        'De identiteitscontrole bevat geen geldige waarde voor finding.',
    ],
    'ontbrekend resultaat' => [
        [
            'type' => 'record_identity',
            'reference' => 'test-reference-001',
            'finding' => 'Testbevinding.',
        ],
        'Het resultaat van de identiteitscontrole moet een boolean zijn.',
    ],
    'ongeldig resultaat' => [
        [
            'type' => 'record_identity',
            'reference' => 'test-reference-001',
            'finding' => 'Testbevinding.',
            'passed' => 'true',
        ],
        'Het resultaat van de identiteitscontrole moet een boolean zijn.',
    ],
]);

test('ongeldige chronologische controles worden geweigerd', function (
    mixed $check,
    string $message
) {
    $data = historicalEvidenceData();

    $data['chronologyChecks'] = [$check];

    expect(fn () => new TimestampHistoricalEvidence(...$data))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'geen array' => [
        'ongeldige controle',
        'Iedere chronologische controle moet een array zijn.',
    ],
    'ontbrekend type' => [
        [],
        'De chronologische controle bevat geen geldige waarde voor type.',
    ],
    'ontbrekende referentie' => [
        ['type' => 'timestamp_order'],
        'De chronologische controle bevat geen geldige waarde voor reference.',
    ],
    'ontbrekende bevinding' => [
        [
            'type' => 'timestamp_order',
            'reference' => 'test-reference-001',
        ],
        'De chronologische controle bevat geen geldige waarde voor finding.',
    ],
    'ontbrekend resultaat' => [
        [
            'type' => 'timestamp_order',
            'reference' => 'test-reference-001',
            'finding' => 'Testbevinding.',
        ],
        'Het resultaat van de chronologische controle moet een boolean zijn.',
    ],
    'ongeldig resultaat' => [
        [
            'type' => 'timestamp_order',
            'reference' => 'test-reference-001',
            'finding' => 'Testbevinding.',
            'passed' => 'true',
        ],
        'Het resultaat van de chronologische controle moet een boolean zijn.',
    ],
]);

test('ongeldige tegenstrijdigheden en beperkingen worden geweigerd', function (
    string $field,
    mixed $value
) {
    $data = historicalEvidenceData();

    $data[$field] = [$value];

    expect(fn () => new TimestampHistoricalEvidence(...$data))
        ->toThrow(
            InvalidArgumentException::class,
            "De historische bewijsvoering bevat een ongeldige tekstwaarde voor {$field}."
        );
})->with([
    'lege tegenstrijdigheid' => ['contradictions', ' '],
    'numerieke tegenstrijdigheid' => ['contradictions', 123],
    'lege beperking' => ['limitations', ''],
    'ongeldige beperking' => ['limitations', false],
]);

test('negatieve bewijsbevindingen worden correct vastgelegd', function () {
    $data = historicalEvidenceData();

    $data['identityChecks'][0]['passed'] = false;

    $data['chronologyChecks'] = [
        [
            'type' => 'timestamp_order',
            'reference' => 'test-reference-001',
            'passed' => false,
            'finding' => 'De chronologische volgorde is onjuist.',
        ],
    ];

    $data['contradictions'] = [
        'De bewijsbronnen spreken elkaar tegen.',
    ];

    $data['limitations'] = [
        'De oorspronkelijke registratie is niet onafhankelijk bevestigd.',
    ];

    $evidence = new TimestampHistoricalEvidence(...$data);

    expect($evidence->identityChecks[0]['passed'])->toBeFalse()
        ->and($evidence->chronologyChecks)->toBe($data['chronologyChecks'])
        ->and($evidence->contradictions)->toBe($data['contradictions'])
        ->and($evidence->limitations)->toBe($data['limitations']);
});
