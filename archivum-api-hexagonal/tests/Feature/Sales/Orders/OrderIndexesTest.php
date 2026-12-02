<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\RefreshDatabaseAsOwner;

pest()->use(RefreshDatabaseAsOwner::class);

/**
 * Flatten every plan node name and index name from an EXPLAIN (FORMAT JSON) plan tree.
 *
 * @param  array<string, mixed>  $node
 * @return list<string>
 */
function explainNodes(array $node): array
{
    $entries = [];

    if (isset($node['Node Type']) && is_string($node['Node Type'])) {
        $entries[] = $node['Node Type'];
    }

    if (isset($node['Index Name']) && is_string($node['Index Name'])) {
        $entries[] = $node['Index Name'];
    }

    foreach ($node['Plans'] ?? [] as $child) {
        if (is_array($child)) {
            array_push($entries, ...explainNodes($child));
        }
    }

    return $entries;
}

it('declares the indexes on orders and order_lines for paginated listings and line lookups', function () {
    $ordersIndex = collect(Schema::getIndexes('orders'))
        ->first(fn (array $index): bool => ! $index['unique'] && $index['columns'] === ['business_id', 'created_at', 'id']);

    $linesIndex = collect(Schema::getIndexes('order_lines'))
        ->first(fn (array $index): bool => ! $index['unique'] && $index['columns'] === ['business_id', 'order_id']);

    expect($ordersIndex)->not->toBeNull()
        ->and($linesIndex)->not->toBeNull();
});

it('uses the indexes when paging owner orders and reading lines by order across thousands of rows', function () {
    $businessId = (string) DB::table('businesses')->insertGetId([
        'name' => 'Perfumería Índice',
        'slug' => 'perfumeria-indice',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app(BusinessTransaction::class)->scope($businessId);

    $userId = (string) DB::table('users')->insertGetId([
        'name' => 'Cliente',
        'email' => 'cliente-indice@example.test',
        'password' => bcrypt('secret-password-12'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $customerId = (string) DB::table('customers')->insertGetId([
        'business_id' => $businessId,
        'user_id' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $perfumeId = (string) DB::table('perfumes')->insertGetId([
        'business_id' => $businessId,
        'brand' => 'Casa',
        'name' => 'Ámbar',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $variantId = (string) DB::table('perfume_variants')->insertGetId([
        'business_id' => $businessId,
        'perfume_id' => $perfumeId,
        'size_ml' => 100,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $now = now();
    $orderIds = [];
    $orderRows = [];
    $lineRows = [];

    for ($i = 0; $i < 1500; $i++) {
        $orderId = (string) Str::uuid7();
        $orderIds[] = $orderId;
        $ts = $now->copy()->subSeconds($i);

        $orderRows[] = [
            'id' => $orderId,
            'business_id' => $businessId,
            'customer_id' => $customerId,
            'status' => 'confirmed',
            'subtotal' => 50000,
            'due_now' => 25000,
            'paid' => 25000,
            'balance' => 25000,
            'deposit_percent' => 50,
            'expires_at' => $ts->copy()->addHour(),
            'created_at' => $ts,
            'updated_at' => $ts,
        ];

        $lineRows[] = [
            'id' => (string) Str::uuid7(),
            'business_id' => $businessId,
            'order_id' => $orderId,
            'kind' => 'bottle',
            'perfume_variant_id' => $variantId,
            'quantity' => 1,
            'unit_price' => 50000,
            'status' => 'pending',
            'created_at' => $ts,
            'updated_at' => $ts,
        ];
    }

    foreach (array_chunk($orderRows, 500) as $chunk) {
        DB::table('orders')->insert($chunk);
    }

    foreach (array_chunk($lineRows, 500) as $chunk) {
        DB::table('order_lines')->insert($chunk);
    }

    DB::statement('ANALYZE orders');
    DB::statement('ANALYZE order_lines');

    $ordersPlanJson = DB::scalar(
        'EXPLAIN (FORMAT JSON) SELECT * FROM orders WHERE business_id = ? ORDER BY created_at DESC, id DESC LIMIT 15',
        [$businessId],
    );
    $ordersPlan = json_decode((string) $ordersPlanJson, true, 512, JSON_THROW_ON_ERROR);
    $ordersNodes = explainNodes($ordersPlan[0]['Plan']);

    expect($ordersNodes)->toContain('orders_business_id_created_at_id_index')
        ->and($ordersNodes)->not->toContain('Seq Scan');

    $sampleIds = array_slice($orderIds, 0, 15);
    $placeholders = implode(', ', array_fill(0, count($sampleIds), '?'));
    $linesPlanJson = DB::scalar(
        "EXPLAIN (FORMAT JSON) SELECT * FROM order_lines WHERE business_id = ? AND order_id IN ({$placeholders})",
        [$businessId, ...$sampleIds],
    );
    $linesPlan = json_decode((string) $linesPlanJson, true, 512, JSON_THROW_ON_ERROR);
    $linesNodes = explainNodes($linesPlan[0]['Plan']);

    expect($linesNodes)->toContain('order_lines_business_id_order_id_index')
        ->and($linesNodes)->not->toContain('Seq Scan');
});
