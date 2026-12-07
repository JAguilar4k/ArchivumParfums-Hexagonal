<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Scheduling\WaitlistStore;
use Tests\Support\Shared\ScopesQueriesToBusiness;

use function Pest\Laravel\assertDatabaseHas;

pest()->use(RefreshDatabaseAsOwner::class, ScopesQueriesToBusiness::class);

it('checks the waiting list preferences, state and offer details with the application role', function (): void {
    $store = WaitlistStore::create();
    $customer = $store->customer(UserModel::factory()->create());
    $appointment = $store->appointment($customer->id);
    $attributes = $store->entryAttributes($customer->id);
    $deadline = $store->day->setTime(9, 0)->format(DATE_ATOM);
    $this->scopeQueriesTo($store->business->id);

    expect(DB::scalar('select current_user'))->toBe(config('database.connections.pgsql.username'));

    foreach ([
        ['waitlist_entries_time_window_check', ['time_window' => 'evening']],
        ['waitlist_entries_status_check', ['status' => 'pending']],
        ['waitlist_entries_offered_appointment_id_check', ['status' => 'offered', 'offer_expires_at' => $deadline]],
        ['waitlist_entries_offered_appointment_id_check', ['status' => 'accepted', 'offered_appointment_id' => $appointment->id]],
        ['waitlist_entries_offered_appointment_id_check', ['status' => 'waiting', 'offer_expires_at' => $deadline]],
        ['waitlist_entries_offered_appointment_id_check', ['status' => 'cancelled', 'offered_appointment_id' => $appointment->id]],
    ] as [$constraint, $overrides]) {
        expect(fn () => DB::transaction(fn (): bool => DB::table('waitlist_entries')->insert([...$attributes, ...$overrides])))
            ->toThrow(QueryException::class, $constraint);
    }

    $id = $store->entry($customer->id, ['time_window' => 'night']);

    assertDatabaseHas('waitlist_entries', ['id' => $id, 'time_window' => 'night', 'status' => 'waiting']);
});

it('R56: enforces the store in both directions of the appointment reference and in the other foreign keys', function (): void {
    $store = WaitlistStore::create();
    $customer = $store->customer(UserModel::factory()->create());
    $appointment = $store->appointment($customer->id);
    $foreign = WaitlistStore::create();
    $foreignCustomer = $foreign->customer(UserModel::factory()->create());
    $foreignAppointment = $foreign->appointment($foreignCustomer->id);
    $foreignEntry = $foreign->entry($foreignCustomer->id);
    $attributes = $store->entryAttributes($customer->id);
    $deadline = $store->day->setTime(9, 0)->format(DATE_ATOM);
    $this->scopeQueriesTo($store->business->id);

    foreach ([
        ['waitlist_entries_service_id_business_id_foreign', ['service_id' => $foreign->service->id]],
        ['waitlist_entries_customer_id_business_id_foreign', ['customer_id' => $foreignCustomer->id]],
        ['waitlist_entries_member_id_business_id_foreign', ['member_id' => $foreign->member->id]],
        ['waitlist_entries_offered_appointment_id_business_id_foreign', [
            'status' => 'offered', 'offered_appointment_id' => $foreignAppointment->id, 'offer_expires_at' => $deadline,
        ]],
    ] as [$constraint, $overrides]) {
        expect(fn () => DB::transaction(fn (): bool => DB::table('waitlist_entries')->insert([...$attributes, ...$overrides])))
            ->toThrow(QueryException::class, $constraint);
    }

    expect(fn () => DB::transaction(fn (): int => DB::table('appointments')->where('id', $appointment->id)
        ->update(['waitlist_entry_id' => $foreignEntry])))->toThrow(QueryException::class, 'appointments_waitlist_entry_id_business_id_foreign');

    $id = $store->entry($customer->id, ['status' => 'offered', 'offered_appointment_id' => $appointment->id, 'offer_expires_at' => $deadline]);
    DB::table('appointments')->where('id', $appointment->id)->update(['waitlist_entry_id' => $id]);

    expect(fn () => DB::transaction(fn (): bool => DB::table('waitlist_entries')->insert([
        ...$attributes,
        'date' => $store->day->modify('+1 day')->format('Y-m-d'),
        'status' => 'offered',
        'offered_appointment_id' => $appointment->id,
        'offer_expires_at' => $deadline,
    ])))->toThrow(QueryException::class, 'waitlist_entries_business_id_offered_appointment_id_unique');

    assertDatabaseHas('appointments', ['id' => $appointment->id, 'waitlist_entry_id' => $id]);
});

it('R55: hides waiting list entries and refuses their writes outside the pinned store', function (): void {
    $store = WaitlistStore::create();
    $customer = $store->customer(UserModel::factory()->create());
    $id = $store->entry($customer->id);
    $other = WaitlistStore::create();
    $otherCustomer = $other->customer(UserModel::factory()->create());
    $otherId = $other->entry($otherCustomer->id);

    $this->scopeQueriesTo($store->business->id);
    expect(DB::table('waitlist_entries')->pluck('id')->all())->toBe([$id])
        ->and(DB::table('waitlist_entries')->where('id', $otherId)->update(['status' => 'cancelled']))->toBe(0);

    $attributes = $other->entryAttributes($otherCustomer->id);
    expect(fn () => DB::transaction(fn (): bool => DB::table('waitlist_entries')->insert([
        ...$attributes,
        'date' => $other->day->modify('+1 day')->format('Y-m-d'),
    ])))->toThrow(QueryException::class, 'row-level security policy');

    $this->scopeQueriesTo(null);
    expect(DB::table('waitlist_entries')->count())->toBe(0);
});
