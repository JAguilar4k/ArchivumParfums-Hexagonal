<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Events;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentEvents;
use Src\Scheduling\Appointments\Domain\Events\AppointmentCancelled;
use Src\Scheduling\Appointments\Domain\Events\AppointmentChanged;
use Throwable;

final readonly class LaravelAppointmentEvents implements AppointmentEvents
{
    public function __construct(private Dispatcher $events) {}

    public function publish(AppointmentCancelled|AppointmentChanged $event): void
    {
        DB::afterCommit(function () use ($event): void {
            try {
                $this->events->dispatch($event);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }
}
