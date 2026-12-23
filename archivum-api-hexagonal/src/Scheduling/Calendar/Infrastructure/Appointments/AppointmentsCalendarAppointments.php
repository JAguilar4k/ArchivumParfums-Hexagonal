<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Appointments;

use Src\Scheduling\Appointments\Application\Contracts\CustomerAppointments;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentStatus;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Models\AppointmentModel;
use Src\Scheduling\Calendar\Application\Contracts\CalendarAppointments;
use Src\Scheduling\Calendar\Application\DTOs\CalendarAppointment;
use Src\Scheduling\Calendar\Application\DTOs\CalendarAppointmentState;
use Src\Scheduling\Calendar\Domain\ValueObjects\CalendarEvent;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\MemberId;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;

/** The appointments of the business of the context, each operation in its own short transaction. */
final readonly class AppointmentsCalendarAppointments implements CalendarAppointments
{
    public function __construct(
        private CustomerAppointments $appointments,
        private BusinessContext $business,
        private BusinessTransaction $transaction,
    ) {}

    public function find(string $appointmentId): ?CalendarAppointment
    {
        $businessId = $this->business->current()->value;

        return $this->transaction->run($businessId, function () use ($appointmentId, $businessId): ?CalendarAppointment {
            $view = $this->appointments->viewOf($appointmentId);

            if ($view === null) {
                return null;
            }

            $eventId = AppointmentModel::query()->where('business_id', $businessId)->whereKey($appointmentId)->value('google_event_id');

            return new CalendarAppointment(
                new MemberId($view->memberId),
                $this->state(AppointmentStatus::from($view->status), $eventId !== null),
                new CalendarEvent(
                    CalendarEvent::idFor($view->id),
                    $view->serviceName,
                    $view->place,
                    array_column($view->perfumes, 'name'),
                    $view->startsAt,
                    $view->endsAt,
                ),
                $eventId !== null,
            );
        });
    }

    public function keepEvent(string $appointmentId, ?string $eventId): void
    {
        $businessId = $this->business->current()->value;

        $this->transaction->run($businessId, fn () => AppointmentModel::query()
            ->where('business_id', $businessId)
            ->whereKey($appointmentId)
            ->update(['google_event_id' => $eventId]));
    }

    /**
     * An appointment that was confirmed and then cancelled asks for the deletion even without a stored event: the job
     * that created it may have stopped before storing it. An offer that expired never had one unless it was stored.
     */
    private function state(AppointmentStatus $status, bool $hasEvent): CalendarAppointmentState
    {
        return match ($status) {
            AppointmentStatus::Confirmed => CalendarAppointmentState::Active,
            AppointmentStatus::Cancelled => CalendarAppointmentState::Released,
            AppointmentStatus::Expired => $hasEvent ? CalendarAppointmentState::Released : CalendarAppointmentState::Untouched,
            default => CalendarAppointmentState::Untouched,
        };
    }
}
