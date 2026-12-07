<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Application\UseCases;

use DateInterval;
use DateTimeImmutable;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentReminders;
use Src\Scheduling\Appointments\Application\Contracts\BookingCatalog;
use Src\Scheduling\Appointments\Domain\Entities\Appointment;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentReminderType;

final readonly class ScheduleAppointmentReminders
{
    public function __construct(private AppointmentReminders $reminders, private BookingCatalog $catalog) {}

    public function execute(Appointment $appointment, DateTimeImmutable $now): void
    {
        $this->reminders->deletePending($appointment);

        $hours = array_slice(array_values(array_unique($this->catalog->terms()->reminderHours)), 0, 2);
        rsort($hours);
        $startsAt = $appointment->startsAt();
        $first = isset($hours[0]) ? $startsAt->sub(new DateInterval("PT{$hours[0]}H")) : null;
        $second = isset($hours[1]) ? $startsAt->sub(new DateInterval("PT{$hours[1]}H")) : null;

        if ($first !== null && $first >= $now && $first < ($second ?? $startsAt)) {
            $this->reminders->schedule($appointment, AppointmentReminderType::First, $first, $second ?? $startsAt);
        }

        if ($second !== null && $second >= $now && $second < $startsAt) {
            $this->reminders->schedule($appointment, AppointmentReminderType::Second, $second, $startsAt);
        }
    }
}
