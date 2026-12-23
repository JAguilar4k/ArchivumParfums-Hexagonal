<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\Contracts;

use DateTimeImmutable;
use Src\Scheduling\Calendar\Domain\ValueObjects\BusyTime;
use Src\Shared\Domain\ValueObjects\MemberId;

/** The blocks of the agenda that come from the calendar of each person; the ones made by hand are never touched. */
interface CalendarBlocks
{
    /** The end of the last day customers can book, which is as far as the blocks go. */
    public function horizon(DateTimeImmutable $now): DateTimeImmutable;

    /**
     * Leave these ranges as the only blocks of the calendar of that person, all at once. It does nothing when the
     * calendar was disconnected in the meantime.
     *
     * @param  list<BusyTime>  $busyTimes
     */
    public function replace(MemberId $memberId, array $busyTimes): void;

    public function clear(MemberId $memberId): void;
}
