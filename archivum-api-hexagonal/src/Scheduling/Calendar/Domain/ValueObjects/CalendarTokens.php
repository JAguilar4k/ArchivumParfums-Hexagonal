<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Domain\ValueObjects;

use DateTimeImmutable;
use SensitiveParameter;

/** The credentials the provider gives to act on the calendar of one person. */
final readonly class CalendarTokens
{
    public function __construct(
        #[SensitiveParameter] public string $accessToken,
        #[SensitiveParameter] public string $refreshToken,
        public DateTimeImmutable $expiresAt,
    ) {}
}
