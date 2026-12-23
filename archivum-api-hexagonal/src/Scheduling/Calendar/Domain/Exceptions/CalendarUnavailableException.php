<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\DomainException;

/** The provider did not answer, answered with an error of its own or is not configured. */
final class CalendarUnavailableException extends DomainException
{
    public static function create(): self
    {
        return new self('scheduling.calendar.unavailable');
    }
}
