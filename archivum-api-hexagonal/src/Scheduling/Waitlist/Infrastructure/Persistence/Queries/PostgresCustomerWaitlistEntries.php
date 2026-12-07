<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure\Persistence\Queries;

use DateTimeImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Src\Scheduling\Waitlist\Application\Contracts\CustomerWaitlistEntries;
use Src\Scheduling\Waitlist\Application\DTOs\WaitlistEntryView;
use Src\Scheduling\Waitlist\Domain\ValueObjects\WaitlistEntryStatus;
use Src\Shared\Domain\Contracts\BusinessContext;
use stdClass;

final readonly class PostgresCustomerWaitlistEntries implements CustomerWaitlistEntries
{
    public function __construct(private BusinessContext $business) {}

    /** @return list<WaitlistEntryView> */
    public function of(string $userId): array
    {
        $rows = DB::table('waitlist_entries as entry')
            ->join('customers as customer', function (JoinClause $join): void {
                $join->on('customer.id', '=', 'entry.customer_id')
                    ->on('customer.business_id', '=', 'entry.business_id');
            })
            ->leftJoin('appointments as appointment', function (JoinClause $join): void {
                $join->on('appointment.id', '=', 'entry.offered_appointment_id')
                    ->on('appointment.business_id', '=', 'entry.business_id')
                    ->on('appointment.customer_id', '=', 'entry.customer_id')
                    ->where('entry.status', WaitlistEntryStatus::Offered->value);
            })
            ->where('entry.business_id', $this->business->current()->value)
            ->where('customer.user_id', $userId)
            ->orderBy('entry.created_at')
            ->orderBy('entry.id')
            ->get([
                'entry.id', 'entry.business_id', 'entry.service_id', 'entry.date', 'entry.time_window', 'entry.member_id',
                'entry.status', 'entry.offer_expires_at', 'appointment.id as appointment_id', 'appointment.starts_at',
                'appointment.ends_at', 'appointment.member_id as appointment_member_id',
            ]);

        return array_values($rows->map(fn (stdClass $row): WaitlistEntryView => new WaitlistEntryView(
            (string) $row->id,
            (string) $row->business_id,
            (string) $row->service_id,
            (string) $row->date,
            $row->time_window === null ? null : (string) $row->time_window,
            $row->member_id === null ? null : (string) $row->member_id,
            (string) $row->status,
            $row->status === WaitlistEntryStatus::Offered->value
                ? (new DateTimeImmutable((string) $row->offer_expires_at))->format(DATE_ATOM)
                : null,
            $row->appointment_id === null ? null : [
                'id' => (string) $row->appointment_id,
                'startsAt' => (new DateTimeImmutable((string) $row->starts_at))->format(DATE_ATOM),
                'endsAt' => (new DateTimeImmutable((string) $row->ends_at))->format(DATE_ATOM),
                'memberId' => (string) $row->appointment_member_id,
            ],
        ))->all());
    }
}
