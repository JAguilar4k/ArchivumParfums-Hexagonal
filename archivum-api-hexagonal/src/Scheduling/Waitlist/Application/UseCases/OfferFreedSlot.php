<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Application\UseCases;

use DateTimeImmutable;
use DateTimeZone;
use Src\Businesses\Members\Domain\Contracts\MemberRepository;
use Src\Businesses\Profile\Domain\Contracts\BusinessRepository;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentEvents;
use Src\Scheduling\Appointments\Application\Contracts\BookingCatalog;
use Src\Scheduling\Appointments\Domain\Contracts\AppointmentRepository;
use Src\Scheduling\Appointments\Domain\Entities\Appointment;
use Src\Scheduling\Appointments\Domain\Events\AppointmentChanged;
use Src\Scheduling\Appointments\Domain\Exceptions\AppointmentSlotTakenException;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentChange;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentId;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentStatus;
use Src\Scheduling\Appointments\Domain\ValueObjects\CustomerId;
use Src\Scheduling\Availability\Application\Contracts\AvailabilityReader;
use Src\Scheduling\Services\Domain\Contracts\ServiceRepository;
use Src\Scheduling\Services\Domain\ValueObjects\ServiceId as CatalogServiceId;
use Src\Scheduling\Shared\Domain\ValueObjects\Weekday;
use Src\Scheduling\Waitlist\Application\Contracts\WaitlistOfferDeadlines;
use Src\Scheduling\Waitlist\Application\Exceptions\WaitlistEntryNoLongerWaitingException;
use Src\Scheduling\Waitlist\Domain\Contracts\WaitlistEntryRepository;
use Src\Scheduling\Waitlist\Domain\ValueObjects\AppointmentId as OfferedAppointmentId;
use Src\Scheduling\Waitlist\Domain\ValueObjects\ServiceId;
use Src\Shared\Domain\Contracts\CustomerNotifier;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\ValueObjects\CustomerNotice;

final readonly class OfferFreedSlot
{
    public function __construct(
        private AppointmentRepository $appointments,
        private WaitlistEntryRepository $entries,
        private BusinessRepository $businesses,
        private MemberRepository $members,
        private AvailabilityReader $availability,
        private WaitlistOfferDeadlines $deadlines,
        private TransactionRunner $transaction,
        private ServiceRepository $services,
        private BookingCatalog $catalog,
        private CustomerNotifier $notifier,
        private AppointmentEvents $events,
    ) {}

    /** Offer the exact range of a cancelled appointment or an expired hold in the current business. */
    public function execute(AppointmentId $freedAppointmentId, DateTimeImmutable $now): void
    {
        $freed = $this->appointments->find($freedAppointmentId);
        if ($freed === null || ! in_array($freed->status(), [AppointmentStatus::Cancelled, AppointmentStatus::Expired], true)
            || $freed->startsAt()->modify('-1 hour') <= $now) {
            return;
        }

        $store = $this->businesses->find($freed->businessId);
        $member = $this->members->find($freed->memberId, $freed->businessId);
        if ($store === null || $member === null || ! $member->isActive || ! $member->attendsAppointments) {
            return;
        }

        $timezone = new DateTimeZone($store->timezone->value);
        $localStart = $freed->startsAt()->setTimezone($timezone);
        $hours = $this->availability->businessHours(Weekday::from((int) $localStart->format('N')));
        $closingTime = $hours[array_key_last($hours)]->end ?? null;
        $service = new ServiceId($freed->serviceId->value);

        foreach ($this->entries->waitingFor($service, $localStart->format('Y-m-d'), $freed->memberId) as $entry) {
            if (! $entry->isWaitingOn($now, $timezone)
                || ! $entry->isCompatibleWith($service, $freed->memberId, $freed->startsAt(), $timezone, $closingTime)) {
                continue;
            }

            $id = $this->appointments->nextId();
            if (! $entry->offer(new OfferedAppointmentId($id->value), $freed->startsAt(), $now, $store->settings->waitlistHoldHours)) {
                return;
            }

            $deadline = $entry->offerExpiresAt();
            assert($deadline !== null);

            $held = Appointment::offer($id, $freed, new CustomerId($entry->customerId->value), $entry->id->value, $deadline);

            try {
                $this->transaction->run(function () use ($held, $entry, $deadline, $store, $timezone, $localStart): void {
                    $this->appointments->save($held);

                    if (! $this->entries->offerIfWaiting($entry)) {
                        throw new WaitlistEntryNoLongerWaitingException;
                    }

                    $this->deadlines->checkAt($held->id, $held->businessId, $deadline);
                    $this->events->publish(new AppointmentChanged($held->id->value, $held->businessId->value, AppointmentChange::Offered));
                    $this->notifier->schedule(CustomerNotice::WaitlistOffer, $held->businessId->value, $entry->customerId->value, $entry->id->value, [
                        'service' => $this->services->findById(new CatalogServiceId($held->serviceId->value))->name ?? '',
                        'starts_at' => $localStart->format('d/m/Y H:i'),
                        'person' => $this->catalog->person($held->memberId)->name ?? '',
                        'place' => $store->appointmentPlace->value ?? '',
                        'deadline' => $deadline->setTimezone($timezone)->format('d/m/Y H:i'),
                    ]);
                });
            } catch (WaitlistEntryNoLongerWaitingException) {
                continue;
            } catch (AppointmentSlotTakenException) {
                return;
            }

            return;
        }
    }
}
