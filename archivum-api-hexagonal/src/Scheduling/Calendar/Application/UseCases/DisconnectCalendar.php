<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\UseCases;

use Src\Scheduling\Calendar\Application\Contracts\CalendarBlocks;
use Src\Scheduling\Calendar\Application\Contracts\CalendarMembers;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarAuthorization;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarConnectionRepository;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class DisconnectCalendar
{
    public function __construct(
        private CalendarMembers $members,
        private CalendarConnectionRepository $connections,
        private CalendarAuthorization $authorization,
        private CalendarBlocks $blocks,
        private TransactionRunner $transaction,
    ) {}

    /**
     * Revoke the access to the calendar of the person of the session and forget it, with the blocks it left in the agenda. When the provider does not answer,
     * the connection stays, so the person can try again instead of leaving an access alive that nobody can revoke.
     *
     * @throws CalendarUnavailableException
     */
    public function execute(string $userId): void
    {
        $memberId = $this->members->attending($userId);
        $connection = $this->connections->find($memberId);

        if ($connection === null) {
            return;
        }

        $this->authorization->revoke($connection->tokens());
        // The connection goes first: a reading in progress holds its row, and its blocks are cleared once it ends.
        $this->transaction->run(function () use ($memberId): void {
            $this->connections->delete($memberId);
            $this->blocks->clear($memberId);
        });
    }
}
