<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampConversionResult;
use Carbon\CarbonImmutable;

class TimestampConversionService
{
    public function convert(
        int $originalUnixTimestamp,
        string $sourceTimezone
    ): TimestampConversionResult {
        $conversionService = new TimezoneConversionService;

        $timezone = $conversionService->validateTimezone(
            $sourceTimezone
        );

        $originalTime = CarbonImmutable::createFromTimestamp(
            $originalUnixTimestamp,
            'UTC'
        );

        $historicalTime = $originalTime->setTimezone($timezone);

        $candidates = $conversionService->findCandidateInterpretations(
            $historicalTime->format('Y-m-d H:i:s'),
            $timezone
        );

        $isAmbiguous = count($candidates) > 1;
        $isNonexistent = $candidates === [];

        $proposedTime = $isAmbiguous || $isNonexistent
            ? null
            : $historicalTime->shiftTimezone('UTC');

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
                : $proposedTime->getTimestamp() - $originalTime->getTimestamp(),
            isAmbiguous: $isAmbiguous,
            isNonexistent: $isNonexistent,
            candidateInterpretations: $candidates,
        );
    }
}
