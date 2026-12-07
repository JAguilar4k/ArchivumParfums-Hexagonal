<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Domain\ValueObjects;

enum AppointmentReminderType: string
{
    case First = 'first';
    case Second = 'second';
}
