<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

class TimezoneConversionService
{
    /**
     * @return list<string>
     */
    public function availableTimezones(): array
    {
        $timezones = DateTimeZone::listIdentifiers(
            DateTimeZone::ALL
        );

        sort($timezones, SORT_STRING);

        return $timezones;
    }

    public function isValidTimezone(string $timezone): bool
    {
        return in_array(
            $timezone,
            DateTimeZone::listIdentifiers(
                DateTimeZone::ALL_WITH_BC
            ),
            true
        );
    }

    public function validateTimezone(string $timezone): DateTimeZone
    {
        if (! $this->isValidTimezone($timezone)) {
            throw new InvalidArgumentException(
                __('Ongeldige IANA-tijdzone: :timezone', [
                    'timezone' => $timezone,
                ])
            );
        }

        return new DateTimeZone($timezone);
    }

    public function toLocal(
        DateTimeInterface $dateTime,
        string $timezone
    ): CarbonImmutable {
        return CarbonImmutable::instance($dateTime)
            ->setTimezone($this->validateTimezone($timezone));
    }

    public function toUtc(
        string $localDateTime,
        string $timezone
    ): CarbonImmutable {
        $validatedTimezone = $this->validateTimezone($timezone);

        $candidates = $this->findCandidateInterpretations(
            $localDateTime,
            $validatedTimezone
        );

        if ($candidates === []) {
            throw new InvalidArgumentException(
                __('Het lokale tijdstip bestaat niet in deze tijdzone.')
            );
        }

        if (count($candidates) > 1) {
            throw new InvalidArgumentException(
                __('Het lokale tijdstip is dubbelzinnig in deze tijdzone.')
            );
        }

        return CarbonImmutable::createFromTimestamp(
            $candidates[0]['unix_timestamp'],
            'UTC'
        );
    }

    /**
     * @return list<array{
     *     utc: string,
     *     unix_timestamp: int,
     *     offset_seconds: int
     * }>
     */
    public function findCandidateInterpretations(
        string $localDateTime,
        DateTimeZone $timezone
    ): array {
        $wallTime = $this->parseLocalDateTime($localDateTime);
        $wallTimestamp = $wallTime->getTimestamp();

        /** @var list<array{ts: int, time: string, offset: int, isdst: bool, abbr: string}>|false $transitions */
        $transitions = $timezone->getTransitions(
            $wallTimestamp - 172800,
            $wallTimestamp + 172800
        );

        if ($transitions === false) {
            throw new InvalidArgumentException(
                __('De tijdzone ondersteunt geen tijdzonetransities.')
            );
        }

        $offsets = array_unique(
            array_column($transitions, 'offset')
        );

        $candidates = [];

        foreach ($offsets as $offset) {
            $candidate = CarbonImmutable::createFromTimestamp(
                $wallTimestamp - $offset,
                'UTC'
            );

            $localTime = $candidate->setTimezone($timezone);

            if (
                $localTime->format('Y-m-d H:i:s')
                !== $localDateTime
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

    private function parseLocalDateTime(
        string $localDateTime
    ): CarbonImmutable {
        if (! preg_match(
            '/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/',
            $localDateTime
        )) {
            throw new InvalidArgumentException(
                __('Het lokale tijdstip moet het formaat Y-m-d H:i:s hebben.')
            );
        }

        try {
            $dateTime = CarbonImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                $localDateTime,
                'UTC'
            );
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException(
                __('Ongeldig lokaal tijdstip.'),
                previous: $exception
            );
        }

        if (
            $dateTime === null
            || $dateTime->format('Y-m-d H:i:s') !== $localDateTime
        ) {
            throw new InvalidArgumentException(
                __('Ongeldig lokaal tijdstip.')
            );
        }

        return $dateTime;
    }
}
