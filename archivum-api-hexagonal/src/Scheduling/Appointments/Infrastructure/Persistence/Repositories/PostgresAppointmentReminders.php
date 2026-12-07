<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Persistence\Repositories;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentReminders;
use Src\Scheduling\Appointments\Domain\Entities\Appointment;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentReminderType;
use Src\Scheduling\Appointments\Infrastructure\Jobs\SendAppointmentReminderJob;
use Src\Shared\Domain\Contracts\AppointmentReminderDelivery;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class PostgresAppointmentReminders implements AppointmentReminderDelivery, AppointmentReminders
{
    public function __construct(private BusinessContext $business) {}

    public function deletePending(Appointment $appointment): void
    {
        $this->reminders()->where('appointment_id', $appointment->id->value)->whereNull('sent_at')->delete();
    }

    public function schedule(Appointment $appointment, AppointmentReminderType $type, DateTimeImmutable $at, DateTimeImmutable $until): void
    {
        $id = (string) Str::uuid7();
        $businessId = $this->business->current()->value;
        $created = DB::table('appointment_reminders')->insertOrIgnore([
            'id' => $id,
            'business_id' => $businessId,
            'appointment_id' => $appointment->id->value,
            'type' => $type->value,
            'send_at' => $at->format(DATE_ATOM),
            'send_until' => $until->format(DATE_ATOM),
        ]);

        if ($created === 1) {
            SendAppointmentReminderJob::dispatch($id, $appointment->id->value, $businessId, $type, $appointment->startsAt()->format(DATE_ATOM))
                ->delay($at)->afterCommit();
        }
    }

    public function lockDue(
        string $id,
        string $appointmentId,
        AppointmentReminderType $type,
        DateTimeImmutable $expectedStart,
        DateTimeImmutable $now,
    ): bool {
        $instant = $now->format('Y-m-d H:i:s.uP');

        return $this->lockAppointment($appointmentId, $expectedStart, $instant) && $this->reminders()
            ->where('id', $id)
            ->where('appointment_id', $appointmentId)
            ->where('type', $type->value)
            ->whereNull('sent_at')
            ->where('send_at', '<=', $instant)
            ->where('send_until', '>', $instant)
            ->lockForUpdate()
            ->first(['id']) !== null;
    }

    public function markSent(string $id, DateTimeImmutable $now): void
    {
        $this->reminders()->where('id', $id)->update(['sent_at' => $now->format('Y-m-d H:i:s.uP')]);
    }

    public function isCurrent(string $reminderId, string $appointmentId, DateTimeImmutable $expectedStart, DateTimeImmutable $now): bool
    {
        $instant = $now->format('Y-m-d H:i:s.uP');

        return $this->lockAppointment($appointmentId, $expectedStart, $instant) && $this->reminders()
            ->where('id', $reminderId)
            ->where('appointment_id', $appointmentId)
            ->whereNotNull('sent_at')
            ->where('send_until', '>', $instant)
            ->exists();
    }

    private function lockAppointment(string $appointmentId, DateTimeImmutable $expectedStart, string $instant): bool
    {
        // Take the appointment lock first, in the same order as rescheduling.
        return DB::table('appointments')
            ->where('business_id', $this->business->current()->value)
            ->where('id', $appointmentId)
            ->where('status', 'confirmed')
            ->where('starts_at', '=', $expectedStart->format(DATE_ATOM))
            ->where('starts_at', '>', $instant)
            ->lockForUpdate()
            ->first(['id']) !== null;
    }

    private function reminders(): Builder
    {
        return DB::table('appointment_reminders')->where('business_id', $this->business->current()->value);
    }
}
