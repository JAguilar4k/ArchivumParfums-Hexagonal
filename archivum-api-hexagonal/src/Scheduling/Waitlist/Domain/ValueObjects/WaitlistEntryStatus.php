<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Domain\ValueObjects;

enum WaitlistEntryStatus: string
{
    case Waiting = 'waiting';
    case Offered = 'offered';
    case Accepted = 'accepted';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::Waiting => $target === self::Offered || $target === self::Cancelled,
            self::Offered => $target === self::Accepted || $target === self::Expired,
            default => false,
        };
    }
}
