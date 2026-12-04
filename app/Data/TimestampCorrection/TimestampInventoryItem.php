<?php

namespace App\Data\TimestampCorrection;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * @property-read array<string, string> $recordKey
 */
final readonly class TimestampInventoryItem
{
    /**
     * @param  array<array-key, mixed>  $recordKey
     */
    public function __construct(
        public string $connectionName,
        public string $databaseName,
        public string $tableName,
        public array $recordKey,
        public string $columnName,
        public ?string $originalUtc,
        public ?int $originalUnixTimestamp,
    ) {
        // Controleer de verplichte identificatiegegevens.
        foreach ([
            $connectionName,
            $databaseName,
            $tableName,
            $columnName,
        ] as $identifier) {
            if (trim($identifier) === '') {
                throw new InvalidArgumentException(
                    'Identificatiegegevens mogen niet leeg zijn.'
                );
            }
        }

        // Controleer de recordsleutel.
        if ($recordKey === []) {
            throw new InvalidArgumentException(
                'De recordsleutel mag niet leeg zijn.'
            );
        }

        foreach ($recordKey as $key => $value) {
            if (
                ! is_string($key)
                || trim($key) === ''
                || ! is_string($value)
                || trim($value) === ''
            ) {
                throw new InvalidArgumentException(
                    'De recordsleutel bevat ongeldige gegevens.'
                );
            }
        }

        // Beide timestampwaarden moeten leeg of gevuld zijn.
        if (($originalUtc === null) !== ($originalUnixTimestamp === null)) {
            throw new InvalidArgumentException(
                'De UTC-waarde en Unix-timestamp moeten beide leeg of gevuld zijn.'
            );
        }

        if ($originalUtc === null) {
            return;
        }

        // Controleer de UTC-waarde en het exacte datumformaat.
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $originalUtc,
            new DateTimeZone('UTC')
        );

        if (
            $date === false
            || $date->format('Y-m-d H:i:s') !== $originalUtc
        ) {
            throw new InvalidArgumentException(
                'De oorspronkelijke UTC-waarde is ongeldig.'
            );
        }

        // Controleer of beide waarden hetzelfde tijdstip vertegenwoordigen.
        if ($date->getTimestamp() !== $originalUnixTimestamp) {
            throw new InvalidArgumentException(
                'De UTC-waarde en Unix-timestamp komen niet overeen.'
            );
        }
    }
}
