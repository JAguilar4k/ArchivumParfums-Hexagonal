<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Src\Scheduling\Calendar\Application\Services\CalendarAccess;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;
use Src\Scheduling\Calendar\Infrastructure\Jobs\SyncBusyTimesJob;
use Src\Scheduling\Calendar\Infrastructure\Persistence\Models\CalendarConnectionModel;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\MemberId;
use Tests\Support\Businesses\TwoBusinesses;
use Tests\Support\Catalog\FixedBusinessContext;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Scheduling\GoogleCalendar;
use Tests\Support\Shared\ScopesQueriesToBusiness;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;
use function Pest\Laravel\travelTo;

uses(RefreshDatabaseAsOwner::class, ScopesQueriesToBusiness::class);

const CALENDAR_ENDPOINT = '/api/v1/panel/calendario/conexion';

beforeEach(function (): void {
    TwoBusinesses::create();
    GoogleCalendar::configure();
    Http::preventStrayRequests();
    // Reading the busy times of a calendar just connected has its own tests (#183).
    Queue::fake([SyncBusyTimesJob::class]);
    calendarMember(TwoBusinesses::ADVISOR);
    calendarMember(TwoBusinesses::OWNERS[TwoBusinesses::FIRST]);
});

/** The person of the staff behind an email, who attends appointments from now on. */
function calendarMember(string $email): MemberModel
{
    $member = MemberModel::query()->where('user_id', TwoBusinesses::userIdOf($email))->sole();
    $member->update(['attends_appointments' => true]);

    return $member;
}

/**
 * The parameters of the address of Google.
 *
 * @return array<string, string>
 */
function calendarQuery(string $url): array
{
    $query = [];

    foreach (explode('&', (string) parse_url($url, PHP_URL_QUERY)) as $pair) {
        [$name, $value] = explode('=', $pair, 2);
        $query[$name] = rawurldecode($value);
    }

    return $query;
}

/** Ask for the authorization as the person of the session and answer the state Google would send back. */
function calendarState(): string
{
    return calendarQuery((string) postJson(CALENDAR_ENDPOINT)->assertOk()->json('data.url'))['state'];
}

/** The connections of both businesses, read as the owner of the tables. */
function calendarConnections(): int
{
    return CalendarConnectionModel::query()->count();
}

it('answers the address of Google with the two permissions and a state of its own each time', function () {
    TwoBusinesses::actAs(TwoBusinesses::ADVISOR);

    $url = (string) postJson(CALENDAR_ENDPOINT)->assertOk()->json('data.url');
    $query = calendarQuery($url);

    expect($url)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?')
        ->and($url)->not->toContain('client-secret-of-the-tests')
        ->and($query)->toMatchArray([
            'client_id' => 'client-id-of-the-tests',
            'redirect_uri' => 'http://localhost:5173/panel/calendario/autorizacion',
            'response_type' => 'code',
            'scope' => GoogleCalendar::SCOPE,
            'access_type' => 'offline',
        ])
        ->and(strlen($query['state']))->toBe(40)
        ->and(calendarState())->not->toBe($query['state']);
});

it('connects the calendar of the person with the code and keeps both tokens encrypted', function (string $email) {
    travelTo('2026-12-23 10:00:00');
    Http::fake([GoogleCalendar::TOKEN_URL => Http::response(GoogleCalendar::tokens())]);
    TwoBusinesses::actAs($email);

    $answer = postJson(CALENDAR_ENDPOINT.'/autorizacion', ['code' => 'code-of-google', 'state' => calendarState()])
        ->assertOk()
        ->assertExactJson(['data' => ['conectado' => true, 'conectado_en' => '2026-12-23T10:00:00-06:00', 'requiere_reconexion' => false]]);

    Http::assertSent(fn (Request $request): bool => $request->isForm()
        && $request['grant_type'] === 'authorization_code'
        && $request['code'] === 'code-of-google'
        && $request['client_secret'] === 'client-secret-of-the-tests'
        && $request['redirect_uri'] === 'http://localhost:5173/panel/calendario/autorizacion');
    $row = DB::table('calendar_connections')->sole();
    expect($row->member_id)->toBe(calendarMember($email)->id)
        ->and($row->access_token)->not->toContain('access-1')
        ->and($row->refresh_token)->not->toContain('refresh-1')
        ->and(CalendarConnectionModel::query()->sole()->refresh_token)->toBe('refresh-1')
        ->and($answer->getContent())->not->toContain('access-1')
        ->and($answer->getContent())->not->toContain('refresh-1');

    expect(getJson(CALENDAR_ENDPOINT)->assertOk()->json())->toBe($answer->json());
})->with([
    'the staff' => [TwoBusinesses::ADVISOR],
    'an owner who attends appointments' => [TwoBusinesses::OWNERS[TwoBusinesses::FIRST]],
]);

it('answers 422 to a state that is reused, expired, invented or of another person', function (Closure $stateOf) {
    Http::fake([GoogleCalendar::TOKEN_URL => Http::response(GoogleCalendar::tokens())]);
    $state = $stateOf();
    $sent = count(Http::recorded());
    $connections = calendarConnections();
    TwoBusinesses::actAs(TwoBusinesses::ADVISOR);

    postJson(CALENDAR_ENDPOINT.'/autorizacion', ['code' => 'code-of-google', 'state' => $state])
        ->assertUnprocessable()
        ->assertJsonPath('errores.state.0', 'La autorización venció o ya se usó. Conecta el calendario otra vez.');

    expect(Http::recorded())->toHaveCount($sent)
        ->and(calendarConnections())->toBe($connections);
})->with([
    'reused' => [function (): string {
        TwoBusinesses::actAs(TwoBusinesses::ADVISOR);
        $state = calendarState();
        postJson(CALENDAR_ENDPOINT.'/autorizacion', ['code' => 'code-of-google', 'state' => $state])->assertOk();

        return $state;
    }],
    'expired' => [function (): string {
        TwoBusinesses::actAs(TwoBusinesses::ADVISOR);
        $state = calendarState();
        travel(11)->minutes();

        return $state;
    }],
    'invented' => [fn (): string => str_repeat('a', 40)],
    'of another person' => [function (): string {
        TwoBusinesses::actAsOwnerOf(TwoBusinesses::FIRST);

        return calendarState();
    }],
]);

it('does not use up the state of the person when somebody else sends it', function () {
    Http::fake([GoogleCalendar::TOKEN_URL => Http::response(GoogleCalendar::tokens())]);
    TwoBusinesses::actAs(TwoBusinesses::ADVISOR);
    $state = calendarState();

    TwoBusinesses::actAsOwnerOf(TwoBusinesses::FIRST);
    postJson(CALENDAR_ENDPOINT.'/autorizacion', ['code' => 'code-of-google', 'state' => $state])->assertUnprocessable();
    TwoBusinesses::actAs(TwoBusinesses::ADVISOR);
    postJson(CALENDAR_ENDPOINT.'/autorizacion', ['code' => 'code-of-google', 'state' => $state])->assertOk();

    expect(DB::table('calendar_connections')->sole()->member_id)->toBe(calendarMember(TwoBusinesses::ADVISOR)->id);
});

it('answers 422 when Google rejects the code or the person did not allow both permissions', function (array $body, int $status) {
    Http::fake([GoogleCalendar::TOKEN_URL => Http::response($body, $status)]);
    TwoBusinesses::actAs(TwoBusinesses::ADVISOR);

    postJson(CALENDAR_ENDPOINT.'/autorizacion', ['code' => 'code-of-google', 'state' => calendarState()])
        ->assertUnprocessable()
        ->assertJsonPath('errores.code.0', 'Google no dio acceso al calendario. Conéctalo otra vez y acepta los dos permisos.');

    expect(calendarConnections())->toBe(0);
})->with([
    'a rejected code' => [['error' => 'invalid_grant'], 400],
    'only the events' => [[...GoogleCalendar::tokens(), 'scope' => 'https://www.googleapis.com/auth/calendar.events'], 200],
    'no refresh token' => [['access_token' => 'access-1', 'expires_in' => 3599, 'scope' => GoogleCalendar::SCOPE], 200],
]);

it('answers 422 to a request without the code or the state', function () {
    TwoBusinesses::actAs(TwoBusinesses::ADVISOR);

    postJson(CALENDAR_ENDPOINT.'/autorizacion')->assertUnprocessable()->assertJsonStructure(['errores' => ['code', 'state']]);
    postJson(CALENDAR_ENDPOINT.'/autorizacion?code=a&state=b')->assertUnprocessable()->assertJsonStructure(['errores' => ['code', 'state']]);
});

it('answers 503 when Google does not answer and keeps nothing', function (Closure $response) {
    Http::fake([GoogleCalendar::TOKEN_URL => $response]);
    TwoBusinesses::actAs(TwoBusinesses::ADVISOR);

    postJson(CALENDAR_ENDPOINT.'/autorizacion', ['code' => 'code-of-google', 'state' => calendarState()])->assertServiceUnavailable();

    expect(calendarConnections())->toBe(0);
})->with([
    'without connection' => [fn () => throw new ConnectionException('timeout')],
    'an error of Google' => [fn () => Http::response([], 500)],
    'wrong credentials of the installation' => [fn () => Http::response(['error' => 'invalid_client'], 401)],
]);

it('answers 503 to a new connection while the installation has no credentials of Google', function () {
    config(['archivum.google_calendar.client_id' => null]);
    TwoBusinesses::actAs(TwoBusinesses::ADVISOR);

    postJson(CALENDAR_ENDPOINT)->assertServiceUnavailable();
    getJson(CALENDAR_ENDPOINT)->assertOk()->assertExactJson(['data' => ['conectado' => false, 'conectado_en' => null, 'requiere_reconexion' => false]]);
});

it('connects again over the connection the person had', function () {
    $connection = GoogleCalendar::connect(calendarMember(TwoBusinesses::ADVISOR));
    $connection->update(['reconnect_required_at' => now()]);
    Http::fake([GoogleCalendar::TOKEN_URL => Http::response(GoogleCalendar::tokens('access-2', 'refresh-2'))]);
    TwoBusinesses::actAs(TwoBusinesses::ADVISOR);

    getJson(CALENDAR_ENDPOINT)->assertOk()->assertJsonPath('data.requiere_reconexion', true);
    postJson(CALENDAR_ENDPOINT.'/autorizacion', ['code' => 'code-of-google', 'state' => calendarState()])
        ->assertOk()
        ->assertJsonPath('data.requiere_reconexion', false);

    $current = CalendarConnectionModel::query()->sole();
    expect($current->id)->toBe($connection->id)
        ->and($current->refresh_token)->toBe('refresh-2');
});

it('revokes the access in Google and forgets only the connection of that person', function (int $status, array $body) {
    GoogleCalendar::connect(calendarMember(TwoBusinesses::ADVISOR));
    GoogleCalendar::connect($owner = calendarMember(TwoBusinesses::OWNERS[TwoBusinesses::FIRST]));
    Http::fake([GoogleCalendar::REVOKE_URL => Http::response($body, $status)]);
    TwoBusinesses::actAs(TwoBusinesses::ADVISOR);

    deleteJson(CALENDAR_ENDPOINT)->assertNoContent();

    Http::assertSent(fn (Request $request): bool => $request->isForm() && $request['token'] === 'refresh-1');
    expect(CalendarConnectionModel::query()->sole()->member_id)->toBe($owner->id);
    getJson(CALENDAR_ENDPOINT)->assertOk()->assertJsonPath('data.conectado', false);
    deleteJson(CALENDAR_ENDPOINT)->assertNoContent();
    Http::assertSentCount(1);
})->with([
    'revoked now' => [200, []],
    'already revoked in Google' => [400, ['error' => 'invalid_token']],
]);

it('keeps the connection when Google cannot revoke it, so the person can try again', function () {
    GoogleCalendar::connect(calendarMember(TwoBusinesses::ADVISOR));
    Http::fake([GoogleCalendar::REVOKE_URL => Http::response([], 503)]);
    TwoBusinesses::actAs(TwoBusinesses::ADVISOR);

    deleteJson(CALENDAR_ENDPOINT)->assertServiceUnavailable();

    expect(calendarConnections())->toBe(1);
});

it('forbids the connection to whoever does not attend appointments', function (string $email) {
    TwoBusinesses::actAs($email);

    getJson(CALENDAR_ENDPOINT)->assertForbidden();
    postJson(CALENDAR_ENDPOINT)->assertForbidden();
    postJson(CALENDAR_ENDPOINT.'/autorizacion', ['code' => 'a', 'state' => 'b'])->assertForbidden();
    deleteJson(CALENDAR_ENDPOINT)->assertForbidden();
})->with([
    'an owner who does not attend' => [TwoBusinesses::CO_OWNER],
    'a customer' => [TwoBusinesses::CUSTOMER],
]);

it('asks for a session', function () {
    Auth::forgetGuards();

    getJson(CALENDAR_ENDPOINT)->assertUnauthorized();
});

/** The access token the queue would use for that person. */
function calendarTokenOf(MemberModel $member): ?string
{
    app()->instance(BusinessContext::class, new FixedBusinessContext(new BusinessId($member->business_id)));

    return app(CalendarAccess::class)->tokenOf(new MemberId($member->id), now()->toDateTimeImmutable());
}

it('renews the access token only when it is about to expire', function () {
    $connection = GoogleCalendar::connect($member = calendarMember(TwoBusinesses::ADVISOR));
    Http::fake([GoogleCalendar::TOKEN_URL => Http::response(['access_token' => 'access-2', 'expires_in' => 3599])]);

    expect(calendarTokenOf($member))->toBe('access-1');
    Http::assertNothingSent();

    travel(1)->hours();
    expect(calendarTokenOf($member))->toBe('access-2')
        ->and(calendarTokenOf($member))->toBe('access-2');
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request['grant_type'] === 'refresh_token' && $request['refresh_token'] === 'refresh-1');
    expect($connection->refresh()->refresh_token)->toBe('refresh-1');
});

it('marks the connection to reconnect when Google rejects the refresh token and stops asking', function () {
    GoogleCalendar::connect($member = calendarMember(TwoBusinesses::ADVISOR));
    Http::fake([GoogleCalendar::TOKEN_URL => Http::response(['error' => 'invalid_grant'], 400)]);
    travel(1)->hours();

    expect(calendarTokenOf($member))->toBeNull()
        ->and(calendarTokenOf($member))->toBeNull();
    Http::assertSentCount(1);

    TwoBusinesses::actAs(TwoBusinesses::ADVISOR);
    getJson(CALENDAR_ENDPOINT)->assertOk()->assertJsonPath('data.conectado', true)->assertJsonPath('data.requiere_reconexion', true);
});

it('leaves the connection as it was when Google does not answer to a renewal', function () {
    $connection = GoogleCalendar::connect($member = calendarMember(TwoBusinesses::ADVISOR));
    Http::fake([GoogleCalendar::TOKEN_URL => Http::response([], 500)]);
    travel(1)->hours();

    expect(fn () => calendarTokenOf($member))->toThrow(CalendarUnavailableException::class)
        ->and($connection->refresh()->reconnect_required_at)->toBeNull();
});

it('rejects a second connection of a person and one towards a person of another business', function () {
    GoogleCalendar::connect($member = calendarMember(TwoBusinesses::ADVISOR));
    $foreign = clone $member;
    $foreign->business_id = TwoBusinesses::idOf(TwoBusinesses::SECOND);

    expect(fn () => DB::transaction(fn () => GoogleCalendar::connect($member)))
        ->toThrow(QueryException::class, 'calendar_connections_business_id_member_id_unique');

    $this->scopeQueriesTo($foreign->business_id);
    expect(fn () => DB::transaction(fn () => GoogleCalendar::connect($foreign)))
        ->toThrow(QueryException::class, 'calendar_connections_member_id_business_id_foreign');
});
