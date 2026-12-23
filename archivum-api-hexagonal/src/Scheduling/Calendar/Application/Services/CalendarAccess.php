<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\Services;

use DateTimeImmutable;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarAuthorization;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarConnectionRepository;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarAccessRejectedException;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;
use Src\Shared\Domain\ValueObjects\MemberId;

/** Gives the use cases of the queue an access token that works. */
final readonly class CalendarAccess
{
    public function __construct(private CalendarConnectionRepository $connections, private CalendarAuthorization $authorization) {}

    /**
     * Run an operation with the access token of that person, once more with a new token when the provider no longer
     * takes the one that was stored. Answers false, without running it, when there is no connection to use.
     *
     * @param  callable(string): void  $operation
     *
     * @throws CalendarAccessRejectedException
     * @throws CalendarUnavailableException
     */
    public function use(MemberId $memberId, DateTimeImmutable $now, callable $operation): bool
    {
        $token = $this->tokenOf($memberId, $now);

        if ($token === null) {
            return false;
        }

        try {
            $operation($token);

            return true;
        } catch (CalendarAccessRejectedException) {
            $renewed = $this->tokenOf($memberId, $now, renew: true);
        }

        if ($renewed === null) {
            return false;
        }

        $operation($renewed);

        return true;
    }

    /**
     * The access token of the calendar of that person, renewed when it is about to expire, or null when there is no
     * connection to use. A refresh token the provider rejects leaves the connection marked to connect again.
     *
     * @throws CalendarUnavailableException
     */
    public function tokenOf(MemberId $memberId, DateTimeImmutable $now, bool $renew = false): ?string
    {
        $connection = $this->connections->find($memberId);

        if ($connection === null || $connection->needsReconnection()) {
            return null;
        }

        if (! $renew && ! $connection->needsRenewal($now)) {
            return $connection->tokens()->accessToken;
        }

        try {
            $connection->renew($this->authorization->renew($connection->tokens()));
        } catch (CalendarAccessRejectedException) {
            $connection->requireReconnection($now);
        }

        $this->connections->save($connection);

        return $connection->needsReconnection() ? null : $connection->tokens()->accessToken;
    }
}
