<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure\Persistence\Queries;

use Closure;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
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
        $rows = $this->query($userId)->orderBy('entry.created_at')->orderBy('entry.id')->get();

        return array_values($rows->map($this->view(...))->all());
    }

    public function find(string $entryId, string $userId): ?WaitlistEntryView
    {
        $row = $this->query($userId)->where('entry.id', $entryId)->first();

        return $row === null ? null : $this->view($row);
    }

    /** The entries of the account in the business of the context, with the appointment of an open or accepted offer. */
    private function query(string $userId): Builder
    {
        return DB::table('waitlist_entries as entry')
            ->join('customers as customer', $this->inBusiness('customer', 'entry.customer_id'))
            ->join('businesses as business', 'business.id', '=', 'entry.business_id')
            ->join('services as service', $this->inBusiness('service', 'entry.service_id'))
            ->leftJoin('members as member', $this->inBusiness('member', 'entry.member_id'))
            ->leftJoin('users as person', 'person.id', '=', 'member.user_id')
            ->leftJoin('appointments as appointment', function (JoinClause $join): void {
                $this->inBusiness('appointment', 'entry.offered_appointment_id')($join);
                $join->on('appointment.customer_id', '=', 'entry.customer_id')
                    ->whereIn('entry.status', [WaitlistEntryStatus::Offered->value, WaitlistEntryStatus::Accepted->value]);
            })
            ->leftJoin('members as attendee', $this->inBusiness('attendee', 'appointment.member_id'))
            ->leftJoin('users as attendee_person', 'attendee_person.id', '=', 'attendee.user_id')
            ->where('entry.business_id', $this->business->current()->value)
            ->where('customer.user_id', $userId)
            ->select([
                'entry.id', 'entry.business_id', 'business.name as business_name', 'business.slug as business_slug',
                'entry.service_id', 'service.name as service_name', 'entry.date', 'entry.time_window',
                'entry.member_id', 'person.name as member_name', 'entry.status', 'entry.offer_expires_at',
                'appointment.id as appointment_id', 'appointment.status as appointment_status',
                'appointment.starts_at', 'appointment.ends_at', 'appointment.member_id as attendee_id',
                'attendee_person.name as attendee_name',
            ]);
    }

    /** Join a table of the store by its id and by the business of the entry. */
    private function inBusiness(string $alias, string $column): Closure
    {
        return function (JoinClause $join) use ($alias, $column): void {
            $join->on("{$alias}.id", '=', $column)->on("{$alias}.business_id", '=', 'entry.business_id');
        };
    }

    private function view(stdClass $row): WaitlistEntryView
    {
        return new WaitlistEntryView(
            (string) $row->id,
            (string) $row->business_id,
            (string) $row->business_name,
            (string) $row->business_slug,
            (string) $row->service_id,
            (string) $row->service_name,
            (string) $row->date,
            $row->time_window === null ? null : (string) $row->time_window,
            $row->member_id === null ? null : (string) $row->member_id,
            $row->member_name === null ? null : (string) $row->member_name,
            (string) $row->status,
            $row->status === WaitlistEntryStatus::Offered->value ? $this->instant($row->offer_expires_at) : null,
            $row->appointment_id === null ? null : [
                'id' => (string) $row->appointment_id,
                'status' => (string) $row->appointment_status,
                'startsAt' => $this->instant($row->starts_at),
                'endsAt' => $this->instant($row->ends_at),
                'memberId' => (string) $row->attendee_id,
                'memberName' => (string) $row->attendee_name,
            ],
        );
    }

    private function instant(mixed $value): string
    {
        return (new DateTimeImmutable((string) $value))->format(DATE_ATOM);
    }
}
