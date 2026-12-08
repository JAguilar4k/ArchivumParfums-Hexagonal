<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Application\Contracts;

use DateTimeImmutable;
use Src\Scheduling\Appointments\Domain\Entities\Appointment;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentReminderType;

interface AppointmentReminders
{
    public function deletePending(Appointment $appointment): void;

    public function schedule(Appointment $appointment, AppointmentReminderType $type, DateTimeImmutable $at, DateTimeImmutable $until): void;

    public function lockDue(
        string $id,
        string $appointmentId,
        AppointmentReminderType $type,
        DateTimeImmutable $expectedStart,
        DateTimeImmutable $now,
    ): bool;

    public function markSent(string $id, DateTimeImmutable $now): void;
}
