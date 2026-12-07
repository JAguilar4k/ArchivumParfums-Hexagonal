<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Http\Controllers;

use Closure;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final readonly class HealthController
{
    public function __invoke(): JsonResponse
    {
        $dependency = 'database';

        try {
            $connection = DB::connection('pgsql');
            $this->checkPostgres($connection, fn () => $connection->select('select 1'));

            $dependency = 'cache';
            $this->checkCache();
        } catch (Throwable $exception) {
            Log::warning('Health check failed.', ['dependency' => $dependency, 'exception' => $exception]);

            abort(503);
        }

        return new JsonResponse(['estado' => 'ok']);
    }

    private function checkPostgres(ConnectionInterface $connection, Closure $check): void
    {
        $connection->transaction(function () use ($connection, $check): void {
            $connection->statement("SET LOCAL statement_timeout = '2s'");
            $connection->statement("SET LOCAL transaction_timeout = '2100ms'");
            $check();
        });
    }

    private function checkCache(): void
    {
        $startedAt = hrtime(true);
        $cache = Cache::store();
        $store = $cache instanceof CacheRepository ? $cache->getStore() : null;

        if ($store instanceof DatabaseStore) {
            $this->checkPostgres($store->getConnection(), fn () => $this->checkCacheKey($cache));
        } else {
            $this->checkCacheKey($cache);
        }

        if (hrtime(true) - $startedAt > 2_000_000_000) {
            throw new RuntimeException('The cache health check exceeded two seconds.');
        }
    }

    private function checkCacheKey(Repository $cache): void
    {
        $key = 'health:'.Str::uuid7();

        if (! $cache->put($key, $key, 10)) {
            throw new RuntimeException('The health check key could not be written to the cache.');
        }

        try {
            $value = $cache->get($key);
        } finally {
            $deleted = $cache->forget($key);
        }

        if ($value !== $key || ! $deleted) {
            throw new RuntimeException('The health check key could not be read back or deleted.');
        }
    }
}
