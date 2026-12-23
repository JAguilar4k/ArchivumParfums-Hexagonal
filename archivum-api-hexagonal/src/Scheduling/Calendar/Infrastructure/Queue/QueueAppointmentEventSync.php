<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Queue;

use Illuminate\Support\Facades\DB;
use Src\Scheduling\Appointments\Domain\Events\AppointmentChanged;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentChange;
use Src\Scheduling\Calendar\Infrastructure\Jobs\SyncAppointmentEventJob;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;

/** Queues the event of an appointment that changed, only when whoever attends it has a calendar to write. */
final readonly class QueueAppointmentEventSync
{
    public function __construct(private BusinessTransaction $transaction) {}

    public function handle(AppointmentChanged $event): void
    {
        // An offer has no event until the customer accepts it.
        if ($event->change === AppointmentChange::Offered || ! $this->hasCalendar($event)) {
            return;
        }

        SyncAppointmentEventJob::dispatch($event->appointmentId, $event->businessId)->afterCommit();
    }

    private function hasCalendar(AppointmentChanged $event): bool
    {
        return $this->transaction->run($event->businessId, fn (): bool => DB::table('appointments')
            ->join('calendar_connections', fn ($join) => $join
                ->on('calendar_connections.member_id', '=', 'appointments.member_id')
                ->on('calendar_connections.business_id', '=', 'appointments.business_id'))
            ->where('appointments.business_id', $event->businessId)
            ->where('appointments.id', $event->appointmentId)
            ->whereNull('calendar_connections.reconnect_required_at')
            ->exists());
    }
}
