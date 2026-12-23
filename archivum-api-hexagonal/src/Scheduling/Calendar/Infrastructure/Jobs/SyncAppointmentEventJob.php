<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Src\Scheduling\Calendar\Application\UseCases\SyncAppointmentEvent;
use Src\Shared\Infrastructure\Queue\IdempotentJob;
use Src\Shared\Infrastructure\Queue\ScopeJobToBusiness;

/**
 * Brings the event of one appointment up to date. It is unique only until it starts: a change that arrives while it
 * waits for Google queues another one instead of getting lost.
 */
final class SyncAppointmentEventJob extends IdempotentJob implements ShouldBeUniqueUntilProcessing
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
        return [new ScopeJobToBusiness($this->businessId, ScopeJobToBusiness::CONTEXT)];
    }

    public function handle(SyncAppointmentEvent $sync): void
    {
        $sync->execute($this->appointmentId, now()->toDateTimeImmutable());
    }
}
