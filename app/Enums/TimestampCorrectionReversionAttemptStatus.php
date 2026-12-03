<?php

namespace App\Enums;

enum TimestampCorrectionReversionAttemptStatus: string
{
    case Pending = 'pending';
    case Executing = 'executing';
    case Completed = 'completed';
    case Failed = 'failed';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [
                self::Executing,
            ],
            self::Executing => [
                self::Completed,
                self::Failed,
            ],
            self::Completed,
            self::Failed => [],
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
