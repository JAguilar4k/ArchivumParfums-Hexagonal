<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Src\Businesses\Profile\Infrastructure\Persistence\Models\BusinessModel;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeModel;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Models\AppointmentModel;
use Src\Scheduling\Services\Infrastructure\Persistence\Models\ServiceModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\getJson;

uses(RefreshDatabaseAsOwner::class);

/** Time zone of the stores the scenario belongs to. */
function appointmentsZone(): DateTimeZone
{
    return new DateTimeZone((string) config('app.timezone'));
}

/**
 * A store where the account is a customer, with a service, a person who attends appointments and a perfume. The slug
 * comes from the name the test gives, so two stores of a test never draw the same one from the factory.
 *
 * @return array{business: BusinessModel, customer: string, service: string, member: string, perfume: string}
 */
function appointmentStore(UserModel $user, string $name): array
{
    $business = BusinessModel::factory()->create(['name' => $name, 'slug' => Str::slug($name), 'location_text' => 'Escazú, frente al parque']);
    app(BusinessTransaction::class)->scope($business->id);

    $staff = UserModel::factory()->create(['name' => 'Ana Solís']);

    return [
        'business' => $business,
        'customer' => CustomerModel::factory()->create(['business_id' => $business->id, 'user_id' => $user->id])->id,
        'service' => ServiceModel::factory()->create(['business_id' => $business->id, 'name' => 'Prueba guiada'])->id,
        'member' => MemberModel::factory()->create([
            'business_id' => $business->id,
            'user_id' => $staff->id,
            'attends_appointments' => true,
        ])->id,
        'perfume' => PerfumeModel::factory()->create(['business_id' => $business->id, 'name' => 'Aroma de prueba'])->id,
    ];
}

/**
 * Book an appointment of the store that many days from now, negative when it already happened.
 *
 * @param  array{business: BusinessModel, customer: string, service: string, member: string, perfume: string}  $store
 */
function appointmentAt(array $store, int $days, string $status = 'confirmed'): string
{
    $start = (new DateTimeImmutable('now', appointmentsZone()))->setTime(10, 0)->modify("{$days} days");

    $appointment = AppointmentModel::factory()->create([
        'business_id' => $store['business']->id,
        'service_id' => $store['service'],
        'customer_id' => $store['customer'],
        'member_id' => $store['member'],
        'starts_at' => $start,
        'ends_at' => $start->modify('+45 minutes'),
        'blocked_until' => $start->modify('+60 minutes'),
        'status' => $status,
    ]);

    app(BusinessTransaction::class)->scope($store['business']->id);

    DB::table('appointment_perfumes')->insert([
        'id' => (string) Str::uuid7(),
        'business_id' => $store['business']->id,
        'appointment_id' => $appointment->id,
        'perfume_id' => $store['perfume'],
    ]);

    return $appointment->id;
}

/** Sign in the account as the customer it is. */
function actingAsAppointmentCustomer(UserModel $user): void
{
    Sanctum::actingAs($user, Ability::namesGrantedTo(AccountRole::Customer));
}

test('lists the upcoming appointments of the customer in every store, the closest first', function (): void {
    $user = UserModel::factory()->create(['name' => 'Elena Vargas']);
    $first = appointmentStore($user, 'Perfumería Centro');
    $second = appointmentStore($user, 'Perfumería Norte');

    $later = appointmentAt($first, 5);
    $sooner = appointmentAt($second, 2);
    appointmentAt($first, -3);

    actingAsAppointmentCustomer($user);

    $response = getJson('/api/v1/cuenta/citas')->assertOk();

    expect(array_column($response->json('data'), 'id'))->toBe([$sooner, $later])
        ->and($response->json('data.0.tienda.nombre'))->toBe('Perfumería Norte')
        ->and($response->json('data.0.tienda.slug'))->toBe($second['business']->slug)
        ->and($response->json('data.0.estado'))->toBe('confirmada')
        ->and($response->json('data.0.servicio.nombre'))->toBe('Prueba guiada')
        ->and($response->json('data.0.persona.nombre'))->toBe('Ana Solís')
        ->and($response->json('data.0.lugar_cita'))->toBe('Escazú, frente al parque')
        ->and($response->json('data.0.perfumes.0.nombre'))->toBe('Aroma de prueba')
        ->and($response->json('meta.total'))->toBe(2);
});

test('lists the past appointments of the customer, the most recent first', function (): void {
    $user = UserModel::factory()->create();
    $first = appointmentStore($user, 'Perfumería Centro');
    $second = appointmentStore($user, 'Perfumería Norte');

    $recent = appointmentAt($first, -1, 'completed');
    $older = appointmentAt($second, -10);
    appointmentAt($first, 4);

    actingAsAppointmentCustomer($user);

    $response = getJson('/api/v1/cuenta/citas?periodo=pasadas')->assertOk();

    expect(array_column($response->json('data'), 'id'))->toBe([$recent, $older])
        ->and($response->json('data.0.estado'))->toBe('atendida');
});

test('reads from the database only the page of customer appointments it answers across stores', function (string $period, int $direction): void {
    $user = UserModel::factory()->create();
    $first = appointmentStore($user, 'Perfumería Centro');
    $second = appointmentStore($user, 'Perfumería Norte');
    appointmentAt($first, $direction);
    appointmentAt($second, 2 * $direction);
    $fromFirst = appointmentAt($first, 3 * $direction);
    $fromSecond = appointmentAt($second, 3 * $direction);
    appointmentAt($first, 4 * $direction);
    appointmentAt($second, 5 * $direction);
    appointmentAt($first, -$direction);

    $other = UserModel::factory()->create();
    $foreignCustomer = CustomerModel::factory()->create(['business_id' => $second['business']->id, 'user_id' => $other->id]);
    appointmentAt([...$second, 'customer' => $foreignCustomer->id], $direction);
    actingAsAppointmentCustomer($user);

    $expected = [$fromFirst, $fromSecond];
    sort($expected, SORT_STRING);
    if ($direction === -1) {
        $expected = array_reverse($expected);
    }

    $loaded = [];
    Event::listen('eloquent.retrieved: '.AppointmentModel::class, function (AppointmentModel $appointment) use (&$loaded): void {
        $loaded[] = $appointment->id;
    });

    getJson('/api/v1/cuenta/citas?periodo='.$period.'&por_pagina=2&pagina=2')->assertOk()
        ->assertJsonPath('data.*.id', $expected)
        ->assertJsonPath('data.0.perfumes.0.nombre', 'Aroma de prueba')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.from', 3)
        ->assertJsonPath('meta.to', 4)
        ->assertJsonPath('meta.total', 6)
        ->assertJsonPath('meta.last_page', 3);

    expect($loaded)->toEqualCanonicalizing($expected);
})->with(['upcoming' => ['proximas', 1], 'past' => ['pasadas', -1]]);

test('reads only the requested page of the customer appointment history in one store', function (int $page, bool $empty): void {
    $user = UserModel::factory()->create();
    $store = appointmentStore($user, 'Perfumería Centro');
    appointmentAt($store, 2);
    $later = appointmentAt($store, 3);
    actingAsAppointmentCustomer($user);
    $loaded = [];
    Event::listen('eloquent.retrieved: '.AppointmentModel::class, function (AppointmentModel $appointment) use (&$loaded): void {
        $loaded[] = $appointment->id;
    });

    $response = getJson('/api/v1/cuenta/citas?por_pagina=1&pagina='.$page)->assertOk()
        ->assertJsonPath('meta.current_page', $page)
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.last_page', 2);

    $expected = $empty ? [] : [$later];
    expect(array_column($response->json('data'), 'id'))->toBe($expected)
        ->and($loaded)->toBe($expected);
})->with(['second page' => [2, false], 'out of range' => [3, true]]);

test('reads one appointment of the customer and hides the ones of other customers', function (): void {
    $user = UserModel::factory()->create();
    $store = appointmentStore($user, 'Perfumería Centro');
    $own = appointmentAt($store, 3);

    $other = UserModel::factory()->create();
    $foreign = appointmentStore($other, 'Perfumería Norte');
    $foreignAppointment = appointmentAt($foreign, 3);

    actingAsAppointmentCustomer($user);

    getJson('/api/v1/cuenta/citas/'.$own)->assertOk()
        ->assertJsonPath('data.id', $own)
        ->assertJsonPath('data.tienda.nombre', 'Perfumería Centro')
        ->assertJsonPath('data.tienda.slug', $store['business']->slug);

    getJson('/api/v1/cuenta/citas/'.$foreignAppointment)->assertNotFound()
        ->assertJsonPath('status', 404);

    getJson('/api/v1/cuenta/citas/'.Str::uuid7())->assertNotFound();
});

test('refuses the listing without a session and to the staff of a store', function (): void {
    $user = UserModel::factory()->create();
    appointmentStore($user, 'Perfumería Centro');

    getJson('/api/v1/cuenta/citas')->assertUnauthorized();

    Sanctum::actingAs($user, Ability::namesGrantedTo(AccountRole::Staff));

    getJson('/api/v1/cuenta/citas')->assertForbidden();
});

test('answers an empty listing for a customer without appointments', function (): void {
    $user = UserModel::factory()->create();
    appointmentStore($user, 'Perfumería Centro');
    actingAsAppointmentCustomer($user);

    $response = getJson('/api/v1/cuenta/citas')->assertOk();

    expect($response->json('data'))->toBe([])
        ->and($response->json('meta.total'))->toBe(0);
});
