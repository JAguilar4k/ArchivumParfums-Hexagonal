<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Src\Scheduling\Appointments\Domain\Events\AppointmentChanged;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentChange;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Models\AppointmentModel;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;
use Src\Scheduling\Calendar\Infrastructure\Jobs\SyncAppointmentEventJob;
use Src\Scheduling\Waitlist\Infrastructure\Jobs\ExpireWaitlistOfferJob;
use Tests\Support\Decants\OpenBottle;
use Tests\Support\Notifications\FakeCustomerNotifier;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Scheduling\FakeGoogleEvents;
use Tests\Support\Scheduling\GoogleCalendar;
use Tests\Support\Scheduling\WaitlistStore;
use Tests\Support\Shared\ScopesQueriesToBusiness;

use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

uses(RefreshDatabaseAsOwner::class, ScopesQueriesToBusiness::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    FakeCustomerNotifier::install();
    GoogleCalendar::configure();
});

/** The person who attends the appointments of the store, with the calendar connected. */
function connectedStore(): WaitlistStore
{
    $store = WaitlistStore::create();
    $store->business->update(['location_text' => 'Local 2, San Carlos']);
    GoogleCalendar::connect($store->member);

    return $store;
}

/** An appointment of a new customer of the store. */
function calendarAppointment(WaitlistStore $store, string $status = 'confirmed'): AppointmentModel
{
    return $store->appointment($store->customer(UserModel::factory()->create())->id, ['status' => $status]);
}

/** Run the job of an appointment, as the worker does. */
function syncEvent(AppointmentModel $appointment): void
{
    SyncAppointmentEventJob::dispatchSync($appointment->id, $appointment->business_id);
}

/** Google identity of the event of an appointment. */
function eventIdOf(AppointmentModel $appointment): string
{
    return str_replace('-', '', $appointment->id);
}

it('creates, moves and deletes the event of an appointment booked, rescheduled and cancelled in the panel', function () {
    $google = FakeGoogleEvents::install();
    $store = connectedStore();
    $store->openMorning();
    $this->scopeQueriesTo($store->business->id);
    $customer = $store->customer(UserModel::factory()->create(['name' => 'Ana Cliente', 'email' => 'ana@clientes.test']));
    $perfume = OpenBottle::ofNewPerfume($store->business->id);
    $owner = MemberModel::factory()->owner()->create(['business_id' => $store->business->id]);
    Sanctum::actingAs(UserModel::query()->findOrFail($owner->user_id), Ability::namesGrantedTo(AccountRole::Owner, []));
    $at = fn (int $hour): string => $store->day->setTime($hour, 0)->format(DATE_ATOM);

    $id = (string) postJson('/api/v1/panel/citas', [
        'cliente_id' => $customer->id, 'servicio_id' => $store->service->id, 'inicia_en' => $at(9), 'perfumes' => [$perfume],
    ])->assertCreated()->json('data.id');

    $this->scopeQueriesTo($store->business->id);
    $eventId = str_replace('-', '', $id);
    $event = $google->visible()[0];
    expect($google->visible())->toHaveCount(1)
        ->and(DB::table('appointments')->where('id', $id)->value('google_event_id'))->toBe($eventId)
        ->and($event['id'])->toBe($eventId)
        ->and($event['summary'])->toBe($store->service->name)
        ->and($event['location'])->toBe('Local 2, San Carlos')
        ->and($event['description'])->toBe('Perfumes a llevar: '.DB::table('perfumes')->where('id', $perfume)->value('name').'.')
        ->and(new DateTimeImmutable($event['start']['dateTime']))->toEqual(new DateTimeImmutable($at(9)))
        ->and(json_encode($event))->not->toContain('Ana Cliente')
        ->and(json_encode($event))->not->toContain('ana@clientes.test');

    patchJson("/api/v1/panel/citas/{$id}", ['inicia_en' => $at(10)])->assertOk();
    $moved = $google->visible();
    expect($moved)->toHaveCount(1)
        ->and($moved[0]['id'])->toBe($eventId)
        ->and(new DateTimeImmutable($moved[0]['start']['dateTime']))->toEqual(new DateTimeImmutable($at(10)));

    postJson("/api/v1/panel/citas/{$id}/cancelacion")->assertOk();
    $this->scopeQueriesTo($store->business->id);
    expect($google->visible())->toBe([])
        ->and(DB::table('appointments')->where('id', $id)->value('google_event_id'))->toBeNull();
});

it('never leaves two events when the job runs twice', function () {
    $google = FakeGoogleEvents::install();
    $appointment = calendarAppointment(connectedStore());

    syncEvent($appointment);
    syncEvent($appointment);

    expect($google->requests)->toBe(['POST', 'POST', 'PUT'])
        ->and($google->visible())->toHaveCount(1);
});

it('writes the event again when the appointment changes while Google answers', function () {
    $google = FakeGoogleEvents::install();
    $store = connectedStore();
    $appointment = calendarAppointment($store);
    $google->meanwhile = function () use ($appointment, $store): void {
        $this->scopeQueriesTo($store->business->id);
        DB::table('appointments')->where('id', $appointment->id)->update(['status' => 'cancelled', 'cancelled_at' => now()]);
    };

    syncEvent($appointment);

    $this->scopeQueriesTo($store->business->id);
    expect($google->requests)->toBe(['POST', 'DELETE'])
        ->and($google->visible())->toBe([])
        ->and(DB::table('appointments')->where('id', $appointment->id)->value('google_event_id'))->toBeNull();
});

it('leaves alone the event of an appointment attended, missed or still offered', function (string $status) {
    $google = FakeGoogleEvents::install();
    $store = connectedStore();
    $appointment = $store->appointment($store->customer(UserModel::factory()->create())->id, [
        'status' => $status, 'hold_expires_at' => $status === 'held' ? now()->addHour() : null,
    ]);

    syncEvent($appointment);

    expect($google->requests)->toBe([]);
})->with(['completed', 'no_show', 'held', 'expired']);

it('deletes the event of an expired appointment that had one', function () {
    $google = FakeGoogleEvents::install();
    $store = connectedStore();
    $appointment = calendarAppointment($store);
    syncEvent($appointment);
    $this->scopeQueriesTo($store->business->id);
    DB::table('appointments')->where('id', $appointment->id)->update(['status' => 'expired']);

    syncEvent($appointment);

    expect($google->visible())->toBe([]);
});

it('counts as deleted an event the person already deleted, and brings it back when the appointment moves', function () {
    $google = FakeGoogleEvents::install();
    $store = connectedStore();
    $appointment = calendarAppointment($store);
    syncEvent($appointment);
    $google->events[eventIdOf($appointment)]['status'] = 'cancelled';

    syncEvent($appointment);
    expect($google->visible())->toHaveCount(1);

    $google->events[eventIdOf($appointment)]['status'] = 'cancelled';
    $this->scopeQueriesTo($store->business->id);
    DB::table('appointments')->where('id', $appointment->id)->update(['status' => 'cancelled', 'cancelled_at' => now()]);
    syncEvent($appointment);
    $this->scopeQueriesTo($store->business->id);
    expect(DB::table('appointments')->where('id', $appointment->id)->value('google_event_id'))->toBeNull();
});

it('fails to be retried when Google does not answer, without touching the appointment', function (int $status) {
    $google = FakeGoogleEvents::install();
    $google->failure = $status;
    $store = connectedStore();
    $appointment = calendarAppointment($store);

    expect(fn () => syncEvent($appointment))->toThrow(CalendarUnavailableException::class);

    $this->scopeQueriesTo($store->business->id);
    expect(DB::table('appointments')->where('id', $appointment->id)->first(['status', 'google_event_id']))
        ->toEqual((object) ['status' => 'confirmed', 'google_event_id' => null]);

    $google->failure = null;
    syncEvent($appointment);
    expect($google->visible())->toHaveCount(1);
})->with([429, 500, 503]);

it('waits longer before each new attempt', function () {
    $job = new SyncAppointmentEventJob('cita', 'tienda');

    expect($job->tries())->toBe(5)->and($job->backoff())->toBe([10, 60, 300]);
});

it('renews the access token once when Google no longer takes it', function () {
    $appointment = calendarAppointment(connectedStore());
    Http::fake([
        GoogleCalendar::TOKEN_URL => Http::response(['access_token' => 'access-2', 'expires_in' => 3599]),
        'www.googleapis.com/*' => fn (Request $request) => Http::response([], $request->hasHeader('Authorization', 'Bearer access-2') ? 200 : 401),
    ]);

    syncEvent($appointment);

    Http::assertSentCount(3);
});

it('marks the connection to reconnect when Google rejects the refresh token, and the appointment stays', function () {
    $store = connectedStore();
    $appointment = calendarAppointment($store);
    Http::fake([GoogleCalendar::TOKEN_URL => Http::response(['error' => 'invalid_grant'], 400)]);
    travel(2)->hours();

    syncEvent($appointment);

    $this->scopeQueriesTo($store->business->id);
    expect(DB::table('calendar_connections')->value('reconnect_required_at'))->not->toBeNull()
        ->and(DB::table('appointments')->where('id', $appointment->id)->value('status'))->toBe('confirmed');
});

it('queues the event only for a person with a calendar that works, and never for an offer', function (Closure $prepare, AppointmentChange $change, int $jobs) {
    Queue::fake([SyncAppointmentEventJob::class]);
    $store = WaitlistStore::create();
    $prepare($store);
    $appointment = calendarAppointment($store);

    event(new AppointmentChanged($appointment->id, $store->business->id, $change));

    Queue::assertPushed(SyncAppointmentEventJob::class, $jobs);
})->with([
    'connected and booked' => [fn (WaitlistStore $store) => GoogleCalendar::connect($store->member), AppointmentChange::Booked, 1],
    'connected and accepted' => [fn (WaitlistStore $store) => GoogleCalendar::connect($store->member), AppointmentChange::Accepted, 1],
    'connected and offered' => [fn (WaitlistStore $store) => GoogleCalendar::connect($store->member), AppointmentChange::Offered, 0],
    'without a calendar' => [fn (WaitlistStore $store) => null, AppointmentChange::Booked, 0],
    'with a calendar to reconnect' => [
        fn (WaitlistStore $store) => GoogleCalendar::connect($store->member)->update(['reconnect_required_at' => now()]), AppointmentChange::Booked, 0,
    ],
    'with the calendar of a colleague' => [
        fn (WaitlistStore $store) => GoogleCalendar::connect(MemberModel::factory()->create(['business_id' => $store->business->id])), AppointmentChange::Booked, 0,
    ],
]);

it('asks Google for nothing when an offer nobody accepted expires', function () {
    $google = FakeGoogleEvents::install();
    $store = connectedStore();
    $deadline = now()->subMinute()->toDateTimeImmutable();
    $entry = $store->offer($store->customer(UserModel::factory()->create())->id, $deadline);
    $this->scopeQueriesTo($store->business->id);
    $held = (string) DB::table('waitlist_entries')->where('id', $entry)->value('offered_appointment_id');

    ExpireWaitlistOfferJob::dispatchSync($held, $store->business->id);

    $this->scopeQueriesTo($store->business->id);
    expect(DB::table('appointments')->where('id', $held)->value('status'))->toBe('expired')
        ->and($google->requests)->toBe([]);
});
