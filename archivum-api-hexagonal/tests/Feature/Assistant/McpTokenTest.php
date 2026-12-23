<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Contracts\Transport;
use Laravel\Mcp\Server\Tool;
use Laravel\Sanctum\PersonalAccessToken;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Assistant\Mcp\Infrastructure\ArchivumServer;
use Src\Shared\Domain\Contracts\BusinessContext;
use Tests\Support\Assistant\McpClient;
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
    $plain = McpClient::token(TwoBusinesses::FIRST);
    $token = PersonalAccessToken::findToken($plain);
    [, $secret] = explode('|', $plain);

    expect($token?->tokenable?->getKey())->toBe(TwoBusinesses::idOf(TwoBusinesses::FIRST))
        ->and($token?->abilities)->toBe(['mcp:read'])
        ->and($token?->token)->toBe(hash('sha256', $secret))
        ->and(json_encode($token?->getAttributes()))->not->toContain($secret);

    McpClient::send($plain)->assertOk()->assertJsonPath('jsonrpc', '2.0');
});

it('answers 401 without a valid token', function (Closure $token) {
    McpClient::send($token())
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/no-autenticado');
})->with([
    'none' => [fn (): null => null],
    'an unknown one' => [fn (): string => '999999|'.Str::random(40)],
    'a revoked one' => [function (): string {
        $token = McpClient::token(TwoBusinesses::FIRST);
        expect(Artisan::call('archivum:mcp-token', ['tienda' => TwoBusinesses::FIRST, '--revoke' => true]))->toBe(0);

        return $token;
    }],
    'an expired one' => [function (): string {
        $token = McpClient::token(TwoBusinesses::FIRST);
        travel(30 * 24 * 60 + 1)->minutes();

        return $token;
    }],
]);

it('lasts the configured days, longer than a session, and survives the daily pruning', function () {
    config(['archivum.mcp.token_days' => 45]);
    $token = McpClient::token(TwoBusinesses::FIRST);
    travel(44)->days();
    expect(Artisan::call('sanctum:prune-expired', ['--hours' => 24]))->toBe(0);

    McpClient::send($token)->assertOk();
});

it('revokes only the tokens of the store', function () {
    $first = McpClient::token(TwoBusinesses::FIRST);
    $second = McpClient::token(TwoBusinesses::SECOND);
    expect(Artisan::call('archivum:mcp-token', ['tienda' => TwoBusinesses::FIRST, '--revoke' => true]))->toBe(0);

    McpClient::send($first)->assertUnauthorized();
    McpClient::send($second)->assertOk();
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

    McpClient::send($token)->assertForbidden()->assertHeader('Content-Type', 'application/problem+json');
});

it('does not open any other route', function (string $method, string $path) {
    $token = McpClient::token(TwoBusinesses::FIRST);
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
        $text = McpClient::send(McpClient::token($slug), 'tools/call', ['name' => 'probe', 'arguments' => ['tienda' => $other, 'business_id' => TwoBusinesses::idOf($other)]])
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

    $response = McpClient::send(McpClient::token(TwoBusinesses::FIRST), 'tools/call', ['name' => 'probe']);

    expect($response->json('result.isError'))->toBeTrue()
        ->and($response->json('result.content.0.text'))->toContain('read-only transaction');
})->with([
    "insert into cache (key, value, expiration) values ('probe', '', 0)",
    "update businesses set name = 'Otra'",
    'delete from customers',
]);

it('limits the requests of each token', function () {
    config(['archivum.rate_limits.assistant_by_token.attempts' => 1]);
    $token = McpClient::token(TwoBusinesses::FIRST);

    McpClient::send($token)->assertOk();
    McpClient::send($token)->assertTooManyRequests();
    McpClient::send(McpClient::token(TwoBusinesses::FIRST))->assertOk();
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
    $token = McpClient::token(TwoBusinesses::FIRST);

    try {
        $response = McpClient::send($token, 'tools/call', ['name' => 'probe', 'arguments' => ['texto' => 'mariana@clientes.test']]);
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
    $token = McpClient::token(TwoBusinesses::FIRST);
    Auth::forgetGuards();

    call('GET', '/api/v1/mcp', server: ['HTTP_AUTHORIZATION' => "Bearer {$token}"])->assertMethodNotAllowed();
});
