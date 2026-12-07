<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure\Persistence\Repositories;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Scheduling\Waitlist\Domain\Contracts\WaitlistEntryRepository;
use Src\Scheduling\Waitlist\Domain\Entities\WaitlistEntry;
use Src\Scheduling\Waitlist\Domain\Exceptions\WaitlistJoinConflictException;
use Src\Scheduling\Waitlist\Domain\ValueObjects\AppointmentId;
use Src\Scheduling\Waitlist\Domain\ValueObjects\CustomerId;
use Src\Scheduling\Waitlist\Domain\ValueObjects\ServiceId;
use Src\Scheduling\Waitlist\Domain\ValueObjects\TimeWindow;
use Src\Scheduling\Waitlist\Domain\ValueObjects\WaitlistEntryId;
use Src\Scheduling\Waitlist\Domain\ValueObjects\WaitlistEntryStatus;
use Src\Scheduling\Waitlist\Infrastructure\Persistence\Models\WaitlistEntryModel;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\MemberId;

final readonly class EloquentWaitlistEntryRepository implements WaitlistEntryRepository
{
    public function __construct(private BusinessContext $business) {}

    public function nextId(): WaitlistEntryId
    {
        return new WaitlistEntryId((string) Str::uuid7());
    }

    public function find(WaitlistEntryId $id): ?WaitlistEntry
    {
        $row = $this->query()->find($id->value);

        return $row === null ? null : $this->toDomain($row);
    }

    public function findForUpdate(WaitlistEntryId $id): ?WaitlistEntry
    {
        $row = $this->query()->lockForUpdate()->find($id->value);

        return $row === null ? null : $this->toDomain($row);
    }

    public function findForCustomerForUpdate(WaitlistEntryId $id, string $userId): ?WaitlistEntry
    {
        $customer = CustomerModel::query()->select('id')
            ->where('business_id', $this->business->current()->value)
            ->where('user_id', $userId);

        $row = $this->query()->where('customer_id', $customer)->lockForUpdate()->find($id->value);

        return $row === null ? null : $this->toDomain($row);
    }

    public function waitingFor(ServiceId $serviceId, string $date, MemberId $memberId): array
    {
        return array_values($this->query()
            ->where('status', WaitlistEntryStatus::Waiting->value)
            ->where('service_id', $serviceId->value)
            ->where('date', $date)
            ->where(fn (Builder $query) => $query->whereNull('member_id')->orWhere('member_id', $memberId->value))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map($this->toDomain(...))
            ->all());
    }

    public function offerIfWaiting(WaitlistEntry $entry): bool
    {
        if (! $entry->businessId->equals($this->business->current())) {
            throw new InvalidValueException('scheduling.waitlist.business_mismatch');
        }

        return $this->query()->whereKey($entry->id->value)
            ->where('status', WaitlistEntryStatus::Waiting->value)
            ->update([
                'status' => WaitlistEntryStatus::Offered->value,
                'offered_appointment_id' => $entry->offeredAppointmentId()?->value,
                'offer_expires_at' => $entry->offerExpiresAt()?->format('Y-m-d H:i:s.uP'),
            ]) === 1;
    }

    public function save(WaitlistEntry $entry): void
    {
        $businessId = $this->business->current();

        if (! $entry->businessId->equals($businessId)) {
            throw new InvalidValueException('scheduling.waitlist.business_mismatch');
        }

        try {
            $this->query()->updateOrCreate(
                ['id' => $entry->id->value, 'business_id' => $businessId->value],
                [
                    'service_id' => $entry->serviceId->value,
                    'customer_id' => $entry->customerId->value,
                    'date' => $entry->date,
                    'time_window' => $entry->timeWindow?->value,
                    'member_id' => $entry->memberId?->value,
                    'status' => $entry->status()->value,
                    'offered_appointment_id' => $entry->offeredAppointmentId()?->value,
                    'offer_expires_at' => $entry->offerExpiresAt(),
                    'created_at' => $entry->createdAt,
                ],
            );
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains((string) ($exception->errorInfo[2] ?? ''), '"waitlist_entries_active_customer_service_date_unique"')) {
                throw new WaitlistJoinConflictException('scheduling.waitlist.already_joined');
            }

            throw $exception;
        }
    }

    /** @return Builder<WaitlistEntryModel> */
    private function query(): Builder
    {
        return WaitlistEntryModel::query()->where('business_id', $this->business->current()->value);
    }

    private function toDomain(WaitlistEntryModel $row): WaitlistEntry
    {
        return WaitlistEntry::reconstitute(
            new WaitlistEntryId($row->id),
            new BusinessId($row->business_id),
            new ServiceId($row->service_id),
            new CustomerId($row->customer_id),
            $row->date,
            DateTimeImmutable::createFromInterface($row->created_at),
            $row->time_window === null ? null : TimeWindow::from($row->time_window),
            $row->member_id === null ? null : new MemberId($row->member_id),
            WaitlistEntryStatus::from($row->status),
            $row->offered_appointment_id === null ? null : new AppointmentId($row->offered_appointment_id),
            $row->offer_expires_at === null ? null : DateTimeImmutable::createFromInterface($row->offer_expires_at),
        );
    }
}
