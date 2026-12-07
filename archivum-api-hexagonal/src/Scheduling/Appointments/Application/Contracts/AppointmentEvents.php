<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Application\Contracts;

use Src\Scheduling\Appointments\Domain\Events\AppointmentCancelled;

interface AppointmentEvents
{
    public function publish(AppointmentCancelled $event): void;
}
