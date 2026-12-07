<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Application\UseCases;

use DateTimeImmutable;
use DateTimeZone;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentReminders;
use Src\Scheduling\Appointments\Application\Contracts\BookingCatalog;
use Src\Scheduling\Appointments\Application\Contracts\CustomerAppointments;
use Src\Scheduling\Appointments\Domain\Contracts\AppointmentRepository;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentId;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentReminderType;
use Src\Shared\Domain\Contracts\CustomerNotifier;
use Src\Shared\Domain\ValueObjects\CustomerNotice;

final readonly class SendAppointmentReminder
{
    public function __construct(
        private AppointmentReminders $reminders,
        private AppointmentRepository $appointments,
        private CustomerAppointments $views,
        private BookingCatalog $catalog,
        private CustomerNotifier $notifier,
    ) {}

    public function execute(
        string $id,
        string $appointmentId,
        AppointmentReminderType $type,
        DateTimeImmutable $expectedStart,
        DateTimeImmutable $now,
    ): void {
        if (! $this->reminders->lockDue($id, $appointmentId, $type, $expectedStart, $now)) {
            return;
        }

        $appointment = $this->appointments->find(new AppointmentId($appointmentId));
        $view = $this->views->viewOf($appointmentId);
        if ($appointment === null || $view === null) {
            return;
        }

        $timezone = new DateTimeZone($this->catalog->terms()->timezone);
        $this->notifier->schedule(
            $type === AppointmentReminderType::First ? CustomerNotice::AppointmentReminderFirst : CustomerNotice::AppointmentReminderSecond,
            $appointment->businessId->value,
            $appointment->customerId->value,
            $appointmentId,
            [
                'reminder_id' => $id,
                'expected_start' => $expectedStart->format(DATE_ATOM),
                'service' => $view->serviceName,
                'starts_at' => $view->startsAt->setTimezone($timezone)->format('d/m/Y H:i'),
                'place' => $view->place ?? '',
                'perfumes' => implode(', ', array_filter(array_column($view->perfumes, 'name'))),
            ],
        );
        $this->reminders->markSent($id, $now);
    }
}
