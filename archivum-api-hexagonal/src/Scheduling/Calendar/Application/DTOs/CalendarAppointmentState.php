<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\DTOs;

/** What the state of an appointment means for its event. */
enum CalendarAppointmentState
{
    /** Confirmed: its event is in the calendar. */
    case Active;

    /** Cancelled or expired: its event leaves the calendar. */
    case Released;

    /** Held by an offer nobody accepted yet, or already attended or missed: its event stays as it is. */
    case Untouched;
}
