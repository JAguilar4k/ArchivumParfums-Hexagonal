<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Application\UseCases;

use DateTimeImmutable;
use Src\Scheduling\Appointments\Domain\Contracts\AppointmentRepository;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentId;
use Src\Scheduling\Waitlist\Domain\Contracts\WaitlistEntryRepository;
use Src\Scheduling\Waitlist\Domain\ValueObjects\WaitlistEntryId;
use Src\Scheduling\Waitlist\Domain\ValueObjects\WaitlistEntryStatus;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class ExpireWaitlistOffer
{
    public function __construct(
        private AppointmentRepository $appointments,
        private WaitlistEntryRepository $entries,
        private OfferFreedSlot $offerFreedSlot,
        private TransactionRunner $transaction,
    ) {}

    /** Expire an offer nobody accepted and offer its slot to the next customer. Running it again changes nothing. */
    public function execute(AppointmentId $heldAppointmentId, DateTimeImmutable $now): void
    {
        $this->transaction->run(function () use ($heldAppointmentId, $now): void {
            $entryId = $this->appointments->find($heldAppointmentId)?->waitlistEntryId;

            // The lock makes an acceptance (#153) of the same entry wait for this transaction, or this one wait for it.
            $entry = $entryId === null ? null : $this->entries->findForUpdate(new WaitlistEntryId($entryId));

            if ($entry === null || $entry->status() !== WaitlistEntryStatus::Offered || $now < $entry->offerExpiresAt()) {
                return;
            }

            if (! $this->appointments->expireHeld($heldAppointmentId, $now)) {
                return;
            }

            $entry->expire($now);
            $this->entries->save($entry);

            $this->offerFreedSlot->execute($heldAppointmentId, $now);
        });
    }
}
