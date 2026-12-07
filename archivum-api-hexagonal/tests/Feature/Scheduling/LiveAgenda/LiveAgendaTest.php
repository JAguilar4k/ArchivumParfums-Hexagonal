<?php

declare(strict_types=1);

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentEvents;
use Src\Scheduling\Appointments\Domain\Events\AppointmentChanged;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentChange;
use Src\Scheduling\Appointments\Infrastructure\Broadcasting\AgendaUpdated;
use Src\Scheduling\Waitlist\Infrastructure\Jobs\ExpireWaitlistOfferJob;
use Src\Scheduling\Waitlist\Infrastructure\Jobs\OfferFreedSlotJob;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Scheduling\WaitlistStore;
use Tests\Support\Shared\ScopesQueriesToBusiness;

use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;

pest()->use(RefreshDatabaseAsOwner::class, ScopesQueriesToBusiness::class);

beforeEach(function (): void {
    Event::fake([AgendaUpdated::class]);
});

/**
 * A store open in the morning and one of its customers, signed in.
 *
 * @return array{WaitlistStore, string}
 */
function liveAgendaStore(): array
{
    $store = WaitlistStore::create();
    $store->openMorning();
    $user = UserModel::factory()->create(['name' => 'Sofía Vargas']);
    $customer = $store->customer($user)->id;
    Sanctum::actingAs($user, Ability::namesGrantedTo(AccountRole::Customer));

    return [$store, $customer];
}

/**
 * The updates of the agenda that were sent, oldest first.
 *
 * @return list<AgendaUpdated>
 */
function agendaUpdates(): array
{
    return array_column(array_values(Event::dispatched(AgendaUpdated::class)->all()), 0);
}

/** @return list<string> */
function agendaChanges(): array
{
    return array_map(fn (AgendaUpdated $update): string => $update->change, agendaUpdates());
}

it('R47: sends a new appointment to the store and to who attends it, without contact or payment data', function (): void {
    [$store, $customer] = liveAgendaStore();
    $start = $store->day->setTime(9, 0);
    $id = postJson("/api/v1/tiendas/{$store->business->slug}/citas", [
        'servicio_id' => $store->service->id, 'inicia_en' => $start->format(DATE_ATOM), 'perfumes' => [],
    ])->assertCreated()->json('data.id');

    [$update] = agendaUpdates();

    expect(array_map(fn (PrivateChannel $channel): string => $channel->name, $update->broadcastOn()))->toBe([
        "private-business.{$store->business->id}.agenda",
        "private-member.{$store->member->id}.agenda",
    ])
        ->and($update->broadcastAs())->toBe('agenda.actualizada')
        ->and($update->broadcastWith())->toBe(['tipo' => 'creada', 'cita' => [
            'id' => $id,
            'estado' => 'confirmada',
            'cliente' => ['id' => $customer, 'nombre' => 'Sofía Vargas'],
            'servicio' => ['id' => $store->service->id, 'nombre' => $store->service->name],
            'persona' => ['id' => $store->member->id, 'nombre' => $store->personName()],
            'inicia_en' => $start->format(DATE_ATOM),
            'termina_en' => $start->modify("+{$store->service->duration_minutes} minutes")->format(DATE_ATOM),
            'perfumes' => [],
        ]]);
});

it('R47: sends an appointment that moves or is cancelled, and nothing when the change is refused', function (): void {
    [$store] = liveAgendaStore();
    $start = $store->day->setTime(9, 0);
    $url = "/api/v1/tiendas/{$store->business->slug}/citas";
    $payload = ['servicio_id' => $store->service->id, 'inicia_en' => $start->format(DATE_ATOM), 'perfumes' => []];
    $id = postJson($url, $payload)->assertCreated()->json('data.id');

    postJson($url, $payload)->assertConflict();
    expect(agendaChanges())->toBe(['creada']);

    patchJson("/api/v1/cuenta/citas/{$id}", ['inicia_en' => $start->setTime(10, 30)->format(DATE_ATOM)])->assertOk();
    postJson("/api/v1/cuenta/citas/{$id}/cancelacion")->assertOk();
    postJson("/api/v1/cuenta/citas/{$id}/cancelacion")->assertConflict();

    expect(agendaChanges())->toBe(['creada', 'reprogramada', 'cancelada'])
        ->and(agendaUpdates()[1]->appointment['inicia_en'])->toBe($start->setTime(10, 30)->format(DATE_ATOM))
        ->and(agendaUpdates()[2]->appointment['estado'])->toBe('cancelada');
});

it('R47: sends a slot that is offered to the waitlist, and the offer that expires', function (): void {
    [$store, $customer] = liveAgendaStore();
    $start = $store->day->setTime(10, 0);
    $freed = $store->appointment($customer, [
        'starts_at' => $start, 'ends_at' => $start->modify('+45 minutes'), 'blocked_until' => $start->modify('+1 hour'),
        'status' => 'cancelled', 'cancelled_at' => now(),
    ]);
    $entry = $store->entry($customer);

    travelTo($start->setTime(5, 0));
    OfferFreedSlotJob::dispatchSync($freed->id, $store->business->id);
    $this->scopeQueriesTo($store->business->id);
    $held = (string) DB::table('waitlist_entries')->where('id', $entry)->value('offered_appointment_id');

    travelTo($start->setTime(9, 30));
    ExpireWaitlistOfferJob::dispatchSync($held, $store->business->id);

    expect(agendaChanges())->toBe(['ofrecida', 'vencida'])
        ->and(agendaUpdates()[0]->appointment)->toMatchArray(['id' => $held, 'estado' => 'apartada'])
        ->and(agendaUpdates()[1]->appointment)->toMatchArray(['id' => $held, 'estado' => 'vencida']);
});

it('R47: sends an offer that the customer accepts', function (): void {
    [$store, $customer] = liveAgendaStore();
    $entry = $store->offer($customer, $store->day->setTime(7, 0));

    postJson("/api/v1/cuenta/lista-de-espera/{$entry}/aceptacion")->assertOk();

    expect(agendaChanges())->toBe(['aceptada'])
        ->and(agendaUpdates()[0]->appointment['estado'])->toBe('confirmada');
});

it('R47: sends nothing when the transaction of the change rolls back', function (): void {
    [$store, $customer] = liveAgendaStore();
    $appointment = $store->appointment($customer);

    try {
        DB::transaction(function () use ($appointment): void {
            app(AppointmentEvents::class)->publish(new AppointmentChanged($appointment->id, $appointment->business_id, AppointmentChange::Booked));

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    expect(agendaChanges())->toBe([]);
});
