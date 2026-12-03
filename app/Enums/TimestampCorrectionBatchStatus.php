<?php

namespace App\Enums;

enum TimestampCorrectionBatchStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Cancelled = 'cancelled';
    case Executing = 'executing';
    case Applied = 'applied';
    case Failed = 'failed';
    case Reverting = 'reverting';
    case Reverted = 'reverted';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [
                self::Approved,
                self::Cancelled,
            ],
            self::Approved => [
                self::Executing,
                self::Cancelled,
            ],
            self::Executing => [
                self::Applied,
                self::Failed,
            ],
            self::Applied => [
                self::Reverting,
            ],
            self::Reverting => [
                self::Applied,
                self::Reverted,
            ],
            self::Cancelled,
            self::Failed,
            self::Reverted => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array(
            $status,
            $this->allowedTransitions(),
            true,
        );
    }

    public function isTerminal(): bool
    {
        return $this->allowedTransitions() === [];
    }
}
