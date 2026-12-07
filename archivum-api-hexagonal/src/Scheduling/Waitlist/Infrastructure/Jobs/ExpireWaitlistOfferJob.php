<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure\Jobs;

use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentId;
use Src\Scheduling\Waitlist\Application\UseCases\ExpireWaitlistOffer;
use Src\Shared\Infrastructure\Queue\IdempotentJob;
use Src\Shared\Infrastructure\Queue\ScopeJobToBusiness;

/** Runs at the deadline of an offer and passes the slot to the next customer if nobody accepted it (#154). */
final class ExpireWaitlistOfferJob extends IdempotentJob
{
    public function __construct(
        public readonly string $heldAppointmentId,
        public readonly string $businessId,
    ) {}

    public function uniqueId(): string
    {
        return $this->heldAppointmentId;
    }

    /** @return list<ScopeJobToBusiness> */
    public function middleware(): array
    {
        return [new ScopeJobToBusiness($this->businessId)];
    }

    public function handle(ExpireWaitlistOffer $expire): void
    {
        $expire->execute(new AppointmentId($this->heldAppointmentId), now()->startOfSecond()->toDateTimeImmutable());
    }
}
