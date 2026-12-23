<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Models\AppointmentModel;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;
use Src\Scheduling\Calendar\Infrastructure\Jobs\SyncAppointmentEventJob;
use Src\Scheduling\Calendar\Infrastructure\Jobs\SyncBusyTimesJob;
use Src\Scheduling\ScheduleBlocks\Infrastructure\Persistence\Models\ScheduleBlockModel;
use Src\Shared\Infrastructure\Console\SyncCalendarsCommand;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Decants\OpenBottle;
use Tests\Support\Notifications\FakeCustomerNotifier;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Scheduling\FakeGoogleEvents;
use Tests\Support\Scheduling\GoogleCalendar;
use Tests\Support\Scheduling\WaitlistStore;
use Tests\Support\Shared\ScopesQueriesToBusiness;

use function Pest\Laravel\artisan;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;

uses(RefreshDatabaseAsOwner::class, ScopesQueriesToBusiness::class);

const FREE_BUSY_URL = 'www.googleapis.com/calendar/v3/freeBusy';

beforeEach(function (): void {
    travelTo('2026-12-23 08:00:00');
    Http::preventStrayRequests();
    FakeCustomerNotifier::install();
    GoogleCalendar::configure();
});

/** A store open that morning, whose person has the calendar connected. */
function busyStore(int $horizon = 30): WaitlistStore
{
    $store = WaitlistStore::create($horizon);
    $store->openMorning();
    GoogleCalendar::connect($store->member);

    return $store;
}

/** An hour of the day of the store, as Google writes it, in UTC. */
function busyAt(WaitlistStore $store, int $hour, int $minute = 0): string
{
    return $store->day->setTime($hour, $minute)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
}

/**
 * What Google answers to a free/busy query.
 *
 * @param  list<array{string, string}>  $ranges
 * @return array<string, mixed>
 */
function freeBusy(array $ranges): array
{
    return ['calendars' => ['primary' => ['busy' => array_map(fn (array $range): array => ['start' => $range[0], 'end' => $range[1]], $ranges)]]];
}

/** Read the calendar of the person of the store, as the worker does. */
function syncBusyTimes(WaitlistStore $store): void
{
    SyncBusyTimesJob::dispatchSync($store->member->id, $store->business->id);
}

/**
 * The hours at which the person of the store can take the service that day.
 *
 * @return list<string>
 */
function freeHours(WaitlistStore $store): array
{
    $answer = getJson('/api/v1/tiendas/'.$store->business->slug.'/disponibilidad?'.http_build_query([
        'servicio' => $store->service->id, 'fecha' => $store->day->format('Y-m-d'),
    ]))->assertOk();

    return array_values(array_unique(array_map(
        fn (string $start): string => new DateTimeImmutable($start)->format('H:i'),
        array_column((array) $answer->json('data'), 'inicia_en'),
    )));
}

/** The blocks of the store that come from a source, in order. */
function blocksFrom(WaitlistStore $store, string $source): int
{
    app(BusinessTransaction::class)->scope($store->business->id);

    return ScheduleBlockModel::query()->where('business_id', $store->business->id)->where('source', $source)->count();
}

it('keeps the busy ranges of the horizon as blocks of that person and takes their hours out of the agenda', function () {
    $store = busyStore();
    $free = freeHours($store);
    Http::fake([FREE_BUSY_URL => Http::response(freeBusy([[busyAt($store, 9), busyAt($store, 11)]]))]);

    syncBusyTimes($store);

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer access-1')
        && $request['items'] === [['id' => 'primary']]
        && new DateTimeImmutable($request['timeMin']) == new DateTimeImmutable('2026-12-23T08:00:00-06:00')
        && new DateTimeImmutable($request['timeMax']) == new DateTimeImmutable('2027-01-23T00:00:00-06:00'));
    $this->scopeQueriesTo($store->business->id);
    $block = ScheduleBlockModel::query()->where('business_id', $store->business->id)->sole();
    expect($block->source)->toBe('google')
        ->and($block->member_id)->toBe($store->member->id)
        ->and($block->starts_at->getTimestamp())->toBe($store->day->setTime(9, 0)->getTimestamp())
        ->and($block->ends_at->getTimestamp())->toBe($store->day->setTime(11, 0)->getTimestamp())
        ->and($block->external_id)->toStartWith('primary|')
        ->and($block->reason)->toBe('Ocupado en Google Calendar')
        ->and($free)->toContain('09:00')
        ->and($free)->toContain('11:00')
        ->and(freeHours($store))->toBe(array_values(array_filter($free, fn (string $hour): bool => $hour >= '11:00')));
});

it('rejects a booking over a busy range like one over a block made by hand', function () {
    $store = busyStore();
    $this->scopeQueriesTo($store->business->id);
    $customer = $store->customer(UserModel::factory()->create());
    $perfume = OpenBottle::ofNewPerfume($store->business->id);
    $owner = MemberModel::factory()->owner()->create(['business_id' => $store->business->id]);
    Http::fake([FREE_BUSY_URL => Http::response(freeBusy([[busyAt($store, 9), busyAt($store, 11)]]))]);
    syncBusyTimes($store);
    Sanctum::actingAs(UserModel::query()->findOrFail($owner->user_id), Ability::namesGrantedTo(AccountRole::Owner, []));

    postJson('/api/v1/panel/citas', [
        'cliente_id' => $customer->id, 'servicio_id' => $store->service->id, 'perfumes' => [$perfume],
        'inicia_en' => $store->day->setTime(9, 0)->format(DATE_ATOM),
    ])->assertConflict();
});

it('replaces the ranges that changed or left and never touches the blocks made by hand', function () {
    $store = busyStore();
    $this->scopeQueriesTo($store->business->id);
    ScheduleBlockModel::factory()->create(['business_id' => $store->business->id, 'member_id' => $store->member->id]);
    $colleague = MemberModel::factory()->create(['business_id' => $store->business->id]);
    ScheduleBlockModel::factory()->create(['business_id' => $store->business->id, 'member_id' => $colleague->id, 'source' => 'google']);
    Http::fake([FREE_BUSY_URL => Http::sequence()
        ->push(freeBusy([[busyAt($store, 9), busyAt($store, 10)], [busyAt($store, 11), busyAt($store, 12)]]))
        ->push(freeBusy([[busyAt($store, 11), busyAt($store, 12)]]))
        ->push(freeBusy([]))]);

    syncBusyTimes($store);
    expect(blocksFrom($store, 'google'))->toBe(3);

    syncBusyTimes($store);
    expect(blocksFrom($store, 'google'))->toBe(2)
        ->and(freeHours($store))->toContain('09:00');

    syncBusyTimes($store);
    expect(blocksFrom($store, 'google'))->toBe(1)
        ->and(blocksFrom($store, 'manual'))->toBe(1);
});

it('keeps the last blocks when Google fails, and the agenda still answers', function (array $body, int $status) {
    $store = busyStore();
    Http::fake([FREE_BUSY_URL => Http::sequence()
        ->push(freeBusy([[busyAt($store, 9), busyAt($store, 11)]]))
        ->push($body, $status)]);
    syncBusyTimes($store);
    $hours = freeHours($store);

    expect(fn () => syncBusyTimes($store))->toThrow(CalendarUnavailableException::class)
        ->and(blocksFrom($store, 'google'))->toBe(1)
        ->and(freeHours($store))->toBe($hours);
})->with([
    'an error of Google' => [[], 500],
    'a calendar it could not read' => [['calendars' => ['primary' => ['errors' => [['reason' => 'notFound']], 'busy' => []]]], 200],
    'an answer without the calendar' => [['calendars' => []], 200],
]);

it('asks for a long horizon in parts', function () {
    $store = busyStore(horizon: 130);
    Http::fake([FREE_BUSY_URL => Http::response(freeBusy([]))]);

    syncBusyTimes($store);

    $asked = Http::recorded()->map(fn (array $pair): array => [$pair[0]['timeMin'], $pair[0]['timeMax']]);
    expect($asked)->toHaveCount(3)
        ->and($asked[0][1])->toBe($asked[1][0])
        ->and($asked[1][1])->toBe($asked[2][0])
        ->and(new DateTimeImmutable($asked[2][1]))->toEqual(new DateTimeImmutable('2027-05-03T00:00:00-06:00'));
});

it('does not let the events of the appointments block their own person, even joined with others', function () {
    $store = busyStore();
    $this->scopeQueriesTo($store->business->id);
    $customer = $store->customer(UserModel::factory()->create())->id;
    $appointment = fn (int $hour, int $minutes): AppointmentModel => $store->appointment($customer, [
        'starts_at' => $store->day->setTime($hour, 0), 'ends_at' => $store->day->setTime($hour, $minutes),
        'blocked_until' => $store->day->setTime($hour, $minutes),
    ]);
    $first = $appointment(9, 59);
    $first->forceFill(['google_event_id' => 'first'])->save();
    Http::fake([FREE_BUSY_URL => Http::response(freeBusy([[busyAt($store, 9), busyAt($store, 11)]]))]);
    syncBusyTimes($store);

    // The rest of the joined range is something else of the person, so it stays blocked.
    expect(freeHours($store))->each->toBeGreaterThanOrEqual('11:00');

    $this->scopeQueriesTo($store->business->id);
    ScheduleBlockModel::query()->where('source', 'google')->update(['ends_at' => $store->day->setTime(9, 59)->format(DATE_ATOM)]);
    expect(freeHours($store))->toContain('10:00');

    // Without its event, the same range is a commitment like any other: moving the appointment inside it is refused.
    $owner = MemberModel::factory()->owner()->create(['business_id' => $store->business->id]);
    Sanctum::actingAs(UserModel::query()->findOrFail($owner->user_id), Ability::namesGrantedTo(AccountRole::Owner, []));
    Queue::fake();
    $move = fn (): TestResponse => \Pest\Laravel\patchJson('/api/v1/panel/citas/'.$first->id, ['inicia_en' => $store->day->setTime(9, 30)->format(DATE_ATOM)]);
    $this->scopeQueriesTo($store->business->id);
    AppointmentModel::query()->whereKey($first->id)->update(['google_event_id' => null]);
    $move()->assertConflict();
    $this->scopeQueriesTo($store->business->id);
    AppointmentModel::query()->whereKey($first->id)->update(['google_event_id' => 'first']);
    $move()->assertOk();
});

it('reads the calendar when the person connects it and forgets its blocks when they disconnect it', function () {
    $store = WaitlistStore::create();
    $store->openMorning();
    $this->scopeQueriesTo($store->business->id);
    Sanctum::actingAs(UserModel::query()->findOrFail($store->member->user_id), ['appointments:view-own']);
    Http::fake([
        GoogleCalendar::TOKEN_URL => Http::response(GoogleCalendar::tokens()),
        GoogleCalendar::REVOKE_URL => Http::response(),
        FREE_BUSY_URL => Http::response(freeBusy([[busyAt($store, 9), busyAt($store, 11)]])),
    ]);
    $free = freeHours($store);

    parse_str((string) parse_url((string) postJson('/api/v1/panel/calendario/conexion')->json('data.url'), PHP_URL_QUERY), $query);
    postJson('/api/v1/panel/calendario/conexion/autorizacion', ['code' => 'code-of-google', 'state' => $query['state'] ?? ''])->assertOk();
    expect(blocksFrom($store, 'google'))->toBe(1);

    ScheduleBlockModel::factory()->create(['business_id' => $store->business->id, 'member_id' => $store->member->id]);
    deleteJson('/api/v1/panel/calendario/conexion')->assertNoContent();
    expect(blocksFrom($store, 'google'))->toBe(0)
        ->and(blocksFrom($store, 'manual'))->toBe(1)
        ->and(freeHours($store))->toBe($free);
});

it('leaves no block when the calendar was disconnected while Google answered', function () {
    $store = busyStore();
    Http::fake([FREE_BUSY_URL => function () use ($store) {
        $this->scopeQueriesTo($store->business->id);
        DB::table('calendar_connections')->delete();

        return Http::response(freeBusy([[busyAt($store, 9), busyAt($store, 11)]]));
    }]);

    syncBusyTimes($store);

    expect(blocksFrom($store, 'google'))->toBe(0);
});

it('reads the calendar again after moving or deleting an event, and not after creating it', function () {
    Queue::fake([SyncBusyTimesJob::class]);
    FakeGoogleEvents::install();
    $store = busyStore();
    $this->scopeQueriesTo($store->business->id);
    $appointment = $store->appointment($store->customer(UserModel::factory()->create())->id);

    SyncAppointmentEventJob::dispatchSync($appointment->id, $store->business->id);
    Queue::assertNothingPushed();

    SyncAppointmentEventJob::dispatchSync($appointment->id, $store->business->id);
    Queue::assertPushed(SyncBusyTimesJob::class, fn (SyncBusyTimesJob $job): bool => $job->memberId === $store->member->id
        && $job->businessId === $store->business->id);
});

it('never writes the blocks of one store in another', function () {
    $first = busyStore();
    $second = busyStore();
    Http::fake([FREE_BUSY_URL => Http::response(freeBusy([[busyAt($first, 9), busyAt($first, 11)]]))]);
    $free = freeHours($second);

    syncBusyTimes($first);
    // A job with the person of one store and the identity of the other finds no connection.
    SyncBusyTimesJob::dispatchSync($first->member->id, $second->business->id);

    expect(blocksFrom($first, 'google'))->toBe(1)
        ->and(blocksFrom($second, 'google'))->toBe(0)
        ->and(freeHours($second))->toBe($free);
    Http::assertSentCount(1);
});

it('runs every fifteen minutes', function () {
    $events = array_values(array_filter(app(Schedule::class)->events(), fn (Event $event): bool => str_contains((string) $event->command, 'archivum:sync-calendars')));

    expect($events)->toHaveCount(1)
        ->and($events[0]->expression)->toBe('*/15 * * * *')
        ->and($events[0]->withoutOverlapping)->toBeTrue();
});

it('skips the schedule without a maintenance password', function () {
    config(['database.connections.pgsql_maintenance.password' => '']);
    Bus::fake();
    Log::spy();

    $command = artisan(SyncCalendarsCommand::class);
    assert($command instanceof PendingCommand);
    $command->assertSuccessful()->run();

    Bus::assertNothingDispatched();
});

it('queues every connected calendar of every store, and the maintenance role never reads a token', function () {
    // The separate maintenance connection needs committed fixtures. Clean them after the test transaction ends.
    inParallel(['businesses', 'users']);
    DB::setDefaultConnection('pgsql_locks');
    try {
        [$first, $second, $expired] = array_map(fn (): WaitlistStore => DB::transaction(fn (): WaitlistStore => busyStore()), range(1, 3));
        app(BusinessTransaction::class)
            ->run($expired->business->id, fn () => DB::table('calendar_connections')->update(['reconnect_required_at' => now()]));
    } finally {
        DB::setDefaultConnection('pgsql');
    }
    Bus::fake();

    $command = artisan(SyncCalendarsCommand::class);
    assert($command instanceof PendingCommand);
    $command->assertSuccessful()->run();

    $queued = Bus::dispatched(SyncBusyTimesJob::class)->map(fn (SyncBusyTimesJob $job): string => $job->memberId)->all();
    expect($queued)->toEqualCanonicalizing([$first->member->id, $second->member->id])
        ->and(fn () => DB::connection('pgsql_maintenance')->table('calendar_connections')->get(['refresh_token']))
        ->toThrow(QueryException::class, 'permission denied');
});
