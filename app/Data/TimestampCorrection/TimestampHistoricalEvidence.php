<?php

namespace App\Data\TimestampCorrection;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class TimestampHistoricalEvidence
{
    /**
     * @param  array<array-key, mixed>  $sources
     * @param  array<array-key, mixed>  $identityChecks
     * @param  array<array-key, mixed>  $chronologyChecks
     * @param  array<array-key, mixed>  $contradictions
     * @param  array<array-key, mixed>  $limitations
     */
    public function __construct(
        public TimestampInventoryItem $inventoryItem,
        public string $verifiedUtc,
        public int $verifiedUnixTimestamp,
        public array $sources,
        public array $identityChecks,
        public array $chronologyChecks,
        public array $contradictions,
        public array $limitations,
    ) {
        if ($this->inventoryItem->originalUnixTimestamp === null) {
            throw new InvalidArgumentException(
                'Historische bewijsvoering vereist een bestaande oorspronkelijke timestamp.'
            );
        }

        $verifiedTime = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $this->verifiedUtc,
            new DateTimeZone('UTC')
        );

        if (
            $verifiedTime === false
            || $verifiedTime->format('Y-m-d H:i:s') !== $this->verifiedUtc
            || $verifiedTime->getTimestamp() !== $this->verifiedUnixTimestamp
        ) {
            throw new InvalidArgumentException(
                'De vastgestelde UTC-tijd en Unix-timestamp komen niet overeen.'
            );
        }
        if ($this->sources === []) {
            throw new InvalidArgumentException(
                'Historische bewijsvoering vereist minimaal één bewijsbron.'
            );
        }

        if ($this->identityChecks === []) {
            throw new InvalidArgumentException(
                'Historische bewijsvoering vereist minimaal één identiteitscontrole.'
            );
        }

        $this->validateSources();
        $this->validateIdentityChecks();
        $this->validateChronologyChecks();
        $this->validateContradictionsAndLimitations();
    }

    private function validateSources(): void
    {
        foreach ($this->sources as $source) {
            if (! is_array($source)) {
                throw new InvalidArgumentException(
                    'Iedere bewijsbron moet een array zijn.'
                );
            }

            foreach (['type', 'reference', 'reliability', 'finding'] as $field) {
                if (
                    ! isset($source[$field])
                    || ! is_string($source[$field])
                    || trim($source[$field]) === ''
                ) {
                    throw new InvalidArgumentException(
                        "De bewijsbron bevat geen geldige waarde voor {$field}."
                    );
                }
            }

            if (! in_array($source['reliability'], [
                'conclusive',
                'strong',
                'supporting',
                'insufficient',
                'context-dependent',
            ], true)) {
                throw new InvalidArgumentException(
                    'De bewijsbron bevat een onbekend betrouwbaarheidsniveau.'
                );
            }

            foreach (['supports', 'limitations'] as $field) {
                if (
                    ! isset($source[$field])
                    || ! is_array($source[$field])
                ) {
                    throw new InvalidArgumentException(
                        "De bewijsbron bevat geen geldige array voor {$field}."
                    );
                }

                foreach ($source[$field] as $value) {
                    if (! is_string($value) || trim($value) === '') {
                        throw new InvalidArgumentException(
                            "De bewijsbron bevat een ongeldige tekstwaarde voor {$field}."
                        );
                    }
                }
            }
        }
    }

    private function validateIdentityChecks(): void
    {
        foreach ($this->identityChecks as $check) {
            if (! is_array($check)) {
                throw new InvalidArgumentException(
                    'Iedere identiteitscontrole moet een array zijn.'
                );
            }

            foreach (['type', 'reference', 'finding'] as $field) {
                if (
                    ! isset($check[$field])
                    || ! is_string($check[$field])
                    || trim($check[$field]) === ''
                ) {
                    throw new InvalidArgumentException(
                        "De identiteitscontrole bevat geen geldige waarde voor {$field}."
                    );
                }
            }

            if (
                ! isset($check['passed'])
                || ! is_bool($check['passed'])
            ) {
                throw new InvalidArgumentException(
                    'Het resultaat van de identiteitscontrole moet een boolean zijn.'
                );
            }
        }
    }

    private function validateChronologyChecks(): void
    {
        foreach ($this->chronologyChecks as $check) {
            if (! is_array($check)) {
                throw new InvalidArgumentException(
                    'Iedere chronologische controle moet een array zijn.'
                );
            }

            foreach (['type', 'reference', 'finding'] as $field) {
                if (
                    ! isset($check[$field])
                    || ! is_string($check[$field])
                    || trim($check[$field]) === ''
                ) {
                    throw new InvalidArgumentException(
                        "De chronologische controle bevat geen geldige waarde voor {$field}."
                    );
                }
            }

            if (
                ! isset($check['passed'])
                || ! is_bool($check['passed'])
            ) {
                throw new InvalidArgumentException(
                    'Het resultaat van de chronologische controle moet een boolean zijn.'
                );
            }
        }
    }

    private function validateContradictionsAndLimitations(): void
    {
        foreach ([
            'contradictions' => $this->contradictions,
            'limitations' => $this->limitations,
        ] as $field => $values) {
            foreach ($values as $value) {
                if (! is_string($value) || trim($value) === '') {
                    throw new InvalidArgumentException(
                        "De historische bewijsvoering bevat een ongeldige tekstwaarde voor {$field}."
                    );
                }
            }
        }
    }
}
