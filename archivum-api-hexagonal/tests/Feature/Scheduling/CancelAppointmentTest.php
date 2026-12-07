<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeModel;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Models\AppointmentModel;
use Src\Scheduling\BusinessHours\Infrastructure\Persistence\Models\BusinessHoursModel;
use Src\Scheduling\Services\Infrastructure\Persistence\Models\ServiceModel;
use Src\Scheduling\StaffSchedules\Infrastructure\Persistence\Models\StaffScheduleModel;
use Src\Scheduling\Waitlist\Domain\Contracts\WaitlistEntryRepository;
use Src\Scheduling\Waitlist\Domain\ValueObjects\ServiceId;
use Src\Scheduling\Waitlist\Infrastructure\Jobs\OfferFreedSlotJob;
use Src\Scheduling\Waitlist\Infrastructure\Persistence\Repositories\EloquentWaitlistEntryRepository;
use Src\Shared\Domain\ValueObjects\MemberId;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;

uses(RefreshDatabaseAsOwner::class);

/** Pin the transaction of the test to the business, as the middleware of the request does. */
function cancelScopeTo(string $businessId): void
{
    app(BusinessTransaction::class)->scope($businessId);
}

/**
 * A store of the seeded staff, open from 09:00 to 13:00, with a 60 minute service, one perfume and one appointment of
 * its customer at 09:00 of the day of the scenario, a week ahead.
 *
 * @return array{staffed: StaffedBusiness, service: ServiceModel, day: DateTimeImmutable, member: string, appointment: string, perfume: string}
 */
function cancelScenario(): array
{
    $staffed = StaffedBusiness::create();
    $staffed->business->update(['location_text' => 'Escazú, frente al parque']);
    $staffed->owner->update(['name' => 'Ana Solís']);

    cancelScopeTo($staffed->business->id);

    $day = (new DateTimeImmutable('now', new DateTimeZone((string) config('app.timezone'))))->setTime(0, 0)->modify('+7 days');
    $weekday = (int) $day->format('N');

    $service = ServiceModel::factory()->create([
        'business_id' => $staffed->business->id,
        'name' => 'Prueba guiada',
        'duration_minutes' => 60,
        'buffer_minutes' => 15,
        'max_perfumes' => 3,
        'is_active' => true,
    ]);

    BusinessHoursModel::factory()->create([
        'business_id' => $staffed->business->id,
        'weekday' => $weekday,
        'opens_at' => '09:00',
        'closes_at' => '13:00',
    ]);

    $member = MemberModel::query()
        ->where('business_id', $staffed->business->id)
        ->where('user_id', $staffed->owner->id)
        ->firstOrFail();

    StaffScheduleModel::factory()->create([
        'business_id' => $staffed->business->id,
        'member_id' => $member->id,
        'weekday' => $weekday,
        'starts_at' => '09:00',
        'ends_at' => '13:00',
    ]);

    return [
        'staffed' => $staffed,
        'service' => $service,
        'day' => $day,
        'member' => $member->id,
        'appointment' => cancelAppointmentOf($staffed, $service->id, $member->id, $day->setTime(9, 0)),
        'perfume' => PerfumeModel::factory()->create(['business_id' => $staffed->business->id])->id,
    ];
}

/** Book one appointment of the store for its customer, or for another one when it is given. */
function cancelAppointmentOf(StaffedBusiness $staffed, string $serviceId, string $memberId, DateTimeImmutable $start, string $status = 'confirmed', ?string $customerId = null): string
{
    $customerId ??= DB::table('customers')
        ->where('business_id', $staffed->business->id)
        ->where('user_id', $staffed->customer->id)
        ->value('id');

    $appointment = AppointmentModel::factory()->create([
        'business_id' => $staffed->business->id,
        'service_id' => $serviceId,
        'customer_id' => $customerId,
        'member_id' => $memberId,
        'starts_at' => $start,
        'ends_at' => $start->modify('+60 minutes'),
        'blocked_until' => $start->modify('+75 minutes'),
        'status' => $status,
        'cancelled_at' => $status === 'cancelled' ? $start->modify('-2 days') : null,
        'cancel_reason' => $status === 'cancelled' ? 'Avisó con tiempo' : null,
    ]);

    cancelScopeTo($staffed->business->id);

    return (string) $appointment->id;
}

/** The instant of an hour of the day of the scenario, in ISO 8601 with the offset of the store. */
function cancelAt(DateTimeImmutable $day, string $time): string
{
    [$hours, $minutes] = array_map(intval(...), explode(':', $time));

    return $day->setTime($hours, $minutes)->format(DATE_ATOM);
}

/**
 * The stored appointment read with the business of the scenario pinned.
 *
 * @return array<string, mixed>
 */
function cancelStored(string $businessId, string $appointmentId): array
{
    cancelScopeTo($businessId);

    return (array) DB::table('appointments')->where('id', $appointmentId)->firstOrFail();
}

/** The URL of the customer route that cancels one of its appointments. */
function cancelUrl(string $appointmentId): string
{
    return '/api/v1/cuenta/citas/'.$appointmentId.'/cancelacion';
}

/** The URL of the panel route that cancels an appointment of the store of the session. */
function panelCancelUrl(string $appointmentId): string
{
    return '/api/v1/panel/citas/'.$appointmentId.'/cancelacion';
}

/** @param array<string, mixed> $preferences */
function waitingForCancellation(StaffedBusiness $staffed, string $serviceId, DateTimeImmutable $date, array $preferences = []): string
{
    $businessId = $staffed->business->id;
    cancelScopeTo($businessId);

    $customer = CustomerModel::factory()->create([
        'business_id' => $businessId,
        'user_id' => UserModel::factory()->create()->id,
    ]);
    $id = (string) ($preferences['id'] ?? Str::uuid7());

    DB::table('waitlist_entries')->insert([
        'id' => $id,
        'business_id' => $businessId,
        'service_id' => $serviceId,
        'customer_id' => $customer->id,
        'date' => $date->format('Y-m-d'),
        ...$preferences,
    ]);

    return $id;
}

test('cancels the appointment of the customer, keeps the reason and frees the slot again', function (): void {
    $scenario = cancelScenario();
    $incompatible = waitingForCancellation($scenario['staffed'], $scenario['service']->id, $scenario['day'], ['time_window' => 'night']);
    actingAsCustomer($scenario['staffed']);

    postJson(cancelUrl($scenario['appointment']), ['motivo' => 'Me surgió un viaje'])
        ->assertOk()
        ->assertJsonPath('data.estado', 'cancelada');

    $row = cancelStored($scenario['staffed']->business->id, $scenario['appointment']);

    expect($row['status'])->toBe('cancelled')
        ->and($row['cancelled_at'])->not->toBeNull()
        ->and($row['cancel_reason'])->toBe('Me surgió un viaje');

    expect(DB::table('waitlist_entries')->where('id', $incompatible)->value('status'))->toBe('waiting');

    // The cancelled row stops blocking the slot, so the same customer books it again on the same instant.
    postJson('/api/v1/tiendas/'.$scenario['staffed']->business->slug.'/citas', [
        'servicio_id' => $scenario['service']->id,
        'inicia_en' => cancelAt($scenario['day'], '09:00'),
        'persona_id' => $scenario['member'],
        'perfumes' => [$scenario['perfume']],
    ])->assertCreated();
});

test('refuses a cancellation inside the deadline the store gives and leaves the appointment confirmed', function (): void {
    $scenario = cancelScenario();
    cancelScopeTo($scenario['staffed']->business->id);

    DB::table('appointments')->where('id', $scenario['appointment'])->update([
        'starts_at' => now()->addHour(),
        'ends_at' => now()->addHours(2),
        'blocked_until' => now()->addHours(2)->addMinutes(15),
    ]);

    actingAsCustomer($scenario['staffed']);

    postJson(cancelUrl($scenario['appointment']), [])
        ->assertConflict()
        ->assertJsonPath('detail', 'La cita solo se cambia o se cancela hasta 2 horas antes.');

    $row = cancelStored($scenario['staffed']->business->id, $scenario['appointment']);

    expect($row['status'])->toBe('confirmed')
        ->and($row['cancelled_at'])->toBeNull();
});

test('refuses a cancellation of an appointment that is not confirmed', function (): void {
    $scenario = cancelScenario();
    $appointment = cancelAppointmentOf($scenario['staffed'], $scenario['service']->id, $scenario['member'], $scenario['day']->setTime(12, 0), 'cancelled');

    actingAsCustomer($scenario['staffed']);

    postJson(cancelUrl($appointment), [])->assertConflict()->assertJsonPath('status', 409);
});

test('hides the appointment of another customer, an unknown one and the route of the staff', function (): void {
    $scenario = cancelScenario();

    $foreignCustomer = CustomerModel::factory()->create([
        'business_id' => $scenario['staffed']->business->id,
        'user_id' => UserModel::factory()->create()->id,
    ])->id;

    $foreign = cancelAppointmentOf(
        $scenario['staffed'],
        $scenario['service']->id,
        $scenario['member'],
        $scenario['day']->setTime(12, 0),
        'confirmed',
        $foreignCustomer,
    );

    actingAsCustomer($scenario['staffed']);

    postJson(cancelUrl($foreign), [])->assertNotFound();
    postJson(cancelUrl((string) Str::uuid7()), [])->assertNotFound();

    actingAsStaff($scenario['staffed']);

    postJson(cancelUrl($scenario['appointment']), [])->assertForbidden();
});

test('lets the owner cancel an appointment of its store and keeps the staff, the customers and other stores out', function (): void {
    $scenario = cancelScenario();
    $other = cancelScenario();

    actingAsOwner($scenario['staffed']);

    postJson(panelCancelUrl($other['appointment']), [])->assertNotFound();

    postJson(panelCancelUrl($scenario['appointment']), ['motivo' => 'La tienda cierra por mantenimiento'])
        ->assertOk()
        ->assertJsonPath('data.estado', 'cancelada');

    $row = cancelStored($scenario['staffed']->business->id, $scenario['appointment']);

    expect($row['status'])->toBe('cancelled')
        ->and($row['cancel_reason'])->toBe('La tienda cierra por mantenimiento');

    actingAsStaff($other['staffed']);
    postJson(panelCancelUrl($other['appointment']), [])->assertForbidden();

    actingAsCustomer($other['staffed']);
    postJson(panelCancelUrl($other['appointment']), [])->assertForbidden();
});

test('the store may cancel an appointment its customer can no longer cancel', function (): void {
    $scenario = cancelScenario();
    cancelScopeTo($scenario['staffed']->business->id);

    DB::table('appointments')->where('id', $scenario['appointment'])->update([
        'starts_at' => now()->addHour(),
        'ends_at' => now()->addHours(2),
        'blocked_until' => now()->addHours(2)->addMinutes(15),
    ]);

    actingAsOwner($scenario['staffed']);

    postJson(panelCancelUrl($scenario['appointment']), ['motivo' => 'La persona no llegó'])
        ->assertOk()
        ->assertJsonPath('data.estado', 'cancelada');
});

test('validates the reason of the cancellation', function (): void {
    $scenario = cancelScenario();
    actingAsCustomer($scenario['staffed']);

    postJson(cancelUrl($scenario['appointment']), ['motivo' => str_repeat('a', 201)])
        ->assertUnprocessable()
        ->assertJsonStructure(['errores' => ['motivo']]);

    postJson(cancelUrl($scenario['appointment']), ['motivo' => ['no', 'es', 'texto']])
        ->assertUnprocessable()
        ->assertJsonStructure(['errores' => ['motivo']]);
});

test('R16: the customer and owner enqueue the cancellation offer only after commit', function (bool $owner): void {
    $scenario = cancelScenario();
    $businessId = $scenario['staffed']->business->id;
    $appointment = $scenario['appointment'];
    $url = $owner ? panelCancelUrl($appointment) : cancelUrl($appointment);
    $owner ? actingAsOwner($scenario['staffed']) : actingAsCustomer($scenario['staffed']);
    Queue::fake();

    DB::transaction(function () use ($url): void {
        postJson($url)->assertOk()->assertJsonPath('data.estado', 'cancelada');
        Queue::assertNothingPushed();
    });

    Queue::assertPushed(OfferFreedSlotJob::class, fn (OfferFreedSlotJob $job): bool => $job->appointmentId === $appointment
        && $job->businessId === $businessId && $job->afterCommit === true);
    Queue::assertPushed(OfferFreedSlotJob::class, 1);
})->with(['customer' => false, 'owner' => true]);

test('R20: offers the exact slot to the first compatible entry and keeps it out of availability', function (): void {
    $scenario = cancelScenario();
    $staffed = $scenario['staffed'];
    $businessId = $staffed->business->id;
    $service = $scenario['service'];
    $day = $scenario['day'];
    $now = now()->startOfSecond();
    travelTo($now);
    $staffed->business->update(['settings' => ['waitlist_hold_hours' => 1]]);
    $service->update(['duration_minutes' => 30, 'buffer_minutes' => 5]);

    $otherMember = MemberModel::query()->where('user_id', $staffed->staff->id)->firstOrFail()->id;
    $unavailable = waitingForCancellation($staffed, $service->id, $day, ['member_id' => $otherMember, 'created_at' => $now->copy()->subMinutes(3)]);
    $laterId = '019a1f2e-7c3b-7d4e-9a10-2b3c4d5e6f72';
    $firstId = '019a1f2e-7c3b-7d4e-9a10-2b3c4d5e6f71';
    $createdAt = $now->copy()->subMinutes(2);
    waitingForCancellation($staffed, $service->id, $day, ['id' => $laterId, 'created_at' => $createdAt]);
    waitingForCancellation($staffed, $service->id, $day, ['id' => $firstId, 'created_at' => $createdAt, 'time_window' => 'morning']);
    $newest = waitingForCancellation($staffed, $service->id, $day, ['id' => '019a1f2e-7c3b-7d4e-9a10-2b3c4d5e6f70', 'created_at' => $now]);

    actingAsCustomer($staffed);
    postJson(cancelUrl($scenario['appointment']))->assertOk();

    cancelScopeTo($businessId);
    $offered = DB::table('waitlist_entries')->where('status', 'offered')->sole();
    $held = DB::table('appointments')->where('status', 'held')->sole();
    $original = cancelStored($businessId, $scenario['appointment']);

    expect($offered->id)->toBe($firstId)
        ->and($offered->offered_appointment_id)->toBe($held->id)
        ->and($offered->offer_expires_at)->toBe($held->hold_expires_at)
        ->and((new DateTimeImmutable($held->hold_expires_at))->getTimestamp())->toBe($now->copy()->addHour()->getTimestamp())
        ->and($held->waitlist_entry_id)->toBe($firstId)
        ->and($held->customer_id)->toBe($offered->customer_id)
        ->and($held->service_id)->toBe($service->id)
        ->and($held->member_id)->toBe($scenario['member'])
        ->and($held->starts_at)->toBe($original['starts_at'])
        ->and($held->ends_at)->toBe($original['ends_at'])
        ->and($held->blocked_until)->toBe($original['blocked_until'])
        ->and(DB::table('appointment_perfumes')->where('appointment_id', $held->id)->exists())->toBeFalse()
        ->and(DB::table('waitlist_entries')->whereIn('id', [$unavailable, $laterId, $newest])->pluck('status')->all())->toBe(['waiting', 'waiting', 'waiting']);

    $query = http_build_query(['servicio' => $service->id, 'fecha' => $day->format('Y-m-d'), 'persona' => $scenario['member']]);
    $availability = getJson('/api/v1/tiendas/'.$staffed->business->slug.'/disponibilidad?'.$query)->assertOk();
    $starts = array_column($availability->json('data'), 'inicia_en');
    expect($starts)->toContain(cancelAt($day, '10:15'));
    expect($starts)->not->toContain(cancelAt($day, '09:00'), cancelAt($day, '10:00'));
});

test('R21: caps a two-hour hold at one hour before the start and skips a start inside that limit', function (int $minutes, bool $offer): void {
    $scenario = cancelScenario();
    $staffed = $scenario['staffed'];
    $now = now($scenario['day']->getTimezone())->startOfSecond()->toDateTimeImmutable();
    travelTo($now);
    $start = $now->modify("+{$minutes} minutes");
    $appointment = cancelAppointmentOf($staffed, $scenario['service']->id, $scenario['member'], $start);
    $entry = waitingForCancellation($staffed, $scenario['service']->id, $start);

    actingAsOwner($staffed);
    postJson(panelCancelUrl($appointment))->assertOk()->assertJsonPath('data.estado', 'cancelada');

    cancelScopeTo($staffed->business->id);
    $row = DB::table('waitlist_entries')->where('id', $entry)->firstOrFail();

    if ($offer) {
        expect($row->status)->toBe('offered')
            ->and((new DateTimeImmutable($row->offer_expires_at))->getTimestamp())->toBe($start->modify('-1 hour')->getTimestamp());
    } else {
        expect($row->status)->toBe('waiting');
        cancelAppointmentOf($staffed, $scenario['service']->id, $scenario['member'], $start);
    }
})->with(['two and a half hours' => [150, true], 'fifty minutes' => [50, false]]);

test('leaves the entry waiting when the person no longer attends appointments', function (): void {
    $scenario = cancelScenario();
    $staffed = $scenario['staffed'];
    $entry = waitingForCancellation($staffed, $scenario['service']->id, $scenario['day']);
    MemberModel::query()->whereKey($scenario['member'])->update(['attends_appointments' => false]);

    actingAsOwner($staffed);
    postJson(panelCancelUrl($scenario['appointment']))->assertOk();

    cancelScopeTo($staffed->business->id);
    expect(DB::table('waitlist_entries')->where('id', $entry)->value('status'))->toBe('waiting')
        ->and(DB::table('appointments')->where('status', 'held')->exists())->toBeFalse();
});

test('rolls back the tentative hold and tries the next entry when the conditional update loses', function (): void {
    $scenario = cancelScenario();
    $staffed = $scenario['staffed'];
    $first = waitingForCancellation($staffed, $scenario['service']->id, $scenario['day'], ['created_at' => now()->subMinute()]);
    $next = waitingForCancellation($staffed, $scenario['service']->id, $scenario['day']);

    $entries = Mockery::mock(WaitlistEntryRepository::class);
    $entries->shouldReceive('waitingFor')->once()->andReturnUsing(function (ServiceId $service, string $date, MemberId $member) use ($first): array {
        $waiting = app(EloquentWaitlistEntryRepository::class)->waitingFor($service, $date, $member);
        DB::table('waitlist_entries')->where('id', $first)->update(['status' => 'cancelled']);

        return $waiting;
    });
    $entries->shouldReceive('offerIfWaiting')->twice()->andReturnUsing(
        fn ($entry): bool => app(EloquentWaitlistEntryRepository::class)->offerIfWaiting($entry),
    );
    app()->instance(WaitlistEntryRepository::class, $entries);

    actingAsOwner($staffed);
    postJson(panelCancelUrl($scenario['appointment']))->assertOk();

    cancelScopeTo($staffed->business->id);
    expect(DB::table('waitlist_entries')->where('id', $first)->value('status'))->toBe('cancelled')
        ->and(DB::table('waitlist_entries')->where('id', $next)->value('status'))->toBe('offered')
        ->and(DB::table('appointments')->whereNotNull('waitlist_entry_id')->sole()->waitlist_entry_id)->toBe($next);
});

test('keeps the cancellation response and committed state when the offer fails', function (): void {
    $scenario = cancelScenario();
    $failure = new RuntimeException('Offer failed in test');
    Exceptions::fake();
    $entries = Mockery::mock(WaitlistEntryRepository::class);
    $entries->shouldReceive('waitingFor')->once()->andThrow($failure);
    app()->instance(WaitlistEntryRepository::class, $entries);

    actingAsOwner($scenario['staffed']);
    postJson(panelCancelUrl($scenario['appointment']))->assertOk()->assertJsonPath('data.estado', 'cancelada');

    expect(cancelStored($scenario['staffed']->business->id, $scenario['appointment'])['status'])->toBe('cancelled');
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception === $failure);
});
