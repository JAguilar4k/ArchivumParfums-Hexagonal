<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\travelTo;

pest()->use(RefreshDatabaseAsOwner::class);

const HACIENDA_RATE_URL = 'https://api.hacienda.go.cr/indicadores/tc/dolar';

beforeEach(function (): void {
    travelTo(new DateTimeImmutable('2026-12-09T05:59:59Z'));
});

it('keeps the global quote table readable and append-only for the application role', function (): void {
    $access = DB::selectOne(
        "select rowsecurity,
                has_table_privilege(current_user, 'public.daily_exchange_rates', 'SELECT') as readable,
                has_table_privilege(current_user, 'public.daily_exchange_rates', 'INSERT') as insertable,
                has_table_privilege(current_user, 'public.daily_exchange_rates', 'UPDATE') as updatable,
                has_table_privilege(current_user, 'public.daily_exchange_rates', 'DELETE') as deletable
           from pg_tables where schemaname = 'public' and tablename = 'daily_exchange_rates'",
    );

    expect((array) $access)->toBe([
        'rowsecurity' => false,
        'readable' => true,
        'insertable' => true,
        'updatable' => false,
        'deletable' => false,
    ])->and(Schema::hasColumn('daily_exchange_rates', 'business_id'))->toBeFalse();
});

it('retries Hacienda once then stores today’s quote globally and skips subsequent runs', function (): void {
    Http::fake([
        HACIENDA_RATE_URL => Http::sequence()->pushStatus(503)->push([
            'venta' => ['fecha' => '2026-12-08', 'valor' => 445.79],
            'compra' => ['fecha' => '2026-12-08', 'valor' => 440.36],
        ]),
    ]);

    expect(Artisan::call('archivum:refresh-exchange-rate'))->toBe(0);
    expect(Artisan::call('archivum:refresh-exchange-rate'))->toBe(0);

    assertDatabaseCount('daily_exchange_rates', 1);
    assertDatabaseHas('daily_exchange_rates', [
        'date' => '2026-12-08',
        'sell' => '445.790000',
        'buy' => '440.360000',
        'source' => 'hacienda',
    ]);
    expect(DB::table('daily_exchange_rates')->value('fetched_at'))->not->toBeNull();
    Http::assertSentCount(2);
});

it('does not store an invalid Hacienda response', function (mixed $sell, mixed $buy, string $buyDate): void {
    Http::fake([
        HACIENDA_RATE_URL => Http::response([
            'venta' => ['fecha' => '2026-12-08', 'valor' => $sell],
            'compra' => ['fecha' => $buyDate, 'valor' => $buy],
        ]),
    ]);

    expect(Artisan::call('archivum:refresh-exchange-rate'))->toBe(1);

    assertDatabaseCount('daily_exchange_rates', 0);
})->with([
    'missing sale' => [null, 440.36, '2026-12-08'],
    'empty sale' => ['', 440.36, '2026-12-08'],
    'nonnumeric sale' => ['dollars', 440.36, '2026-12-08'],
    'nonpositive sale' => [0, 440.36, '2026-12-08'],
    'out of range sale' => [1_000_000_000, 440.36, '2026-12-08'],
    'unrepresentable sale' => [0.0000009, 440.36, '2026-12-08'],
    'invalid buy' => [445.79, -1, '2026-12-08'],
    'different dates' => [445.79, 440.36, '2026-12-07'],
]);

it('leaves the previous rate stored when Hacienda cannot be reached', function (): void {
    DB::table('daily_exchange_rates')->insert(['date' => '2026-12-07', 'sell' => '446', 'buy' => '440', 'source' => 'hacienda']);
    Http::fake([HACIENDA_RATE_URL => Http::failedConnection()]);

    expect(Artisan::call('archivum:refresh-exchange-rate'))->toBe(1);

    assertDatabaseCount('daily_exchange_rates', 1);
    assertDatabaseHas('daily_exchange_rates', ['date' => '2026-12-07', 'sell' => '446.000000']);
});
