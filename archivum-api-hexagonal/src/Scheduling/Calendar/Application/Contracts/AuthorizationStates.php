<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\Contracts;

use Src\Shared\Domain\ValueObjects\MemberId;

interface AuthorizationStates
{
    /** Issue an unguessable state for one authorization of that person. */
    public function issue(MemberId $memberId): string;

    /** Use the state up; false when it is not of that person, it expired or it was already used. */
    public function consume(MemberId $memberId, string $state): bool;
}
