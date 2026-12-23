<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\UseCases;

use DateTimeImmutable;
use SensitiveParameter;
use Src\Scheduling\Calendar\Application\Contracts\AuthorizationStates;
use Src\Scheduling\Calendar\Application\Contracts\BusyTimesRefresh;
use Src\Scheduling\Calendar\Application\Contracts\CalendarMembers;
use Src\Scheduling\Calendar\Application\DTOs\CalendarConnectionView;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarAuthorization;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarConnectionRepository;
use Src\Scheduling\Calendar\Domain\Entities\CalendarConnection;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarAccessRejectedException;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;
use Src\Scheduling\Calendar\Domain\Exceptions\InvalidCalendarStateException;

final readonly class ConnectCalendar
{
    public function __construct(
        private CalendarMembers $members,
        private AuthorizationStates $states,
        private CalendarAuthorization $authorization,
        private CalendarConnectionRepository $connections,
        private BusyTimesRefresh $busyTimes,
    ) {}

    /**
     * Connect the calendar of the person of the session with the code the provider gave them. The state is used up
     * before the provider is asked, so neither a repeated request nor a rejected code can use it again.
     *
     * @throws InvalidCalendarStateException
     * @throws CalendarAccessRejectedException
     * @throws CalendarUnavailableException
     */
    public function execute(string $userId, #[SensitiveParameter] string $code, string $state, DateTimeImmutable $now): CalendarConnectionView
    {
        $memberId = $this->members->attending($userId);

        if (! $this->states->consume($memberId, $state)) {
            throw InvalidCalendarStateException::create();
        }

        $connection = CalendarConnection::create($memberId, $this->authorization->exchange($code), $now);
        $this->connections->save($connection);
        $this->busyTimes->request($memberId);

        return CalendarConnectionView::of($connection);
    }
}
