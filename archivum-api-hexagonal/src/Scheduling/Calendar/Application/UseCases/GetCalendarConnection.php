<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\UseCases;

use Src\Scheduling\Calendar\Application\Contracts\CalendarMembers;
use Src\Scheduling\Calendar\Application\DTOs\CalendarConnectionView;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarConnectionRepository;

final readonly class GetCalendarConnection
{
    public function __construct(private CalendarMembers $members, private CalendarConnectionRepository $connections) {}

    /** Tell the person of the session whether their calendar is connected. */
    public function execute(string $userId): CalendarConnectionView
    {
        return CalendarConnectionView::of($this->connections->find($this->members->attending($userId)));
    }
}
