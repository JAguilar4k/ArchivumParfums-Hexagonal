<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Application\DTOs;

/** One waiting list entry as the customer reads it, with the names of the store, the service and the person. */
final readonly class WaitlistEntryView
{
    /** @param array{id: string, status: string, startsAt: string, endsAt: string, memberId: string, memberName: string}|null $appointment */
    public function __construct(
        public string $id,
        public string $businessId,
        public string $businessName,
        public string $businessSlug,
        public string $serviceId,
        public string $serviceName,
        public string $date,
        public ?string $timeWindow,
        public ?string $memberId,
        public ?string $memberName,
        public string $status,
        public ?string $offerExpiresAt,
        public ?array $appointment,
    ) {}
}
