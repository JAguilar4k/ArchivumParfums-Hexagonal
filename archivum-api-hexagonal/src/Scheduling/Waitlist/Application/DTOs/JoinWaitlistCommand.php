<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Application\DTOs;

final readonly class JoinWaitlistCommand
{
    public function __construct(
        public string $userId,
        public string $serviceId,
        public string $date,
        public ?string $timeWindow,
        public ?string $memberId,
    ) {}
}
