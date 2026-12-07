<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Domain\ValueObjects;

/** What happened to an appointment that the agenda shows live (R47). */
enum AppointmentChange: string
{
    case Booked = 'booked';
    case Rescheduled = 'rescheduled';
    case Cancelled = 'cancelled';
    case Offered = 'offered';
    case Accepted = 'accepted';
    case Expired = 'expired';
}
