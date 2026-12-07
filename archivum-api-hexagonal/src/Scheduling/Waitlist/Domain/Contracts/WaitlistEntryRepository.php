<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Domain\Contracts;

use Src\Scheduling\Waitlist\Domain\Entities\WaitlistEntry;
use Src\Scheduling\Waitlist\Domain\ValueObjects\WaitlistEntryId;

interface WaitlistEntryRepository
{
    /** Reserve the identifier of the next entry before it is built. */
    public function nextId(): WaitlistEntryId;

    /** Find an entry of the business of the context. */
    public function find(WaitlistEntryId $id): ?WaitlistEntry;

    public function save(WaitlistEntry $entry): void;
}
