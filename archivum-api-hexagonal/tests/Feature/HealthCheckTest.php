<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

use function Pest\Laravel\get;

it('returns 200 over local HTTP in production when PostgreSQL and the configured cache respond', function (string $store) {
    app()->detectEnvironment(fn (): string => 'production');
    config(['cache.default' => $store]);

    get('http://localhost/up')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson(['estado' => 'ok']);
})->with(['database', 'file']);

it('returns a generic 503 problem and logs the cause when a dependency fails', function (string $dependency) {
    $requestId = '0192f0c4-7b1e-7c3a-9f1d-2b6a4e8c0d11';
    $failure = new RuntimeException('Internal failure at service.internal, version 123.45');
    config(['app.debug' => true, 'app.url' => 'http://archivum.test']);

    if ($dependency === 'database') {
        DB::shouldReceive('connection')->once()->with('pgsql')->andThrow($failure);
    } else {
        $store = new class($failure) extends ArrayStore
        {
            public function __construct(private readonly RuntimeException $failure) {}

            public function put(mixed $key, mixed $value, mixed $seconds): never
            {
                throw $this->failure;
            }
        };

        Cache::extend('unavailable', fn (): Repository => new Repository($store));
        config(['cache.default' => 'unavailable', 'cache.stores.unavailable' => ['driver' => 'unavailable']]);
    }

    Log::shouldReceive('warning')->once()->with(
        'Health check failed.',
        Mockery::on(fn (array $context): bool => $context['dependency'] === $dependency
            && $context['exception'] === $failure
            && Context::get('request_id') === $requestId),
    );

    get('/up', ['X-Request-Id' => $requestId])
        ->assertServiceUnavailable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertHeader('X-Request-Id', $requestId)
        ->assertExactJson([
            'type' => 'http://archivum.test/problemas/servicio-no-disponible',
            'title' => __('problems.servicio-no-disponible.title'),
            'status' => 503,
            'detail' => __('problems.servicio-no-disponible.detail'),
            'instance' => 'urn:uuid:'.$requestId,
        ])
        ->assertDontSee($failure->getMessage());
})->with([
    'PostgreSQL is down' => 'database',
    'the configured cache is down' => 'cache',
]);
