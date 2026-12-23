<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\UseCases;

use Src\Scheduling\Calendar\Application\Contracts\AuthorizationStates;
use Src\Scheduling\Calendar\Application\Contracts\CalendarMembers;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarAuthorization;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;

final readonly class RequestCalendarAuthorization
{
    public function __construct(
        private CalendarMembers $members,
        private AuthorizationStates $states,
        private CalendarAuthorization $authorization,
    ) {}

    /**
     * Answer the address where the person of the session allows the access to their own calendar.
     *
     * @throws CalendarUnavailableException
     */
    public function execute(string $userId): string
    {
        return $this->authorization->urlFor($this->states->issue($this->members->attending($userId)));
    }
}
