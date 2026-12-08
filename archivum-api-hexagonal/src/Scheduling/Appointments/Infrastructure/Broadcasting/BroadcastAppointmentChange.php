<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Broadcasting;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Src\Scheduling\Appointments\Domain\Events\AppointmentChanged;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentChange;
use Src\Scheduling\Appointments\Infrastructure\Http\Resources\CustomerAppointmentResource;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use stdClass;

/**
 * Send each change of an appointment to the live agenda (R47). The event arrives after the commit, so the appointment is
 * read in a transaction of its own, pinned to its business, and the broadcast goes to the queue.
 */
final readonly class BroadcastAppointmentChange
{
    /** Receive the transaction that pins the business of the appointment. */
    public function __construct(private BusinessTransaction $transaction) {}

    public function handle(AppointmentChanged $event): void
    {
        $update = $this->transaction->run($event->businessId, fn (): ?AgendaUpdated => $this->update($event));

        if ($update !== null) {
            event($update);
        }
    }

    private function update(AppointmentChanged $event): ?AgendaUpdated
    {
        $row = DB::table('appointments')
            ->join('businesses', 'businesses.id', '=', 'appointments.business_id')
            ->join('customers', 'customers.id', '=', 'appointments.customer_id')
            ->join('users as customer_users', 'customer_users.id', '=', 'customers.user_id')
            ->join('services', 'services.id', '=', 'appointments.service_id')
            ->join('members', 'members.id', '=', 'appointments.member_id')
            ->join('users as member_users', 'member_users.id', '=', 'members.user_id')
            ->where('appointments.business_id', $event->businessId)
            ->where('appointments.id', $event->appointmentId)
            ->first([
                'appointments.id', 'appointments.status', 'appointments.starts_at', 'appointments.ends_at',
                'appointments.customer_id', 'appointments.service_id', 'appointments.member_id', 'businesses.timezone',
                'customer_users.name as customer_name', 'services.name as service_name', 'member_users.name as member_name',
            ]);

        if (! $row instanceof stdClass) {
            return null;
        }

        return new AgendaUpdated($event->businessId, $row->member_id, $this->nameOf($event->change), [
            'id' => $row->id,
            'estado' => CustomerAppointmentResource::STATUSES[$row->status] ?? $row->status,
            'cliente' => ['id' => $row->customer_id, 'nombre' => $row->customer_name],
            'servicio' => ['id' => $row->service_id, 'nombre' => $row->service_name],
            'persona' => ['id' => $row->member_id, 'nombre' => $row->member_name],
            'inicia_en' => $this->instant($row->starts_at, $row->timezone),
            'termina_en' => $this->instant($row->ends_at, $row->timezone),
            'perfumes' => $this->perfumes($event),
        ]);
    }

    /** @return list<array{id: string, marca: string, nombre: string}> */
    private function perfumes(AppointmentChanged $event): array
    {
        return array_values(DB::table('appointment_perfumes')
            ->join('perfumes', 'perfumes.id', '=', 'appointment_perfumes.perfume_id')
            ->where('appointment_perfumes.business_id', $event->businessId)
            ->where('appointment_perfumes.appointment_id', $event->appointmentId)
            ->orderBy('perfumes.name')
            ->get(['perfumes.id', 'perfumes.brand', 'perfumes.name'])
            ->map(fn (stdClass $perfume): array => ['id' => $perfume->id, 'marca' => $perfume->brand, 'nombre' => $perfume->name])
            ->all());
    }

    private function nameOf(AppointmentChange $change): string
    {
        return match ($change) {
            AppointmentChange::Booked => 'creada',
            AppointmentChange::Rescheduled => 'reprogramada',
            AppointmentChange::Cancelled => 'cancelada',
            AppointmentChange::Offered => 'ofrecida',
            AppointmentChange::Accepted => 'aceptada',
            AppointmentChange::Expired => 'vencida',
        };
    }

    private function instant(string $instant, string $timezone): string
    {
        return (new DateTimeImmutable($instant))->setTimezone(new DateTimeZone($timezone))->format(DATE_ATOM);
    }
}
