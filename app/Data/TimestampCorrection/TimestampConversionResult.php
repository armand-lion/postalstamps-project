<?php

namespace App\Data\TimestampCorrection;

final readonly class TimestampConversionResult
{
    /**
     * @param  array<int, array<string, mixed>>  $candidateInterpretations
     */
    public function __construct(
        public string $originalUtc,
        public int $originalUnixTimestamp,
        public string $sourceTimezone,
        public string $historicalLocalTime,
        public int $historicalOffsetSeconds,
        public ?string $proposedUtc,
        public ?int $proposedUnixTimestamp,
        public ?int $differenceSeconds,
        public bool $isAmbiguous,
        public bool $isNonexistent,
        public array $candidateInterpretations,
    ) {}
}
