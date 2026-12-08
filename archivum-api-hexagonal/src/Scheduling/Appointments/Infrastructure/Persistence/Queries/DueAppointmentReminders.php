<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Persistence\Queries;

use DateTimeImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final readonly class DueAppointmentReminders
{
    /** @return list<object{id: string, appointment_id: string, business_id: string, type: string, starts_at: string}> */
    public function dueAt(DateTimeImmutable $now, int $limit): array
    {
        $instant = $now->format('Y-m-d H:i:s.uP');

        /** @var list<object{id: string, appointment_id: string, business_id: string, type: string, starts_at: string}> $rows */
        $rows = DB::connection('pgsql_maintenance')->table('appointment_reminders as reminders')
            ->join('appointments', function (JoinClause $join): void {
                $join->on('appointments.id', '=', 'reminders.appointment_id')
                    ->on('appointments.business_id', '=', 'reminders.business_id');
            })
            ->where('appointments.status', 'confirmed')
            ->where('appointments.starts_at', '>', $instant)
            ->whereNull('reminders.sent_at')
            ->where('reminders.send_at', '<=', $instant)
            ->where('reminders.send_until', '>', $instant)
            ->orderBy('reminders.send_at')
            ->orderBy('reminders.id')
            ->limit($limit)
            ->get(['reminders.id', 'reminders.appointment_id', 'reminders.business_id', 'reminders.type', 'appointments.starts_at'])->all();

        return $rows;
    }
}
