<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure\Queue;

use DateTimeImmutable;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentId;
use Src\Scheduling\Waitlist\Application\Contracts\WaitlistOfferDeadlines;
use Src\Scheduling\Waitlist\Infrastructure\Jobs\ExpireWaitlistOfferJob;
use Src\Shared\Domain\ValueObjects\BusinessId;

final readonly class QueuedWaitlistOfferDeadlines implements WaitlistOfferDeadlines
{
    /** Leave in the queue, once the offer commits, a job that only becomes available at the deadline. */
    public function checkAt(AppointmentId $heldAppointmentId, BusinessId $businessId, DateTimeImmutable $moment): void
    {
        ExpireWaitlistOfferJob::dispatch($heldAppointmentId->value, $businessId->value)->delay($moment)->afterCommit();
    }
}
