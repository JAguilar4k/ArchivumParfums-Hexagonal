<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Application\UseCases;

use DateTimeImmutable;
use Src\Scheduling\Calendar\Application\Contracts\BusyTimesRefresh;
use Src\Scheduling\Calendar\Application\Contracts\CalendarAppointments;
use Src\Scheduling\Calendar\Application\DTOs\CalendarAppointment;
use Src\Scheduling\Calendar\Application\DTOs\CalendarAppointmentState;
use Src\Scheduling\Calendar\Application\Services\CalendarAccess;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarEvents;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarAccessRejectedException;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;

final readonly class SyncAppointmentEvent
{
    public function __construct(
        private CalendarAppointments $appointments,
        private CalendarAccess $access,
        private CalendarEvents $events,
        private BusyTimesRefresh $busyTimes,
    ) {}

    /**
     * Leave the event of the appointment as the appointment is now, whatever change asked for it, so the order in which
     * the jobs run does not matter. The appointment is read again afterwards: when it changed while Google answered,
     * the event is written again.
     *
     * @throws CalendarAccessRejectedException
     * @throws CalendarUnavailableException
     */
    public function execute(string $appointmentId, DateTimeImmutable $now): void
    {
        $appointment = $this->appointments->find($appointmentId);

        while ($appointment !== null && $this->apply($appointmentId, $appointment, $now)) {
            $current = $this->appointments->find($appointmentId);

            if ($appointment->sameAs($current)) {
                return;
            }

            $appointment = $current;
        }
    }

    /**
     * Whether the calendar of the person was written.
     *
     * @throws CalendarAccessRejectedException
     * @throws CalendarUnavailableException
     */
    private function apply(string $appointmentId, CalendarAppointment $appointment, DateTimeImmutable $now): bool
    {
        if ($appointment->state === CalendarAppointmentState::Untouched) {
            return false;
        }

        $active = $appointment->state === CalendarAppointmentState::Active;
        $event = $appointment->event;
        $written = $this->access->use($appointment->memberId, $now, fn (string $token) => $active
            ? $this->events->put($token, $event)
            : $this->events->delete($token, $event->id));

        if ($written && $appointment->hasEvent !== $active) {
            $this->appointments->keepEvent($appointmentId, $active ? $event->id : null);
        }

        // The blocks still hold the range the event left, so they are read again instead of waiting for the schedule.
        if ($written && $appointment->hasEvent) {
            $this->busyTimes->request($appointment->memberId);
        }

        return $written;
    }
}
