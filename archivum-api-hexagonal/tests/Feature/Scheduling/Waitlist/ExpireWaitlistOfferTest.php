<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Scheduling\Waitlist\Infrastructure\Jobs\ExpireWaitlistOfferJob;
use Src\Scheduling\Waitlist\Infrastructure\Jobs\OfferFreedSlotJob;
use Src\Shared\Domain\ValueObjects\CustomerNotice;
use Tests\Support\Notifications\FakeCustomerNotifier;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Scheduling\WaitlistStore;
use Tests\Support\Shared\ScopesQueriesToBusiness;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;

pest()->use(RefreshDatabaseAsOwner::class, ScopesQueriesToBusiness::class);

/** The held appointment of an offered entry. */
function heldAppointmentOf(string $entryId): string
{
    return (string) DB::table('waitlist_entries')->where('id', $entryId)->value('offered_appointment_id');
}

it('R22: asks for one notice to each customer as the freed slot is offered and passed on', function (): void {
    $notifier = FakeCustomerNotifier::install();
    $store = WaitlistStore::create();
    $store->business->update(['location_text' => 'Local 2, San Carlos', 'timezone' => 'America/Panama']);
    $day = new DateTimeImmutable($store->day->format('Y-m-d'), new DateTimeZone('America/Panama'));
    $firstCustomer = $store->customer(UserModel::factory()->create())->id;
    $secondCustomer = $store->customer(UserModel::factory()->create())->id;
    $start = $day->setTime(10, 0);
    $freed = $store->appointment($firstCustomer, [
        'starts_at' => $start, 'ends_at' => $start->modify('+45 minutes'), 'blocked_until' => $start->modify('+1 hour'),
        'status' => 'cancelled', 'cancelled_at' => now(),
    ]);
    $first = $store->entry($firstCustomer);
    $second = $store->entry($secondCustomer, ['created_at' => now()->addMinute()]);

    travelTo($day->setTime(5, 0));
    OfferFreedSlotJob::dispatchSync($freed->id, $store->business->id);
    OfferFreedSlotJob::dispatchSync($freed->id, $store->business->id);
    $this->scopeQueriesTo($store->business->id);
    $held = heldAppointmentOf($first);

    expect($notifier->notices)->toHaveCount(1);
    assertDatabaseHas('waitlist_entries', ['id' => $second, 'status' => 'waiting']);

    travelTo($day->setTime(7, 0));
    ExpireWaitlistOfferJob::dispatchSync($held, $store->business->id);
    ExpireWaitlistOfferJob::dispatchSync($held, $store->business->id);
    $this->scopeQueriesTo($store->business->id);

    $details = [
        'service' => $store->service->name,
        'starts_at' => $day->format('d/m/Y').' 10:00',
        'person' => $store->personName(),
        'place' => 'Local 2, San Carlos',
    ];
    expect($notifier->notices)->toBe([
        [CustomerNotice::WaitlistOffer, $store->business->id, $firstCustomer, $first, $details + ['deadline' => $day->format('d/m/Y').' 07:00']],
        [CustomerNotice::WaitlistOffer, $store->business->id, $secondCustomer, $second, $details + ['deadline' => $day->format('d/m/Y').' 09:00']],
    ]);
    assertDatabaseHas('waitlist_entries', ['id' => $first, 'status' => 'expired']);
    assertDatabaseHas('waitlist_entries', ['id' => $second, 'status' => 'offered']);
});

it('R21: passes an expired offer to the next customer once and the first one can no longer accept it', function (): void {
    $store = WaitlistStore::create();
    $user = UserModel::factory()->create();
    $deadline = $store->day->setTime(7, 0);
    $first = $store->offer($store->customer($user)->id, $deadline);
    $second = $store->entry($store->customer(UserModel::factory()->create())->id);
    $third = $store->entry($store->customer(UserModel::factory()->create())->id, ['created_at' => now()->addMinute()]);

    $this->scopeQueriesTo($store->business->id);
    $expired = heldAppointmentOf($first);
    travelTo($deadline);

    ExpireWaitlistOfferJob::dispatchSync($expired, $store->business->id);
    ExpireWaitlistOfferJob::dispatchSync($expired, $store->business->id);

    $this->scopeQueriesTo($store->business->id);
    assertDatabaseHas('waitlist_entries', ['id' => $first, 'status' => 'expired']);
    assertDatabaseHas('waitlist_entries', ['id' => $third, 'status' => 'waiting']);
    assertDatabaseHas('appointments', ['id' => $expired, 'status' => 'expired']);

    $held = DB::table('appointments')->where('status', 'held')->sole();
    $offered = DB::table('waitlist_entries')->where('id', $second)->firstOrFail();

    expect($offered->status)->toBe('offered')
        ->and($offered->offered_appointment_id)->toBe($held->id)
        ->and($held->starts_at)->toBe(DB::table('appointments')->where('id', $expired)->value('starts_at'))
        // Two hours of hold from 7:00, which is also one hour before the start.
        ->and((new DateTimeImmutable($held->hold_expires_at))->getTimestamp())->toBe($store->day->setTime(9, 0)->getTimestamp());

    Sanctum::actingAs($user, Ability::namesGrantedTo(AccountRole::Customer));
    postJson('/api/v1/cuenta/lista-de-espera/'.$first.'/aceptacion')->assertConflict();
});

it('R21: leaves the slot free when the offer expires one hour before the start', function (): void {
    $store = WaitlistStore::create();
    $deadline = $store->day->setTime(9, 0);
    $first = $store->offer($store->customer(UserModel::factory()->create())->id, $deadline);
    $second = $store->entry($store->customer(UserModel::factory()->create())->id);

    $this->scopeQueriesTo($store->business->id);
    $expired = heldAppointmentOf($first);
    travelTo($deadline);
    ExpireWaitlistOfferJob::dispatchSync($expired, $store->business->id);

    $this->scopeQueriesTo($store->business->id);
    assertDatabaseHas('waitlist_entries', ['id' => $first, 'status' => 'expired']);
    assertDatabaseHas('waitlist_entries', ['id' => $second, 'status' => 'waiting']);
    expect(DB::table('appointments')->where('status', 'held')->exists())->toBeFalse();
});

it('changes nothing when the offer is still open or was accepted', function (bool $accepted): void {
    $store = WaitlistStore::create();
    $deadline = $store->day->setTime(7, 0);
    $entry = $store->offer($store->customer(UserModel::factory()->create())->id, $deadline);

    $this->scopeQueriesTo($store->business->id);
    $appointment = heldAppointmentOf($entry);

    if ($accepted) {
        DB::table('waitlist_entries')->where('id', $entry)->update(['status' => 'accepted']);
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'confirmed', 'hold_expires_at' => null]);
        travelTo($deadline);
    } else {
        travelTo($deadline->modify('-1 second'));
    }

    ExpireWaitlistOfferJob::dispatchSync($appointment, $store->business->id);

    $this->scopeQueriesTo($store->business->id);
    assertDatabaseHas('waitlist_entries', ['id' => $entry, 'status' => $accepted ? 'accepted' : 'offered']);
    assertDatabaseHas('appointments', ['id' => $appointment, 'status' => $accepted ? 'confirmed' : 'held']);
})->with(['open' => false, 'accepted' => true]);

it('schedules the expiration of an offer at its deadline', function (): void {
    Queue::fake([ExpireWaitlistOfferJob::class]);
    $store = WaitlistStore::create();
    $customer = $store->customer(UserModel::factory()->create())->id;
    $start = $store->day->setTime(10, 0);
    $freed = $store->appointment($customer, [
        'starts_at' => $start, 'ends_at' => $start->modify('+45 minutes'), 'blocked_until' => $start->modify('+1 hour'),
        'status' => 'cancelled', 'cancelled_at' => now(),
    ]);
    $entry = $store->entry($customer);

    OfferFreedSlotJob::dispatchSync($freed->id, $store->business->id);

    $this->scopeQueriesTo($store->business->id);
    $held = DB::table('appointments')->where('status', 'held')->sole();
    expect($held->waitlist_entry_id)->toBe($entry);

    Queue::assertPushed(ExpireWaitlistOfferJob::class, fn (ExpireWaitlistOfferJob $job): bool => $job->heldAppointmentId === $held->id
        && $job->businessId === $store->business->id
        && $job->delay instanceof DateTimeInterface
        && $job->delay->getTimestamp() === (new DateTimeImmutable($held->hold_expires_at))->getTimestamp());
    Queue::assertPushed(ExpireWaitlistOfferJob::class, 1);
});
