<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Domain\ValueObjects;

use DateTimeImmutable;

/** The event of one appointment. It says what to do, where and with what, and never who the customer is. */
final readonly class CalendarEvent
{
    /** @param  list<string>  $perfumes  Perfumes to take to the appointment. */
    public function __construct(
        public string $id,
        public string $title,
        public ?string $place,
        public array $perfumes,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
    ) {}

    /**
     * The identity of the event of an appointment, always the same, so a repeated job finds the event it already made.
     * Google takes identities of its clients in base32hex (0-9 and a-v), which every hexadecimal digit belongs to.
     */
    public static function idFor(string $appointmentId): string
    {
        return strtolower(str_replace('-', '', $appointmentId));
    }
}
