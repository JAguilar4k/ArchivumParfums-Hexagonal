<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\Contracts;

use Src\Scheduling\Calendar\Application\DTOs\CalendarAppointment;

interface CalendarAppointments
{
    /** The appointment of the business of the context as it is now, or null when it does not exist. */
    public function find(string $appointmentId): ?CalendarAppointment;

    /** Keep the event the appointment has in the calendar, or null when it no longer has one. */
    public function keepEvent(string $appointmentId, ?string $eventId): void;
}
