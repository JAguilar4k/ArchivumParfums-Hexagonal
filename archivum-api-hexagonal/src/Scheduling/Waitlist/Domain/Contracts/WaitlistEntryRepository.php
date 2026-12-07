<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Domain\Contracts;

use Src\Scheduling\Waitlist\Domain\Entities\WaitlistEntry;
use Src\Scheduling\Waitlist\Domain\ValueObjects\ServiceId;
use Src\Scheduling\Waitlist\Domain\ValueObjects\WaitlistEntryId;
use Src\Shared\Domain\ValueObjects\MemberId;

interface WaitlistEntryRepository
{
    /** Reserve the identifier of the next entry before it is built. */
    public function nextId(): WaitlistEntryId;

    /** Find an entry of the business of the context. */
    public function find(WaitlistEntryId $id): ?WaitlistEntry;

    /** Lock an entry of the business of the context. */
    public function findForUpdate(WaitlistEntryId $id): ?WaitlistEntry;

    /** Lock an entry owned by the account in the business of the context. */
    public function findForCustomerForUpdate(WaitlistEntryId $id, string $userId): ?WaitlistEntry;

    /** @return list<WaitlistEntry> Entries for the slot's service, local date and person, in registration order. */
    public function waitingFor(ServiceId $serviceId, string $date, MemberId $memberId): array;

    /** Persist the offer only if the entry is still waiting. */
    public function offerIfWaiting(WaitlistEntry $entry): bool;

    public function save(WaitlistEntry $entry): void;
}
