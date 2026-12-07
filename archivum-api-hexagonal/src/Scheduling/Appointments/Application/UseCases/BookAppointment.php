<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Application\UseCases;

use DateTimeImmutable;
use DateTimeZone;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentCustomers;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentEvents;
use Src\Scheduling\Appointments\Application\Contracts\BookingAgenda;
use Src\Scheduling\Appointments\Application\Contracts\BookingCatalog;
use Src\Scheduling\Appointments\Application\DTOs\BookAppointmentCommand;
use Src\Scheduling\Appointments\Application\DTOs\BookedAppointment;
use Src\Scheduling\Appointments\Application\DTOs\PersonOption;
use Src\Scheduling\Appointments\Domain\Contracts\AppointmentRepository;
use Src\Scheduling\Appointments\Domain\Contracts\TestablePerfumes;
use Src\Scheduling\Appointments\Domain\Entities\Appointment;
use Src\Scheduling\Appointments\Domain\Events\AppointmentChanged;
use Src\Scheduling\Appointments\Domain\Exceptions\AppointmentSlotTakenException;
use Src\Scheduling\Appointments\Domain\Exceptions\PerfumesNotTestableException;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentChange;
use Src\Scheduling\Appointments\Domain\ValueObjects\BookingWindow;
use Src\Scheduling\Appointments\Domain\ValueObjects\CustomerId;
use Src\Scheduling\Appointments\Domain\ValueObjects\PerfumeId;
use Src\Scheduling\Appointments\Domain\ValueObjects\ServiceId;
use Src\Scheduling\Availability\Application\DTOs\AvailablePerson;
use Src\Scheduling\Availability\Application\DTOs\AvailableSlot;
use Src\Scheduling\Availability\Application\UseCases\GetAvailability;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Contracts\CustomerNotifier;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\CustomerNotice;
use Src\Shared\Domain\ValueObjects\MemberId;

/**
 * Book a trial appointment of a customer (R12, R13, R15): the slot is checked against the real availability of #61, the
 * person without one is the least busy of the slot, and the exclusion constraint of #59 is the one that finally
 * refuses a second appointment on the same slot.
 */
final readonly class BookAppointment
{
    /** Receive the repository, the ports of the store and the use case that calculates the availability. */
    public function __construct(
        private AppointmentRepository $appointments,
        private BookingCatalog $catalog,
        private TestablePerfumes $testablePerfumes,
        private BookingAgenda $agenda,
        private AppointmentCustomers $customers,
        private GetAvailability $availability,
        private BusinessContext $business,
        private TransactionRunner $transaction,
        private CustomerNotifier $notifier,
        private ScheduleAppointmentReminders $reminders,
        private AppointmentEvents $events,
    ) {}

    /**
     * Book the appointment and answer it as the API shows it. The customer record the account gets in the store and the
     * appointment are written in one transaction, so a booking that loses its slot as it is saved leaves no customer
     * behind.
     *
     * @throws InvalidValueException when a field of the request is not bookable
     * @throws AppointmentSlotTakenException when the slot is no longer free
     */
    public function execute(BookAppointmentCommand $command): BookedAppointment
    {
        $terms = $this->catalog->terms();
        $zone = new DateTimeZone($terms->timezone);
        $now = new DateTimeImmutable('now', $zone);
        $window = BookingWindow::of($now, $terms->minimumNoticeHours, $terms->bookingHorizonDays, $zone);
        $startsAt = BookingWindow::startFrom($command->startsAt);
        $day = $window->dayOf($startsAt);

        $window->assertAllows($startsAt);

        $serviceId = $this->serviceId($command->serviceId);
        $service = $this->catalog->service($serviceId);

        if ($service === null) {
            throw new InvalidValueException('scheduling.booking.service_unavailable');
        }

        $person = $command->memberId === null
            ? null
            : $this->catalog->person($this->memberId($command->memberId));

        if ($command->memberId !== null && $person === null) {
            throw new InvalidValueException('scheduling.booking.person_unavailable');
        }

        $perfumes = $this->perfumes($command->perfumes, $service->maxPerfumes);
        $slot = $this->slot($service->id, $day, $command->memberId, $startsAt);
        $person ??= $this->leastBusy($slot->people, $day);

        $appointment = $this->transaction->run(function () use ($command, $service, $person, $startsAt, $perfumes, $zone, $now): Appointment {
            $appointment = Appointment::book(
                $this->appointments->nextId(),
                $this->business->current(),
                new ServiceId($service->id),
                $this->customer($command),
                new MemberId($person->id),
                $startsAt,
                $service->durationMinutes,
                $service->bufferMinutes,
                array_map(fn (string $id): PerfumeId => new PerfumeId($id), array_keys($perfumes)),
                $service->maxPerfumes,
            );

            $this->appointments->save($appointment);
            $this->reminders->execute($appointment, $now);
            $this->events->publish(new AppointmentChanged($appointment->id->value, $appointment->businessId->value, AppointmentChange::Booked));

            $this->notifier->schedule(
                CustomerNotice::AppointmentBooked,
                $appointment->businessId->value,
                $appointment->customerId->value,
                $appointment->id->value,
                ['starts_at' => $appointment->startsAt()->setTimezone($zone)->format('d/m/Y H:i')],
            );

            return $appointment;
        });

        return new BookedAppointment(
            $appointment->id->value,
            $appointment->status()->value,
            $service->id,
            $service->name,
            $person->id,
            $person->name,
            $appointment->startsAt()->setTimezone($zone),
            $appointment->endsAt()->setTimezone($zone),
            $this->catalog->appointmentPlace(),
            array_map(
                fn (string $id, string $name): array => ['id' => $id, 'name' => $name],
                array_keys($perfumes),
                array_values($perfumes),
            ),
        );
    }

    /**
     * The customer the appointment belongs to: the record the panel chose, which must be of the store, or the record
     * of the account of the session, created the first time that account books here.
     *
     * @throws InvalidValueException when the panel named a customer of another store
     */
    private function customer(BookAppointmentCommand $command): CustomerId
    {
        if ($command->customerId !== null) {
            return $this->customers->ofStore($command->customerId)
                ?? throw new InvalidValueException('scheduling.booking.customer_unavailable');
        }

        return $this->customers->findOrCreate((string) $command->userId);
    }

    /**
     * The slot of the availability that starts exactly when the customer asked.
     *
     * @throws AppointmentSlotTakenException when the availability does not offer that start
     */
    private function slot(string $serviceId, DateTimeImmutable $day, ?string $memberId, DateTimeImmutable $startsAt): AvailableSlot
    {
        foreach ($this->availability->execute($serviceId, $day->format('Y-m-d'), $memberId) as $slot) {
            if ($slot->startsAt->getTimestamp() === $startsAt->getTimestamp()) {
                return $slot;
            }
        }

        throw AppointmentSlotTakenException::create();
    }

    /**
     * The person of the slot with the fewest appointments that day (R15); a tie keeps the one who comes first by name.
     *
     * @param  list<AvailablePerson>  $people
     *
     * @throws AppointmentSlotTakenException when the slot lists no person at all
     */
    private function leastBusy(array $people, DateTimeImmutable $day): PersonOption
    {
        $counts = $this->agenda->countsFor(
            $day,
            $day->modify('+1 day'),
            array_map(fn (AvailablePerson $person): string => $person->id, $people),
        );

        $chosen = null;
        $least = PHP_INT_MAX;

        foreach ($people as $person) {
            $count = $counts[$person->id] ?? 0;

            if ($count < $least) {
                $chosen = $person;
                $least = $count;
            }
        }

        return $chosen === null
            ? throw AppointmentSlotTakenException::create()
            : new PersonOption($chosen->id, $chosen->name);
    }

    /**
     * The perfumes the appointment tries, in the order the customer chose, refusing repeats and too many of them.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     *
     * @throws InvalidValueException when a perfume is repeated, missing or inactive in the store
     * @throws PerfumesNotTestableException when a perfume has no ml available in an open bottle of the store (R12)
     */
    private function perfumes(array $ids, int $maxPerfumes): array
    {
        $unique = array_values(array_unique($ids));

        if (count($unique) !== count($ids)) {
            throw new InvalidValueException('scheduling.appointment.repeated_perfume');
        }

        if (count($unique) > $maxPerfumes) {
            throw new InvalidValueException('scheduling.appointment.too_many_perfumes', ['max' => $maxPerfumes]);
        }

        $available = $this->catalog->perfumes($unique);

        if (count($available) !== count($unique)) {
            throw new InvalidValueException('scheduling.booking.perfume_unavailable');
        }

        $missing = array_keys(array_diff($unique, $this->testablePerfumes->among($unique)));

        if ($missing !== []) {
            throw PerfumesNotTestableException::at($missing);
        }

        $ordered = [];

        foreach ($unique as $id) {
            $ordered[$id] = $available[$id];
        }

        return $ordered;
    }

    /** @throws InvalidValueException */
    private function serviceId(string $serviceId): ServiceId
    {
        try {
            return new ServiceId($serviceId);
        } catch (InvalidValueException) {
            throw new InvalidValueException('scheduling.booking.service_unavailable');
        }
    }

    /** @throws InvalidValueException */
    private function memberId(string $memberId): MemberId
    {
        try {
            return new MemberId($memberId);
        } catch (InvalidValueException) {
            throw new InvalidValueException('scheduling.booking.person_unavailable');
        }
    }
}
