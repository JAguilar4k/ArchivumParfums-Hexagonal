<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Domain\Events;

final readonly class AppointmentCancelled
{
    public function __construct(
        public string $appointmentId,
        public string $businessId,
    ) {}
}
