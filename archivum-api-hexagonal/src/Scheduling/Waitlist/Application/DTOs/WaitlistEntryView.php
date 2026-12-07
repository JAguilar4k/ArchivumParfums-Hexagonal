<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Application\DTOs;

final readonly class WaitlistEntryView
{
    /** @param array{id: string, startsAt: string, endsAt: string, memberId: string}|null $heldAppointment */
    public function __construct(
        public string $id,
        public string $businessId,
        public string $serviceId,
        public string $date,
        public ?string $timeWindow,
        public ?string $memberId,
        public string $status,
        public ?string $offerExpiresAt = null,
        public ?array $heldAppointment = null,
    ) {}
}
