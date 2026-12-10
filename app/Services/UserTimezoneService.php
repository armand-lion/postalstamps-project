<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;

class UserTimezoneService
{
    public function __construct(
        private readonly TimezoneConversionService $timezoneConversionService
    ) {}

    public function resolveTimezone(User $user): DateTimeZone
    {
        return $this->timezoneConversionService
            ->validateTimezone($user->timezone);
    }

    public function toLocal(
        DateTimeInterface $dateTime,
        User $user
    ): CarbonImmutable {
        return $this->timezoneConversionService->toLocal(
            $dateTime,
            $user->timezone
        );
    }

    public function toUtc(
        string $localDateTime,
        User $user
    ): CarbonImmutable {
        return $this->timezoneConversionService->toUtc(
            $localDateTime,
            $user->timezone
        );
    }

    public function format(
        DateTimeInterface $dateTime,
        User $user,
        string $format = 'Y-m-d H:i:s'
    ): string {
        return $this->toLocal($dateTime, $user)
            ->format($format);
    }

    public function now(User $user): CarbonImmutable
    {
        return $this->toLocal(
            CarbonImmutable::now('UTC'),
            $user
        );
    }

    public function today(User $user): string
    {
        return $this->now($user)->format('Y-m-d');
    }
}
