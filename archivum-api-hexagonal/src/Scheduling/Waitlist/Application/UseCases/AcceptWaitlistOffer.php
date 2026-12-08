<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Application\UseCases;

use DateTimeImmutable;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentEvents;
use Src\Scheduling\Appointments\Application\UseCases\ScheduleAppointmentReminders;
use Src\Scheduling\Appointments\Domain\Contracts\AppointmentRepository;
use Src\Scheduling\Appointments\Domain\Events\AppointmentChanged;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentChange;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentId;
use Src\Scheduling\Waitlist\Application\Contracts\CustomerWaitlistEntries;
use Src\Scheduling\Waitlist\Application\DTOs\WaitlistEntryView;
use Src\Scheduling\Waitlist\Domain\Contracts\WaitlistEntryRepository;
use Src\Scheduling\Waitlist\Domain\Exceptions\WaitlistEntryNotFoundException;
use Src\Scheduling\Waitlist\Domain\Exceptions\WaitlistOfferException;
use Src\Scheduling\Waitlist\Domain\ValueObjects\WaitlistEntryId;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class AcceptWaitlistOffer
{
    public function __construct(
        private WaitlistEntryRepository $entries,
        private AppointmentRepository $appointments,
        private CustomerWaitlistEntries $views,
        private TransactionRunner $transaction,
        private ScheduleAppointmentReminders $reminders,
        private AppointmentEvents $events,
    ) {}

    /** Confirm the held appointment without checking availability again, because the hold already blocks the slot (R21). */
    public function execute(string $entryId, string $userId, DateTimeImmutable $now): WaitlistEntryView
    {
        $this->transaction->run(function () use ($entryId, $userId, $now): void {
            $entry = $this->entries->findForCustomerForUpdate(new WaitlistEntryId($entryId), $userId)
                ?? throw new WaitlistEntryNotFoundException('problems.no-encontrado.detail');

            $entry->accept($now);

            $appointmentId = new AppointmentId((string) $entry->offeredAppointmentId()?->value);

            // The expiration of the offer may have won the race after the entry was read.
            if (! $this->appointments->confirmHeld($appointmentId, $now)) {
                throw new WaitlistOfferException('scheduling.waitlist.offer_expired');
            }

            $appointment = $this->appointments->find($appointmentId)
                ?? throw new WaitlistOfferException('scheduling.waitlist.offer_expired');
            $this->reminders->execute($appointment, $now);
            $this->entries->save($entry);
            $this->events->publish(new AppointmentChanged($appointment->id->value, $appointment->businessId->value, AppointmentChange::Accepted));
        });

        return $this->views->find($entryId, $userId) ?? throw new WaitlistEntryNotFoundException('problems.no-encontrado.detail');
    }
}
