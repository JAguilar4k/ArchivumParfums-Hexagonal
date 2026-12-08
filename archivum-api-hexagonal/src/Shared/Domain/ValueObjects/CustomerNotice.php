<?php

declare(strict_types=1);

namespace Src\Shared\Domain\ValueObjects;

enum CustomerNotice: string
{
    case OrderPlaced = 'order_placed';
    case AppointmentBooked = 'appointment_booked';
    case AppointmentReminderFirst = 'appointment_reminder_first';
    case AppointmentReminderSecond = 'appointment_reminder_second';
    case WaitlistOffer = 'waitlist_offer';
    case OrderReady = 'order_ready';
    case PaymentSucceeded = 'payment_succeeded';
}
