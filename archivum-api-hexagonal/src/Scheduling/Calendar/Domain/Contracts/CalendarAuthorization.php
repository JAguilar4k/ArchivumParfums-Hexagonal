<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Domain\Contracts;

use SensitiveParameter;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarAccessRejectedException;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;
use Src\Scheduling\Calendar\Domain\ValueObjects\CalendarTokens;

interface CalendarAuthorization
{
    /**
     * Address where the person allows the access to their events and to their busy times, and nothing else.
     *
     * @throws CalendarUnavailableException when the installation has no credentials of the provider
     */
    public function urlFor(string $state): string;

    /**
     * Change the code the provider gave to the person for the credentials of their calendar.
     *
     * @throws CalendarAccessRejectedException when the code is not valid or the person did not allow every permission
     * @throws CalendarUnavailableException
     */
    public function exchange(#[SensitiveParameter] string $code): CalendarTokens;

    /**
     * Renew the access token with the refresh token.
     *
     * @throws CalendarAccessRejectedException when the provider no longer accepts the refresh token
     * @throws CalendarUnavailableException
     */
    public function renew(CalendarTokens $tokens): CalendarTokens;

    /**
     * Revoke the access. Credentials the provider already rejects count as revoked.
     *
     * @throws CalendarUnavailableException
     */
    public function revoke(CalendarTokens $tokens): void;
}
