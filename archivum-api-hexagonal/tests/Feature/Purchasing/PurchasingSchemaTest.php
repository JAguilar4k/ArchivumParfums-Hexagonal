<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Sales\StoredOrders;

pest()->use(RefreshDatabaseAsOwner::class);

/** @return array<string, array<string, int|string>> */
function storedPurchasingRows(StaffedBusiness $business): array
{
    $order = StoredOrders::create($business);
    $businessId = $business->business->id;
    app(BusinessTransaction::class)->scope($businessId);

    $supplierId = (string) Str::uuid7();
    $purchaseId = (string) Str::uuid7();
    $purchaseLineId = (string) Str::uuid7();
    $variantId = $order['variant_id'];

    $rows = [
        'suppliers' => ['id' => $supplierId, 'name' => 'Aromas de Muestra'],
        'supplier_prices' => ['supplier_id' => $supplierId, 'perfume_variant_id' => $variantId, 'cost' => 12000],
        'catalog_imports' => [
            'supplier_id' => $supplierId, 'file_path' => 'catalogos/muestra.csv', 'status' => 'previewed',
            'column_mapping' => '{}', 'stats' => '{}', 'errors' => '[]', 'created_by' => $business->owner->id,
        ],
        'purchase_orders' => ['id' => $purchaseId, 'supplier_id' => $supplierId, 'status' => 'draft', 'total_cost' => 24000, 'paid' => 0],
        'purchase_order_lines' => [
            'id' => $purchaseLineId, 'purchase_order_id' => $purchaseId, 'perfume_variant_id' => $variantId,
            'quantity' => 2, 'unit_cost' => 12000, 'received_quantity' => 0,
        ],
        'order_lines' => [
            'order_id' => $order['order']->id, 'perfume_variant_id' => $variantId, 'kind' => 'bottle',
            'quantity' => 1, 'unit_price' => 15000, 'status' => 'pending', 'purchase_order_line_id' => $purchaseLineId,
        ],
    ];

    foreach ($rows as $table => $row) {
        $rows[$table] = [...$row, 'id' => $row['id'] ?? (string) Str::uuid7(), 'business_id' => $businessId];
        DB::table($table)->insert($rows[$table]);
    }

    return $rows;
}

it('enforces the named purchasing checks under the application role', function (string $table, string $field, int|string $value) {
    $rows = storedPurchasingRows(StaffedBusiness::create());

    expect(DB::scalar('select current_user'))->toBe(config('database.connections.pgsql.username'));
    expect(fn () => DB::transaction(fn (): bool => DB::table($table)->insert([
        ...$rows[$table], 'id' => (string) Str::uuid7(), $field => $value,
    ])))->toThrow(QueryException::class, "{$table}_{$field}_check");
})->with([
    'supplier lead time' => ['suppliers', 'lead_time_days', -1],
    'supplier cost' => ['supplier_prices', 'cost', -1],
    'import status' => ['catalog_imports', 'status', 'invalid'],
    'purchase status' => ['purchase_orders', 'status', 'invalid'],
    'purchase cost' => ['purchase_orders', 'total_cost', -1],
    'amount paid' => ['purchase_orders', 'paid', -1],
    'unit cost' => ['purchase_order_lines', 'unit_cost', -1],
    'ordered quantity' => ['purchase_order_lines', 'quantity', 0],
    'negative receipt' => ['purchase_order_lines', 'received_quantity', -1],
    'receipt above ordered quantity' => ['purchase_order_lines', 'received_quantity', 3],
]);

it('keeps one price per presentation and supplier and one exact supplier name per store', function () {
    $rows = storedPurchasingRows(StaffedBusiness::create());

    expect(fn () => DB::transaction(fn (): bool => DB::table('supplier_prices')->insert([
        ...$rows['supplier_prices'], 'id' => (string) Str::uuid7(), 'cost' => 11000,
    ])))->toThrow(QueryException::class, 'supplier_prices_business_supplier_variant_unique')
        ->and(fn () => DB::transaction(fn (): bool => DB::table('suppliers')->insert([
            ...$rows['suppliers'], 'id' => (string) Str::uuid7(),
        ])))->toThrow(QueryException::class, 'suppliers_business_id_name_unique');
});

it('R56: refuses purchasing references to rows that belong to another business', function (string $table, string $field, string $target, string $targetKey = 'id') {
    $first = StaffedBusiness::create();
    $own = storedPurchasingRows($first);
    $foreign = storedPurchasingRows(StaffedBusiness::create());
    app(BusinessTransaction::class)->scope($first->business->id);

    expect(fn () => DB::transaction(fn (): bool => DB::table($table)->insert([
        ...$own[$table], 'id' => (string) Str::uuid7(), $field => $foreign[$target][$targetKey],
    ])))->toThrow(QueryException::class, "{$table}_{$field}_business_id_foreign");
})->with([
    'supplier price to supplier' => ['supplier_prices', 'supplier_id', 'suppliers'],
    'supplier price to variant' => ['supplier_prices', 'perfume_variant_id', 'purchase_order_lines', 'perfume_variant_id'],
    'import to supplier' => ['catalog_imports', 'supplier_id', 'suppliers'],
    'purchase to supplier' => ['purchase_orders', 'supplier_id', 'suppliers'],
    'purchase line to purchase' => ['purchase_order_lines', 'purchase_order_id', 'purchase_orders'],
    'purchase line to variant' => ['purchase_order_lines', 'perfume_variant_id', 'purchase_order_lines', 'perfume_variant_id'],
    'customer order line to purchase line' => ['order_lines', 'purchase_order_line_id', 'purchase_order_lines'],
]);

it('keeps each purchasing table isolated even in queries without a business filter', function () {
    $first = StaffedBusiness::create();
    $own = storedPurchasingRows($first);
    $other = StaffedBusiness::create();
    $foreign = storedPurchasingRows($other);
    $transaction = app(BusinessTransaction::class);

    foreach (['suppliers', 'supplier_prices', 'catalog_imports', 'purchase_orders', 'purchase_order_lines'] as $table) {
        $transaction->scope(null);
        expect(DB::table($table)->count())->toBe(0);

        $transaction->scope($first->business->id);
        expect(DB::table($table)->pluck('id')->all())->toBe([$own[$table]['id']])
            ->and(fn () => DB::transaction(fn (): bool => DB::table($table)->insert([
                ...$foreign[$table], 'id' => (string) Str::uuid7(),
            ])))->toThrow(QueryException::class, 'violates row-level security policy');
    }
});
