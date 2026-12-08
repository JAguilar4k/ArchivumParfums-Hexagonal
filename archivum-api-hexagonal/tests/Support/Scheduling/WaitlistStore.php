<?php

declare(strict_types=1);

namespace Tests\Support\Scheduling;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Src\Businesses\Profile\Infrastructure\Persistence\Models\BusinessModel;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Models\AppointmentModel;
use Src\Scheduling\BusinessHours\Infrastructure\Persistence\Models\BusinessHoursModel;
use Src\Scheduling\Services\Infrastructure\Persistence\Models\ServiceModel;
use Src\Scheduling\StaffSchedules\Infrastructure\Persistence\Models\StaffScheduleModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;

final readonly class WaitlistStore
{
    private function __construct(
        public BusinessModel $business,
        public ServiceModel $service,
        public MemberModel $member,
        public DateTimeImmutable $day,
    ) {}

    public static function create(int $horizon = 30): self
    {
        $business = BusinessModel::factory()->create(['settings' => (object) ['booking_horizon_days' => $horizon]]);
        $service = ServiceModel::factory()->create(['business_id' => $business->id, 'is_active' => true]);
        $member = MemberModel::factory()->create(['business_id' => $business->id, 'attends_appointments' => true]);
        $day = new DateTimeImmutable('+7 days', new DateTimeZone($business->timezone));

        return new self($business, $service, $member, $day);
    }

    public function url(): string
    {
        return '/api/v1/tiendas/'.$this->business->slug.'/lista-de-espera';
    }

    /** @return array{servicio_id: string, fecha: string} */
    public function payload(): array
    {
        return ['servicio_id' => $this->service->id, 'fecha' => $this->day->format('Y-m-d')];
    }

    public function personName(): string
    {
        return (string) UserModel::query()->whereKey($this->member->user_id)->value('name');
    }

    public function openMorning(): void
    {
        $weekday = (int) $this->day->format('N');

        BusinessHoursModel::factory()->create([
            'business_id' => $this->business->id, 'weekday' => $weekday, 'opens_at' => '09:00', 'closes_at' => '12:00',
        ]);
        StaffScheduleModel::factory()->create([
            'business_id' => $this->business->id, 'member_id' => $this->member->id,
            'weekday' => $weekday, 'starts_at' => '09:00', 'ends_at' => '12:00',
        ]);
    }

    public function customer(UserModel $user): CustomerModel
    {
        return CustomerModel::factory()->create(['business_id' => $this->business->id, 'user_id' => $user->id]);
    }

    /** @return array{business_id: string, customer_id: string, service_id: string, date: string} */
    public function entryAttributes(string $customerId): array
    {
        return [
            'business_id' => $this->business->id,
            'customer_id' => $customerId,
            'service_id' => $this->service->id,
            'date' => $this->day->format('Y-m-d'),
        ];
    }

    /** @param array<string, mixed> $overrides */
    public function entry(string $customerId, array $overrides = []): string
    {
        $id = (string) Str::uuid7();

        app(BusinessTransaction::class)->run($this->business->id, fn (): bool => DB::table('waitlist_entries')->insert([
            'id' => $id,
            ...$this->entryAttributes($customerId),
            ...$overrides,
        ]));

        return $id;
    }

    /** Hold a slot for the customer until the deadline and return the entry that received the offer. */
    public function offer(string $customerId, DateTimeImmutable $deadline): string
    {
        $start = $this->day->setTime(10, 0);
        $held = $this->appointment($customerId, [
            'starts_at' => $start, 'ends_at' => $start->modify('+45 minutes'), 'blocked_until' => $start->modify('+1 hour'),
            'status' => 'held', 'hold_expires_at' => $deadline,
        ]);

        $entry = $this->entry($customerId, [
            'status' => 'offered', 'offered_appointment_id' => $held->id, 'offer_expires_at' => $deadline,
        ]);

        app(BusinessTransaction::class)->run($this->business->id, fn (): bool => $held->update(['waitlist_entry_id' => $entry]));

        return $entry;
    }

    /** @param array<string, mixed> $overrides */
    public function appointment(string $customerId, array $overrides = []): AppointmentModel
    {
        return AppointmentModel::factory()->create([
            'business_id' => $this->business->id,
            'service_id' => $this->service->id,
            'customer_id' => $customerId,
            'member_id' => $this->member->id,
            ...$overrides,
        ]);
    }
}
