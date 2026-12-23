<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\UseCases;

use DateTimeImmutable;
use Src\Scheduling\Calendar\Application\Contracts\CalendarBlocks;
use Src\Scheduling\Calendar\Application\Services\CalendarAccess;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarBusyTimes;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarAccessRejectedException;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;
use Src\Shared\Domain\ValueObjects\MemberId;

final readonly class SyncBusyTimes
{
    public function __construct(
        private CalendarAccess $access,
        private CalendarBusyTimes $busyTimes,
        private CalendarBlocks $blocks,
    ) {}

    /**
     * Block the agenda of that person while their calendar says they are busy. When the provider fails, the last
     * blocks stay.
     *
     * @throws CalendarAccessRejectedException
     * @throws CalendarUnavailableException
     */
    public function execute(MemberId $memberId, DateTimeImmutable $now): void
    {
        $until = $this->blocks->horizon($now);

        $this->access->use($memberId, $now, fn (string $token) => $this->blocks->replace(
            $memberId,
            $this->busyTimes->between($token, $now, $until),
        ));
    }
}
