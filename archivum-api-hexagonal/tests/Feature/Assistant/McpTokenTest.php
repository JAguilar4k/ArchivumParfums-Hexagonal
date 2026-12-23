<?php

declare(strict_types=1);

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Contracts\Transport;
use Laravel\Mcp\Server\Tool;
use Laravel\Sanctum\PersonalAccessToken;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Assistant\Mcp\Infrastructure\ArchivumServer;
use Src\Shared\Domain\Contracts\BusinessContext;
use Tests\Support\Businesses\TwoBusinesses;
use Tests\Support\Catalog\StoredPerfumes;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\call;
use function Pest\Laravel\json;
use function Pest\Laravel\travel;

pest()->use(RefreshDatabaseAsOwner::class);

beforeEach(function () {
    TwoBusinesses::create();
});

/** Issue the token of a store with the command, as whoever operates the server does. */
function issueMcpToken(string $slug = TwoBusinesses::FIRST): string
{
    expect(Artisan::call('archivum:mcp-token', ['tienda' => $slug]))->toBe(0);
    preg_match('/^\d+\|\w+/m', Artisan::output(), $token);

    return $token[0] ?? '';
}

/**
 * Send one JSON-RPC message to the server with a token.
 *
 * @param  array<string, mixed>  $params
 * @return TestResponse<JsonResponse>
 */
function sendToMcp(?string $token, string $method = 'tools/list', array $params = []): TestResponse
{
    Auth::forgetGuards();

    // The test already runs in a transaction. Going back to a savepoint undoes the read-only mode the request leaves in it.
    DB::beginTransaction();

    try {
        return json('POST', '/api/v1/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params],
            $token === null ? [] : ['Authorization' => "Bearer {$token}"]);
    } finally {
        DB::rollBack();
    }
}

/** Publish one more tool, which only exists in these tests. */
function publishProbe(Tool $probe): void
{
    app()->bind(ArchivumServer::class, fn ($app, array $parameters): ArchivumServer => new class($parameters['transport'], $probe) extends ArchivumServer
    {
        public function __construct(Transport $transport, Tool $probe)
        {
            parent::__construct($transport);
            $this->tools = [$probe];
        }
    });
}

it('issues a token of the store that only reads, shows it once and stores its hash', function () {
    $plain = issueMcpToken();
    $token = PersonalAccessToken::findToken($plain);
    [, $secret] = explode('|', $plain);

    expect($token?->tokenable?->getKey())->toBe(TwoBusinesses::idOf(TwoBusinesses::FIRST))
        ->and($token?->abilities)->toBe(['mcp:read'])
        ->and($token?->token)->toBe(hash('sha256', $secret))
        ->and(json_encode($token?->getAttributes()))->not->toContain($secret);

    sendToMcp($plain)->assertOk()->assertJsonPath('jsonrpc', '2.0');
});

it('answers 401 without a valid token', function (Closure $token) {
    sendToMcp($token())
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/no-autenticado');
})->with([
    'none' => [fn (): null => null],
    'an unknown one' => [fn (): string => '999999|'.Str::random(40)],
    'a revoked one' => [function (): string {
        $token = issueMcpToken();
        expect(Artisan::call('archivum:mcp-token', ['tienda' => TwoBusinesses::FIRST, '--revoke' => true]))->toBe(0);

        return $token;
    }],
    'an expired one' => [function (): string {
        $token = issueMcpToken();
        travel(30 * 24 * 60 + 1)->minutes();

        return $token;
    }],
]);

it('lasts the configured days, longer than a session, and survives the daily pruning', function () {
    config(['archivum.mcp.token_days' => 45]);
    $token = issueMcpToken();
    travel(44)->days();
    expect(Artisan::call('sanctum:prune-expired', ['--hours' => 24]))->toBe(0);

    sendToMcp($token)->assertOk();
});

it('revokes only the tokens of the store', function () {
    $first = issueMcpToken();
    $second = issueMcpToken(TwoBusinesses::SECOND);
    expect(Artisan::call('archivum:mcp-token', ['tienda' => TwoBusinesses::FIRST, '--revoke' => true]))->toBe(0);

    sendToMcp($first)->assertUnauthorized();
    sendToMcp($second)->assertOk();
});

it('refuses an unknown store and days that are not valid', function () {
    expect(Artisan::call('archivum:mcp-token', ['tienda' => 'no-existe']))->toBe(1);
    config(['archivum.mcp.token_days' => 0]);
    expect(Artisan::call('archivum:mcp-token', ['tienda' => TwoBusinesses::FIRST]))->toBe(1);

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('answers 403 to the token of a person', function () {
    $owner = UserModel::query()->findOrFail(TwoBusinesses::userIdOf(TwoBusinesses::actAsOwnerOf(TwoBusinesses::FIRST)->email));
    $token = $owner->createToken('Computadora', ['business:configure'], now()->addHour())->plainTextToken;

    sendToMcp($token)->assertForbidden()->assertHeader('Content-Type', 'application/problem+json');
});

it('does not open any other route', function (string $method, string $path) {
    $token = issueMcpToken();
    Auth::forgetGuards();

    json($method, $path, [], ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
})->with([
    ['GET', '/api/v1/cuenta'],
    ['GET', '/api/v1/panel/perfumes'],
    ['POST', '/api/v1/sesiones/actual/renovacion'],
    ['DELETE', '/api/v1/sesiones/actual'],
]);

it('reaches only the rows of the store of the token, whatever the arguments say', function () {
    StoredPerfumes::create(TwoBusinesses::idOf(TwoBusinesses::FIRST), 'Tom Ford', 'Oud Wood');
    StoredPerfumes::create(TwoBusinesses::idOf(TwoBusinesses::SECOND), 'Byredo', 'Gypsy Water');
    // It does not filter by store: only the row policies of PostgreSQL separate them.
    publishProbe(new class extends Tool
    {
        protected string $name = 'probe';

        public function handle(): Response
        {
            return Response::json([
                'store' => app(BusinessContext::class)->current()->value,
                'perfumes' => DB::table('perfumes')->pluck('name')->all(),
                'customers' => DB::table('customers')->distinct()->pluck('business_id')->all(),
                'appointments' => DB::table('appointments')->distinct()->pluck('business_id')->all(),
            ]);
        }
    });

    foreach ([TwoBusinesses::FIRST => 'Oud Wood', TwoBusinesses::SECOND => 'Gypsy Water'] as $slug => $perfume) {
        $other = $slug === TwoBusinesses::FIRST ? TwoBusinesses::SECOND : TwoBusinesses::FIRST;
        $text = sendToMcp(issueMcpToken($slug), 'tools/call', ['name' => 'probe', 'arguments' => ['tienda' => $other, 'business_id' => TwoBusinesses::idOf($other)]])
            ->assertOk()->json('result.content.0.text');
        $seen = json_decode((string) $text, true);

        expect(data_get($seen, 'store'))->toBe(TwoBusinesses::idOf($slug))
            ->and(data_get($seen, 'perfumes'))->toBe([$perfume])
            ->and(data_get($seen, 'customers'))->toBe([TwoBusinesses::idOf($slug)])
            ->and(data_get($seen, 'appointments'))->toBe([]);
    }
});

it('runs every tool in a transaction that refuses to write', function (string $statement) {
    config(['app.debug' => true]);
    publishProbe(new class($statement) extends Tool
    {
        protected string $name = 'probe';

        public function __construct(private readonly string $statement) {}

        public function handle(): Response
        {
            DB::statement($this->statement);

            return Response::text('It wrote.');
        }
    });

    $response = sendToMcp(issueMcpToken(), 'tools/call', ['name' => 'probe']);

    expect($response->json('result.isError'))->toBeTrue()
        ->and($response->json('result.content.0.text'))->toContain('read-only transaction');
})->with([
    "insert into cache (key, value, expiration) values ('probe', '', 0)",
    "update businesses set name = 'Otra'",
    'delete from customers',
]);

it('limits the requests of each token', function () {
    config(['archivum.rate_limits.assistant_by_token.attempts' => 1]);
    $token = issueMcpToken();

    sendToMcp($token)->assertOk();
    sendToMcp($token)->assertTooManyRequests();
    sendToMcp(issueMcpToken())->assertOk();
});

it('does not write the token nor the arguments in the log when a tool fails', function () {
    $log = storage_path('logs/'.Str::random(12).'.log');
    config(['logging.default' => 'single', 'logging.channels.single.path' => $log, 'app.debug' => false]);
    publishProbe(new class extends Tool
    {
        protected string $name = 'probe';

        public function handle(): never
        {
            throw new RuntimeException('The probe fails.');
        }
    });
    $token = issueMcpToken();

    try {
        $response = sendToMcp($token, 'tools/call', ['name' => 'probe', 'arguments' => ['texto' => 'mariana@clientes.test']]);
        $written = (string) file_get_contents($log);

        expect($response->json('result.isError'))->toBeTrue()
            ->and($response->getContent())->not->toContain('The probe fails.')
            ->and($written)->toContain('The probe fails.')
            ->and($written)->not->toContain(explode('|', $token)[1])
            ->and($written)->not->toContain('mariana@clientes.test');
    } finally {
        app('log')->forgetChannel('single');
        @unlink($log);
    }
});

it('does not keep a session nor answer GET', function () {
    $token = issueMcpToken();
    Auth::forgetGuards();

    call('GET', '/api/v1/mcp', server: ['HTTP_AUTHORIZATION' => "Bearer {$token}"])->assertMethodNotAllowed();
});
