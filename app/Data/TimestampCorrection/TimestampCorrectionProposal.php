<?php

namespace App\Data\TimestampCorrection;

use App\Enums\TimestampCorrectionClassification;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class TimestampCorrectionProposal
{
    /**
     * @param  array<string, mixed>  $evidence
     */
    public function __construct(
        public TimestampInventoryItem $inventoryItem,
        public TimestampCorrectionClassification $classification,
        public ?string $sourceTimezone,
        public ?string $historicalLocalTime,
        public ?int $historicalOffsetSeconds,
        public ?string $proposedUtc,
        public ?int $proposedUnixTimestamp,
        public ?int $differenceSeconds,
        public bool $isAmbiguous,
        public string $reason,
        public array $evidence,
    ) {
        if (trim($this->reason) === '') {
            throw new InvalidArgumentException(
                'De motivatie van de timestampclassificatie mag niet leeg zijn.'
            );
        }

        if ($this->evidence === []) {
            throw new InvalidArgumentException(
                'De bewijsstructuur mag niet leeg zijn.'
            );
        }
        $correctionFields = [
            $this->proposedUtc,
            $this->proposedUnixTimestamp,
            $this->differenceSeconds,
        ];

        if ($this->classification === TimestampCorrectionClassification::CorrectionRequired) {
            if (in_array(null, $correctionFields, true)) {
                throw new InvalidArgumentException(
                    'Een noodzakelijke correctie vereist alle correctievelden.'
                );
            }
        } elseif ($correctionFields !== [null, null, null]) {
            throw new InvalidArgumentException(
                'Alleen een noodzakelijke correctie mag ingevulde correctievelden bevatten.'
            );
        }
        if ($this->classification === TimestampCorrectionClassification::CorrectionRequired) {
            if ($this->inventoryItem->originalUnixTimestamp === null) {
                throw new InvalidArgumentException(
                    'Een lege timestamp kan niet worden gecorrigeerd.'
                );
            }

            $proposedTime = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                $this->proposedUtc,
                new DateTimeZone('UTC')
            );

            if (
                $proposedTime === false
                || $proposedTime->format('Y-m-d H:i:s') !== $this->proposedUtc
                || $proposedTime->getTimestamp() !== $this->proposedUnixTimestamp
            ) {
                throw new InvalidArgumentException(
                    'De voorgestelde UTC-tijd en Unix-timestamp komen niet overeen.'
                );
            }

            if (
                $this->differenceSeconds === 0
                || $this->differenceSeconds !== (
                    $this->proposedUnixTimestamp
                    - $this->inventoryItem->originalUnixTimestamp
                )
            ) {
                throw new InvalidArgumentException(
                    'Het voorgestelde tijdsverschil is ongeldig.'
                );
            }
        }
        if (
            $this->isAmbiguous
            !== ($this->classification === TimestampCorrectionClassification::Ambiguous)
        ) {
            throw new InvalidArgumentException(
                'De dubbelzinnigheidsindicator komt niet overeen met de classificatie.'
            );
        }
        if (
            ($this->inventoryItem->originalUnixTimestamp === null)
            !== ($this->classification === TimestampCorrectionClassification::Empty)
        ) {
            throw new InvalidArgumentException(
                'De aanwezigheid van een timestamp komt niet overeen met de classificatie Empty.'
            );
        }
        if ($this->classification === TimestampCorrectionClassification::Excluded) {
            throw new InvalidArgumentException(
                'Uitgesloten timestamps worden uitsluitend op schemaniveau gerapporteerd.'
            );
        }
        $historicalFields = [
            $this->sourceTimezone,
            $this->historicalLocalTime,
            $this->historicalOffsetSeconds,
        ];

        if (
            in_array(null, $historicalFields, true)
            && $historicalFields !== [null, null, null]
        ) {
            throw new InvalidArgumentException(
                'Historische tijdzonegegevens moeten volledig ingevuld of volledig leeg zijn.'
            );
        }

        if (
            $this->classification === TimestampCorrectionClassification::Empty
            && $historicalFields !== [null, null, null]
        ) {
            throw new InvalidArgumentException(
                'Een lege timestamp mag geen historische tijdzonegegevens bevatten.'
            );
        }
    }
}
