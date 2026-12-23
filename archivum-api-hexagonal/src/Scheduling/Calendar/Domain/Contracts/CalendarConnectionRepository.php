<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Domain\Contracts;

use Src\Scheduling\Calendar\Domain\Entities\CalendarConnection;
use Src\Shared\Domain\ValueObjects\MemberId;

interface CalendarConnectionRepository
{
    /** Find the connection of a person of the business of the context. */
    public function find(MemberId $memberId): ?CalendarConnection;

    /** Store the connection of the person, over the one they had. */
    public function save(CalendarConnection $connection): void;

    public function delete(MemberId $memberId): void;
}
