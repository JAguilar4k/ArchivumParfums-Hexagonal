<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Queue;

use Src\Scheduling\Calendar\Application\Contracts\BusyTimesRefresh;
use Src\Scheduling\Calendar\Infrastructure\Jobs\SyncBusyTimesJob;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\MemberId;

final readonly class QueuedBusyTimesRefresh implements BusyTimesRefresh
{
    public function __construct(private BusinessContext $business) {}

    public function request(MemberId $memberId): void
    {
        SyncBusyTimesJob::dispatch($memberId->value, $this->business->current()->value)->afterCommit();
    }
}
