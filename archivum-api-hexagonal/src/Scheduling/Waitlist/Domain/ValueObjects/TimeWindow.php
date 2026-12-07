<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Domain\ValueObjects;

use Src\Scheduling\Shared\Domain\ValueObjects\TimeOfDay;

enum TimeWindow: string
{
    case Morning = 'morning';
    case Afternoon = 'afternoon';
    case Night = 'night';

    /** Match the local start of a freed slot, with an exclusive upper bound. */
    public function contains(TimeOfDay $start, TimeOfDay $closingTime): bool
    {
        return match ($this) {
            self::Morning => $start->minutes >= 8 * 60 && $start->minutes < 12 * 60,
            self::Afternoon => $start->minutes >= 12 * 60 && $start->minutes < 17 * 60,
            self::Night => $start->minutes >= 17 * 60 && $start->minutes < $closingTime->minutes,
        };
    }
}
