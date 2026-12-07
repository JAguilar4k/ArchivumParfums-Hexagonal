<?php

declare(strict_types=1);

namespace Src\Shared\Domain\Contracts;

use DateTimeImmutable;

interface AppointmentReminderDelivery
{
    public function isCurrent(string $reminderId, string $appointmentId, DateTimeImmutable $expectedStart, DateTimeImmutable $now): bool;
}
