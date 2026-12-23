<?php

declare(strict_types=1);

namespace Tests\Support\Assistant;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\json;

/** Talks to the MCP server through its route, as the assistant of a store does. */
final class McpClient
{
    /** Issue the token of a store with the command, as whoever operates the server does. */
    public static function token(string $slug): string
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
    public static function send(?string $token, string $method = 'tools/list', array $params = []): TestResponse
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

    /**
     * Call one tool and answer its result.
     *
     * @param  array<string, mixed>  $arguments
     */
    public static function call(string $token, string $tool, array $arguments = []): mixed
    {
        return self::send($token, 'tools/call', ['name' => $tool, 'arguments' => (object) $arguments])->assertOk()->json('result');
    }
}
