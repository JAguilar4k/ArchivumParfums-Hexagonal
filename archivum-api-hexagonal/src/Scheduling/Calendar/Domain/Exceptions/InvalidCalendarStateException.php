<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\InvalidValueException;

/** The state is not one this person asked for, it expired or it was already used. */
final class InvalidCalendarStateException extends InvalidValueException
{
    public static function create(): self
    {
        return new self('scheduling.calendar.invalid_state');
    }
}
