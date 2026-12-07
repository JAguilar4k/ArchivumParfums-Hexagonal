<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Application\Contracts;

use Src\Scheduling\Waitlist\Application\DTOs\WaitlistEntryView;

interface CustomerWaitlistEntries
{
    /** @return list<WaitlistEntryView> */
    public function of(string $userId): array;

    public function find(string $entryId, string $userId): ?WaitlistEntryView;
}
