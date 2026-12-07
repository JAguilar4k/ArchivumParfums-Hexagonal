<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Domain\ValueObjects;

use Src\Scheduling\Shared\Domain\ValueObjects\TimeOfDay;

enum TimeWindow: string
{
    case Morning = 'morning';
    case Afternoon = 'afternoon';
    case Night = 'night';

    /** Match a local start. A slot from the availability already starts before closing. */
    public function contains(TimeOfDay $start, ?TimeOfDay $closingTime = null): bool
    {
        return match ($this) {
            self::Morning => $start->minutes >= 8 * 60 && $start->minutes < 12 * 60,
            self::Afternoon => $start->minutes >= 12 * 60 && $start->minutes < 17 * 60,
            self::Night => $start->minutes >= 17 * 60 && ($closingTime === null || $start->minutes < $closingTime->minutes),
        };
    }
}
