<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampConversionResult;
use Carbon\CarbonImmutable;
use DateTimeZone;
use InvalidArgumentException;

class TimestampConversionService
{
    public function convert(
        int $originalUnixTimestamp,
        string $sourceTimezone
    ): TimestampConversionResult {
        $timezone = $this->validateTimezone($sourceTimezone);

        $originalTime = CarbonImmutable::createFromTimestamp(
            $originalUnixTimestamp,
            'UTC'
        );

        $historicalTime = $this->reconstructHistoricalTime(
            $originalUnixTimestamp,
            $timezone
        );

        $candidates = $this->findCandidateInterpretations(
            $historicalTime,
            $timezone
        );

        $isAmbiguous = $this->isAmbiguous($candidates);
        $isNonexistent = $this->isNonexistent($candidates);

        $proposedTime = $isAmbiguous || $isNonexistent
            ? null
            : $this->reinterpretAsUtc($historicalTime);

        return new TimestampConversionResult(
            originalUtc: $originalTime->format('Y-m-d H:i:s'),
            originalUnixTimestamp: $originalUnixTimestamp,
            sourceTimezone: $sourceTimezone,
            historicalLocalTime: $historicalTime->format('Y-m-d H:i:s'),
            historicalOffsetSeconds: $historicalTime->getOffset(),
            proposedUtc: $proposedTime?->format('Y-m-d H:i:s'),
            proposedUnixTimestamp: $proposedTime?->getTimestamp(),
            differenceSeconds: $proposedTime === null
                ? null
                : $this->calculateDifferenceSeconds(
                    $originalTime,
                    $proposedTime
                ),
            isAmbiguous: $isAmbiguous,
            isNonexistent: $isNonexistent,
            candidateInterpretations: $candidates,
        );
    }

    private function validateTimezone(string $timezone): DateTimeZone
    {
        if (! in_array(
            $timezone,
            DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),
            true
        )) {
            throw new InvalidArgumentException(
                'Ongeldige IANA-tijdzone: '.$timezone
            );
        }

        return new DateTimeZone($timezone);
    }

    private function reconstructHistoricalTime(
        int $originalUnixTimestamp,
        DateTimeZone $sourceTimezone
    ): CarbonImmutable {
        return CarbonImmutable::createFromTimestamp(
            $originalUnixTimestamp,
            'UTC'
        )->setTimezone($sourceTimezone);
    }

    private function reinterpretAsUtc(
        CarbonImmutable $historicalTime
    ): CarbonImmutable {
        return $historicalTime->shiftTimezone('UTC');
    }

    private function calculateDifferenceSeconds(
        CarbonImmutable $originalTime,
        CarbonImmutable $proposedTime
    ): int {
        return $proposedTime->getTimestamp()
            - $originalTime->getTimestamp();
    }

    /**
     * @return list<array{utc: string, unix_timestamp: int, offset_seconds: int}>
     */
    private function findCandidateInterpretations(
        CarbonImmutable $historicalTime,
        DateTimeZone $sourceTimezone
    ): array {
        $wallTime = $this->reinterpretAsUtc($historicalTime);
        $wallTimestamp = $wallTime->getTimestamp();

        $transitions = $sourceTimezone->getTransitions(
            $wallTimestamp - 172800,
            $wallTimestamp + 172800
        );

        $offsets = array_unique(array_column($transitions, 'offset'));

        $candidates = [];

        foreach ($offsets as $offset) {
            $candidate = CarbonImmutable::createFromTimestamp(
                $wallTimestamp - $offset,
                'UTC'
            );

            $localTime = $candidate->setTimezone($sourceTimezone);

            if (
                $localTime->format('Y-m-d H:i:s')
                !== $historicalTime->format('Y-m-d H:i:s')
            ) {
                continue;
            }

            $candidates[] = [
                'utc' => $candidate->format('Y-m-d H:i:s'),
                'unix_timestamp' => $candidate->getTimestamp(),
                'offset_seconds' => $offset,
            ];
        }

        usort(
            $candidates,
            fn (array $a, array $b) => $a['unix_timestamp'] <=> $b['unix_timestamp']
        );

        return $candidates;
    }

    /**
     * @param  list<array{utc: string, unix_timestamp: int, offset_seconds: int}>  $candidates
     */
    private function isAmbiguous(array $candidates): bool
    {
        return count($candidates) > 1;
    }

    /**
     * @param  list<array{utc: string, unix_timestamp: int, offset_seconds: int}>  $candidates
     */
    private function isNonexistent(array $candidates): bool
    {
        return count($candidates) === 0;
    }
}
