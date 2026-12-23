<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Src\Scheduling\Calendar\Application\UseCases\SyncBusyTimes;
use Src\Shared\Domain\ValueObjects\MemberId;
use Src\Shared\Infrastructure\Queue\IdempotentJob;
use Src\Shared\Infrastructure\Queue\ScopeJobToBusiness;

/** Reads the busy times of the calendar of one person; one asked while it runs reads them again afterwards. */
final class SyncBusyTimesJob extends IdempotentJob implements ShouldBeUniqueUntilProcessing
{
    public function __construct(
        public readonly string $memberId,
        public readonly string $businessId,
    ) {}

    public function uniqueId(): string
    {
        return $this->memberId;
    }

    /** @return list<ScopeJobToBusiness> */
    public function middleware(): array
    {
        return [new ScopeJobToBusiness($this->businessId, ScopeJobToBusiness::CONTEXT)];
    }

    public function handle(SyncBusyTimes $sync): void
    {
        $sync->execute(new MemberId($this->memberId), now()->toDateTimeImmutable());
    }
}
