<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\DTOs;

use Src\Scheduling\Calendar\Domain\ValueObjects\CalendarEvent;
use Src\Shared\Domain\ValueObjects\MemberId;

/** What the calendar needs of an appointment as it is now. */
final readonly class CalendarAppointment
{
    public function __construct(
        public MemberId $memberId,
        public CalendarAppointmentState $state,
        public CalendarEvent $event,
        public bool $hasEvent,
    ) {}

    /** Whether both would leave the same in the calendar. */
    public function sameAs(?self $other): bool
    {
        return $other !== null && $this->state === $other->state && $this->event == $other->event;
    }
}
