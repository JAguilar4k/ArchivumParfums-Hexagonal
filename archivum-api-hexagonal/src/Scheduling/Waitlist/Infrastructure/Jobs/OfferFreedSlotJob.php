<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure\Jobs;

use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentId;
use Src\Scheduling\Waitlist\Application\UseCases\OfferFreedSlot;
use Src\Shared\Infrastructure\Queue\IdempotentJob;
use Src\Shared\Infrastructure\Queue\ScopeJobToBusiness;

final class OfferFreedSlotJob extends IdempotentJob
{
    public function __construct(
        public readonly string $appointmentId,
        public readonly string $businessId,
    ) {}

    public function uniqueId(): string
    {
        return $this->appointmentId;
    }

    /** @return list<ScopeJobToBusiness> */
    public function middleware(): array
    {
        return [new ScopeJobToBusiness($this->businessId)];
    }

    public function handle(OfferFreedSlot $offer): void
    {
        // PostgreSQL keeps the deadline of the offer in whole seconds, like the queue that checks it.
        $offer->execute(new AppointmentId($this->appointmentId), now()->startOfSecond()->toDateTimeImmutable());
    }
}
