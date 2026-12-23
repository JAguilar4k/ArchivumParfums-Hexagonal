<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\Contracts;

use Src\Shared\Domain\ValueObjects\MemberId;

interface CalendarMembers
{
    /** The person of the staff behind the account, who must attend appointments; anyone else is forbidden. */
    public function attending(string $userId): MemberId;
}
