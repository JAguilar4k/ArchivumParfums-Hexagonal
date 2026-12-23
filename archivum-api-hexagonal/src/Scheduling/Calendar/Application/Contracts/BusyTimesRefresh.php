<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\Contracts;

use Src\Shared\Domain\ValueObjects\MemberId;

interface BusyTimesRefresh
{
    /** Ask for the busy times of that person to be read again soon, without waiting for them. */
    public function request(MemberId $memberId): void;
}
