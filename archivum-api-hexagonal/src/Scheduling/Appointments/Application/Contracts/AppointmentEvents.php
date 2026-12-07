<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Application\Contracts;

use Src\Scheduling\Appointments\Domain\Events\AppointmentCancelled;
use Src\Scheduling\Appointments\Domain\Events\AppointmentChanged;

interface AppointmentEvents
{
    /** Publish the event once the transaction commits; a transaction that rolls back publishes nothing. */
    public function publish(AppointmentCancelled|AppointmentChanged $event): void;
}
