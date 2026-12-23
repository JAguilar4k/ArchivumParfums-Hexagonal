<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\DTOs;

use DateTimeImmutable;
use Src\Scheduling\Calendar\Domain\Entities\CalendarConnection;

/** What a person sees of their connection; it never carries the tokens. */
final readonly class CalendarConnectionView
{
    public function __construct(
        public bool $connected,
        public ?DateTimeImmutable $connectedAt,
        public bool $needsReconnection,
    ) {}

    public static function of(?CalendarConnection $connection): self
    {
        return new self($connection !== null, $connection?->connectedAt, $connection?->needsReconnection() ?? false);
    }
}
