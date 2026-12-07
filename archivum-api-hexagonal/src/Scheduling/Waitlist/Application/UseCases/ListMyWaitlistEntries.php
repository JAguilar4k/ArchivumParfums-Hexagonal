<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Application\UseCases;

use Src\Scheduling\Waitlist\Application\Contracts\CustomerWaitlistEntries;
use Src\Scheduling\Waitlist\Application\DTOs\WaitlistEntryView;

final readonly class ListMyWaitlistEntries
{
    public function __construct(private CustomerWaitlistEntries $entries) {}

    /** @return list<WaitlistEntryView> */
    public function execute(string $userId): array
    {
        return $this->entries->of($userId);
    }
}
