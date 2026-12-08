<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Domain\Events;

use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentChange;

final readonly class AppointmentChanged
{
    public function __construct(
        public string $appointmentId,
        public string $businessId,
        public AppointmentChange $change,
    ) {}
}
