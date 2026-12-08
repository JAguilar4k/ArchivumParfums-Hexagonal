<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Scheduling\WaitlistStore;
use Tests\Support\Shared\ScopesQueriesToBusiness;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;

pest()->use(RefreshDatabaseAsOwner::class, ScopesQueriesToBusiness::class);

const WAITLIST_ACCOUNT = '/api/v1/cuenta/lista-de-espera';

function actingAsWaitlistCustomer(): UserModel
{
    $user = UserModel::factory()->create();
    Sanctum::actingAs($user, Ability::namesGrantedTo(AccountRole::Customer));

    return $user;
}

it('R19: registers in the store of the URL and opens the account record in that store', function (): void {
    $customer = actingAsWaitlistCustomer();
    $store = WaitlistStore::create();
    $other = WaitlistStore::create();

    $response = postJson($store->url(), [
        ...$store->payload(),
        'franja' => 'noche',
        'persona_id' => $store->member->id,
        'business_id' => $other->business->id,
        'tienda_id' => $other->business->id,
        'estado' => 'aceptada',
    ])->assertCreated();

    $id = $response->json('data.id');
    $response->assertExactJson(['data' => [
        'id' => $id,
        'tienda' => ['id' => $store->business->id, 'nombre' => $store->business->name, 'slug' => $store->business->slug],
        'servicio' => ['id' => $store->service->id, 'nombre' => $store->service->name],
        'fecha' => $store->payload()['fecha'],
        'franja' => 'noche',
        'persona' => ['id' => $store->member->id, 'nombre' => $store->personName()],
        'estado' => 'en_espera',
        'oferta_vence_en' => null,
        'cita' => null,
    ]]);

    $this->scopeQueriesTo($store->business->id);
    $customerId = DB::table('customers')->where('user_id', $customer->id)->value('id');
    assertDatabaseHas('waitlist_entries', [
        'id' => $id, 'business_id' => $store->business->id, 'customer_id' => $customerId,
        'status' => 'waiting', 'time_window' => 'night',
    ]);

    $this->scopeQueriesTo($other->business->id);
    expect(DB::table('customers')->where('user_id', $customer->id)->exists())->toBeFalse();
});

it('checks real availability over the whole date and only the preferences the customer sends', function (): void {
    actingAsWaitlistCustomer();
    $store = WaitlistStore::create();
    $store->openMorning();
    $withoutHours = MemberModel::factory()->create(['business_id' => $store->business->id, 'attends_appointments' => true]);

    postJson($store->url(), $store->payload())->assertConflict()
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/conflicto')
        ->assertJsonPath('detail', __('scheduling.waitlist.slots_available'));

    postJson($store->url(), [...$store->payload(), 'franja' => 'manana', 'persona_id' => $store->member->id])->assertConflict();

    $id = postJson($store->url(), [...$store->payload(), 'franja' => 'manana', 'persona_id' => $withoutHours->id])
        ->assertCreated()->json('data.id');
    deleteJson(WAITLIST_ACCOUNT.'/'.$id)->assertNoContent();

    postJson($store->url(), [...$store->payload(), 'franja' => 'tarde', 'persona_id' => $store->member->id])->assertCreated();
});

it('uses occupied appointments to detect a date without space', function (): void {
    $user = actingAsWaitlistCustomer();
    $store = WaitlistStore::create();
    $store->openMorning();
    $start = $store->day->setTime(9, 0);
    $store->appointment($store->customer($user)->id, [
        'starts_at' => $start, 'ends_at' => $start->setTime(12, 0), 'blocked_until' => $start->setTime(12, 0),
    ]);

    postJson($store->url(), $store->payload())->assertCreated();
});

it('reports the invalid body field for dates, windows, services and people', function (string $field, string $scenario): void {
    actingAsWaitlistCustomer();
    $store = WaitlistStore::create(horizon: 8);

    $invalid = match ($scenario) {
        'inactive service' => tap($store->service, function ($service) use ($store): void {
            $this->scopeQueriesTo($store->business->id);
            $service->update(['is_active' => false]);
        })->id,
        'foreign service' => WaitlistStore::create()->service->id,
        'foreign person' => WaitlistStore::create()->member->id,
        'non-attendee' => MemberModel::factory()->create(['business_id' => $store->business->id, 'attends_appointments' => false])->id,
        'past date' => $store->day->modify('-8 days')->format('Y-m-d'),
        'beyond horizon' => $store->day->modify('+2 days')->format('Y-m-d'),
        'invalid date' => '2026-02-30',
        'invalid window' => 'morning',
        default => throw new LogicException("Unknown validation scenario {$scenario}."),
    };

    postJson($store->url(), [...$store->payload(), $field => $invalid])
        ->assertUnprocessable()
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/datos-invalidos')
        ->assertJsonValidationErrors([$field], 'errores');
})->with([
    'inactive service' => ['servicio_id', 'inactive service'],
    'foreign service' => ['servicio_id', 'foreign service'],
    'foreign person' => ['persona_id', 'foreign person'],
    'non-attendee' => ['persona_id', 'non-attendee'],
    'past date' => ['fecha', 'past date'],
    'beyond configured horizon' => ['fecha', 'beyond horizon'],
    'invalid date' => ['fecha', 'invalid date'],
    'invalid window' => ['franja', 'invalid window'],
]);

it('maps a duplicate rejected by the partial unique index to 409 and permits joining again after leaving', function (): void {
    actingAsWaitlistCustomer();
    $store = WaitlistStore::create();
    $id = postJson($store->url(), $store->payload())->assertCreated()->json('data.id');

    postJson($store->url(), [...$store->payload(), 'franja' => 'tarde'])->assertConflict()
        ->assertJsonPath('detail', __('scheduling.waitlist.already_joined'));

    deleteJson(WAITLIST_ACCOUNT.'/'.$id)->assertNoContent();
    deleteJson(WAITLIST_ACCOUNT.'/'.$id)->assertConflict();
    postJson($store->url(), $store->payload())->assertCreated();

    $this->scopeQueriesTo($store->business->id);
    expect(DB::table('waitlist_entries')->orderBy('created_at')->pluck('status')->all())->toBe(['cancelled', 'waiting']);
});

it('R54: lists and cancels only the entries of the authenticated customer across two stores', function (): void {
    $user = actingAsWaitlistCustomer();
    $first = WaitlistStore::create();
    $second = WaitlistStore::create();
    $ownFirst = $first->entry($first->customer($user)->id);
    $ownSecond = $second->entry($second->customer($user)->id);
    $foreign = UserModel::factory()->create();
    $foreignFirst = $first->entry($first->customer($foreign)->id);
    $foreignSecond = $second->entry($second->customer($foreign)->id);

    $this->scopeQueriesTo(null);
    $listed = getJson(WAITLIST_ACCOUNT)->assertOk()->assertJsonCount(2, 'data')->json('data');
    expect(array_combine(array_column(array_column($listed, 'tienda'), 'id'), array_column($listed, 'id')))->toEqual([
        $first->business->id => $ownFirst,
        $second->business->id => $ownSecond,
    ]);

    $this->scopeQueriesTo($first->business->id);
    deleteJson(WAITLIST_ACCOUNT.'/'.$ownSecond)->assertNoContent();
    deleteJson(WAITLIST_ACCOUNT.'/'.$foreignFirst)->assertNotFound();
    deleteJson(WAITLIST_ACCOUNT.'/'.$foreignSecond)->assertNotFound();
    deleteJson(WAITLIST_ACCOUNT.'/'.Str::uuid7())->assertNotFound();

    $this->scopeQueriesTo($second->business->id);
    assertDatabaseHas('waitlist_entries', ['id' => $ownSecond, 'status' => 'cancelled']);
    assertDatabaseHas('waitlist_entries', ['id' => $foreignSecond, 'status' => 'waiting']);
});

it('lists every state in Spanish and includes the appointment only in an offered or accepted entry', function (): void {
    $user = actingAsWaitlistCustomer();
    $store = WaitlistStore::create();
    $customer = $store->customer($user);
    $start = $store->day->setTime(10, 0);
    $deadline = $start->modify('-1 hour');
    $held = $store->appointment($customer->id, [
        'starts_at' => $start, 'ends_at' => $start->modify('+45 minutes'), 'blocked_until' => $start->modify('+1 hour'),
        'status' => 'held', 'hold_expires_at' => $deadline,
    ]);
    $offered = $store->entry($customer->id, [
        'status' => 'offered', 'offered_appointment_id' => $held->id, 'offer_expires_at' => $deadline,
    ]);
    $confirmed = $store->appointment($customer->id);
    $accepted = $store->entry($customer->id, [
        'status' => 'accepted', 'offered_appointment_id' => $confirmed->id, 'offer_expires_at' => $deadline,
    ]);
    $expired = $store->entry($customer->id, ['status' => 'expired']);
    $cancelled = $store->entry($customer->id, ['status' => 'cancelled']);
    $waiting = $store->entry($customer->id, ['date' => $store->day->modify('+1 day')->format('Y-m-d')]);

    $entries = array_column(getJson(WAITLIST_ACCOUNT)->assertOk()->json('data'), null, 'id');

    expect(array_column($entries, 'estado', 'id'))->toEqual([
        $waiting => 'en_espera', $offered => 'ofrecida', $accepted => 'aceptada', $expired => 'vencida', $cancelled => 'cancelada',
    ])->and($entries[$offered]['oferta_vence_en'])->toBe($deadline->format(DATE_ATOM))
        ->and($entries[$offered]['cita'])->toBe([
            'id' => $held->id,
            'estado' => 'apartada',
            'inicia_en' => $start->format(DATE_ATOM),
            'termina_en' => $start->modify('+45 minutes')->format(DATE_ATOM),
            'persona' => ['id' => $store->member->id, 'nombre' => $store->personName()],
        ])
        ->and($entries[$accepted]['cita']['estado'])->toBe('confirmada')
        ->and($entries[$accepted]['oferta_vence_en'])->toBeNull();

    foreach ([$expired, $cancelled] as $id) {
        expect($entries[$id]['cita'])->toBeNull();
    }

    foreach ([$accepted, $expired, $cancelled, $offered] as $id) {
        deleteJson(WAITLIST_ACCOUNT.'/'.$id)->assertConflict();
    }

    postJson($store->url(), $store->payload())->assertConflict()->assertJsonPath('detail', __('scheduling.waitlist.already_joined'));

    $this->scopeQueriesTo($store->business->id);
    assertDatabaseHas('waitlist_entries', ['id' => $offered, 'status' => 'offered']);
    assertDatabaseHas('appointments', ['id' => $held->id, 'status' => 'held']);
});

it('R21: accepts an open offer once and confirms its held appointment', function (): void {
    $user = actingAsWaitlistCustomer();
    $store = WaitlistStore::create();
    $entry = $store->offer($store->customer($user)->id, $store->day->setTime(9, 0));

    postJson(WAITLIST_ACCOUNT.'/'.$entry.'/aceptacion')->assertOk()
        ->assertJsonPath('data.id', $entry)
        ->assertJsonPath('data.estado', 'aceptada')
        ->assertJsonPath('data.oferta_vence_en', null)
        ->assertJsonPath('data.cita.estado', 'confirmada');

    postJson(WAITLIST_ACCOUNT.'/'.$entry.'/aceptacion')->assertConflict()
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/conflicto');

    $this->scopeQueriesTo($store->business->id);
    assertDatabaseHas('waitlist_entries', ['id' => $entry, 'status' => 'accepted']);
    assertDatabaseHas('appointments', ['status' => 'confirmed', 'hold_expires_at' => null]);
});

it('R21: refuses an offer past its deadline even before the expiration job runs', function (): void {
    $user = actingAsWaitlistCustomer();
    $store = WaitlistStore::create();
    $deadline = $store->day->setTime(9, 0);
    $entry = $store->offer($store->customer($user)->id, $deadline);
    travelTo($deadline);

    postJson(WAITLIST_ACCOUNT.'/'.$entry.'/aceptacion')->assertConflict()
        ->assertJsonPath('detail', __('scheduling.waitlist.offer_expired'));

    $this->scopeQueriesTo($store->business->id);
    assertDatabaseHas('waitlist_entries', ['id' => $entry, 'status' => 'offered']);
    assertDatabaseHas('appointments', ['status' => 'held']);
});

it('refuses to accept an entry that is still waiting', function (): void {
    $user = actingAsWaitlistCustomer();
    $store = WaitlistStore::create();
    $entry = $store->entry($store->customer($user)->id);

    postJson(WAITLIST_ACCOUNT.'/'.$entry.'/aceptacion')->assertConflict();
});

it('R54: accepts only the offers of the authenticated customer, whatever their store', function (): void {
    $user = actingAsWaitlistCustomer();
    $first = WaitlistStore::create();
    $second = WaitlistStore::create();
    $own = $second->offer($second->customer($user)->id, $second->day->setTime(9, 0));
    $foreign = $first->offer($first->customer(UserModel::factory()->create())->id, $first->day->setTime(9, 0));

    $this->scopeQueriesTo($first->business->id);
    postJson(WAITLIST_ACCOUNT.'/'.$foreign.'/aceptacion')->assertNotFound();
    postJson(WAITLIST_ACCOUNT.'/'.Str::uuid7().'/aceptacion')->assertNotFound();
    postJson(WAITLIST_ACCOUNT.'/'.$own.'/aceptacion')->assertOk()->assertJsonPath('data.tienda.id', $second->business->id);

    $this->scopeQueriesTo($first->business->id);
    assertDatabaseHas('waitlist_entries', ['id' => $foreign, 'status' => 'offered']);
});
