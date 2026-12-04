<?php

namespace App\Data\TimestampCorrection;

use PDO;
use RuntimeException;

final class TimestampCorrectionExecutionContext
{
    private bool $usable = true;

    private ?string $invalidationReason = null;

    /**
     * @param  array<string, mixed>  $schema
     */
    public function __construct(
        public readonly string $connectionName,
        public readonly array $schema,
        public readonly PDO $pdo,
        public readonly string $lockName,
    ) {}

    public function isUsable(): bool
    {
        return $this->usable;
    }

    public function getInvalidationReason(): ?string
    {
        return $this->invalidationReason;
    }

    public function invalidate(string $reason): void
    {
        if (! $this->usable) {
            return;
        }

        $this->usable = false;
        $this->invalidationReason = $reason;
    }

    public function ensureUsable(): void
    {
        if (! $this->usable) {
            throw new RuntimeException(
                'De correctiecontext is niet meer bruikbaar: '
                .$this->invalidationReason
            );
        }
    }
}
