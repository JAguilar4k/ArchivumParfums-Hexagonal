<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure\Queue;

use Src\Scheduling\Appointments\Domain\Events\AppointmentCancelled;
use Src\Scheduling\Waitlist\Infrastructure\Jobs\OfferFreedSlotJob;

final readonly class QueueFreedSlotOffer
{
    public function handle(AppointmentCancelled $event): void
    {
        OfferFreedSlotJob::dispatch($event->appointmentId, $event->businessId)->afterCommit();
    }
}
