<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Domain\ValueObjects;

use DateTimeImmutable;

/** A range in which the person has something in their calendar; the provider never says what. */
final readonly class BusyTime
{
    public function __construct(public DateTimeImmutable $startsAt, public DateTimeImmutable $endsAt) {}
}
