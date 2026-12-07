<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Src\Purchasing\Suppliers\Infrastructure\Persistence\Models\SupplierModel;
use Src\Sales\Orders\Infrastructure\Persistence\Models\OrderLineModel;
use Src\Shared\Domain\ValueObjects\CustomerNotice;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\Notifications\FakeCustomerNotifier;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Sales\StoredOrders;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

pest()->use(RefreshDatabaseAsOwner::class);

const PURCHASES_PATH = '/api/v1/panel/ordenes-de-compra';

/** A supplier of the business that delivers in ten days. */
function purchaseSupplier(StaffedBusiness $business, string $name = 'Aromas de Muestra'): string
{
    return (string) SupplierModel::factory()->create(['business_id' => $business->business->id, 'name' => $name, 'lead_time_days' => 10])->id;
}

/**
 * An order with a bottle that the supplier sells for 9000 colones.
 *
 * @return array{order: string, line: string, variant: string}
 */
function orderWithBottle(StaffedBusiness $business, ?string $supplier, string $status = 'confirmed', bool $withDecant = false): array
{
    ['order' => $order, 'variant_id' => $variant] = StoredOrders::create($business, $status, withDecant: $withDecant);
    app(BusinessTransaction::class)->scope($business->business->id);
    if ($supplier !== null) {
        DB::table('supplier_prices')->insert(['business_id' => $business->business->id, 'supplier_id' => $supplier, 'perfume_variant_id' => $variant, 'cost' => 9000]);
    }

    return ['order' => $order->id, 'line' => (string) DB::table('order_lines')->where('order_id', $order->id)->where('kind', 'bottle')->value('id'), 'variant' => $variant];
}

/** Add to an order another line of a bottle. */
function anotherBottle(StaffedBusiness $business, string $order, string $variant, int $quantity = 1): string
{
    app(BusinessTransaction::class)->scope($business->business->id);

    return (string) OrderLineModel::query()->create([
        'business_id' => $business->business->id, 'order_id' => $order, 'kind' => 'bottle', 'perfume_variant_id' => $variant,
        'quantity' => $quantity, 'unit_price' => 15000, 'status' => 'pending',
    ])->id;
}

/**
 * @param  list<string>  $lines
 * @return TestResponse<Response>
 */
function draftPurchase(string $supplier, array $lines): TestResponse
{
    return postJson(PURCHASES_PATH, ['proveedor_id' => $supplier, 'lineas_de_pedido' => $lines]);
}

/**
 * Draft, send and pay an order, and answer its identifier and the one of its first line.
 *
 * @param  list<string>  $lines
 * @return array{string, string}
 */
function paidPurchase(string $supplier, array $lines): array
{
    $draft = draftPurchase($supplier, $lines)->assertCreated();
    $id = (string) $draft->json('data.id');
    postJson(PURCHASES_PATH.'/'.$id.'/envio')->assertOk();
    postJson(PURCHASES_PATH.'/'.$id.'/pago', ['monto' => 9000])->assertOk();

    return [$id, (string) $draft->json('data.lineas.0.id')];
}

function purchaseColumn(StaffedBusiness $business, string $table, string $id, string $column = 'status'): mixed
{
    app(BusinessTransaction::class)->scope($business->business->id);

    return DB::table($table)->where('id', $id)->value($column);
}

it('R42: drafts an order with the bottles of confirmed orders, grouped by presentation at the cost of the supplier', function (): void {
    $business = actingAsOwner();
    $supplier = purchaseSupplier($business);
    ['order' => $order, 'line' => $line, 'variant' => $variant] = orderWithBottle($business, $supplier);
    $other = anotherBottle($business, $order, $variant, 2);

    $response = draftPurchase($supplier, [$line, $other])->assertCreated()
        ->assertJsonPath('data.estado', 'borrador')
        ->assertJsonPath('data.proveedor.nombre', 'Aromas de Muestra')
        ->assertJsonPath('data.costo_total', 27000)
        ->assertJsonPath('data.esperada_en', null)
        ->assertJsonCount(1, 'data.lineas')
        ->assertJsonPath('data.lineas.0.presentacion_id', $variant)
        ->assertJsonPath('data.lineas.0.cantidad', 3)
        ->assertJsonPath('data.lineas.0.costo_unitario', 9000);
    $id = $response->json('data.id');

    expect($response->json('data.lineas.0.lineas_de_pedido'))->toEqualCanonicalizing([$line, $other])
        ->and($response->headers->get('Location'))->toBe(url(PURCHASES_PATH.'/'.$id))
        ->and(purchaseColumn($business, 'orders', $order))->toBe('confirmed')
        ->and(purchaseColumn($business, 'order_lines', $line))->toBe('pending');
    getJson(PURCHASES_PATH.'/'.$id)->assertOk()->assertJson($response->json());
});

it('points at each line that the order cannot take', function (): void {
    $business = actingAsOwner();
    $supplier = purchaseSupplier($business);
    ['order' => $order, 'line' => $taken] = orderWithBottle($business, $supplier, withDecant: true);
    $unpaid = orderWithBottle($business, $supplier, 'pending_payment')['line'];
    $withoutCost = orderWithBottle($business, null)['line'];
    $foreign = orderWithBottle(StaffedBusiness::create(), null)['line'];
    app(BusinessTransaction::class)->scope($business->business->id);
    $decant = (string) DB::table('order_lines')->where('order_id', $order)->where('kind', 'decant')->value('id');
    draftPurchase($supplier, [$taken])->assertCreated();

    draftPurchase($supplier, [$taken, $unpaid, $withoutCost, $foreign, $decant])->assertUnprocessable()
        ->assertJsonCount(5, 'errores')
        ->assertJsonPath('errores', fn (array $errors): bool => array_keys($errors) === array_map(fn (int $index): string => 'lineas_de_pedido.'.$index, range(0, 4))
            && $errors['lineas_de_pedido.2'] === [__('purchasing.purchase_order.no_supplier_cost')]);
    expect(DB::table('purchase_orders')->count())->toBe(1);
});

it('rejects a supplier of another business, repeated lines and an empty list', function (): void {
    $business = actingAsOwner();
    $supplier = purchaseSupplier($business);
    $line = orderWithBottle($business, $supplier)['line'];
    $foreign = purchaseSupplier(StaffedBusiness::create());

    draftPurchase($foreign, [$line])->assertUnprocessable()->assertJsonStructure(['errores' => ['proveedor_id']]);
    draftPurchase($supplier, [$line, strtoupper($line)])->assertUnprocessable();
    draftPurchase($supplier, [])->assertUnprocessable()->assertJsonStructure(['errores' => ['lineas_de_pedido']]);
});

it('adds and removes lines and edits the notes of a draft only', function (): void {
    $business = actingAsOwner();
    $supplier = purchaseSupplier($business);
    $first = orderWithBottle($business, $supplier)['line'];
    $second = orderWithBottle($business, $supplier)['line'];
    $path = PURCHASES_PATH.'/'.draftPurchase($supplier, [$first])->json('data.id');

    patchJson($path, ['lineas_de_pedido' => [$first, $second]])->assertOk()->assertJsonPath('data.costo_total', 18000)->assertJsonCount(2, 'data.lineas');
    patchJson($path, ['lineas_de_pedido' => [$second], 'notas' => 'Pedir factura'])->assertOk()
        ->assertJsonPath('data.costo_total', 9000)->assertJsonPath('data.notas', 'Pedir factura')
        ->assertJsonPath('data.lineas.0.lineas_de_pedido', [$second]);
    expect(purchaseColumn($business, 'order_lines', $first, 'purchase_order_line_id'))->toBeNull();

    // A line that cannot be taken leaves the draft as it was.
    $unpaid = orderWithBottle($business, $supplier, 'pending_payment')['line'];
    patchJson($path, ['lineas_de_pedido' => [$unpaid]])->assertUnprocessable();
    expect(purchaseColumn($business, 'order_lines', $second, 'purchase_order_line_id'))->not->toBeNull();

    postJson($path.'/envio')->assertOk();
    patchJson($path, ['notas' => 'Tarde'])->assertConflict();
    patchJson($path, ['lineas_de_pedido' => [$first]])->assertConflict();
});

it('sends the draft, orders its bottles and expects it after the lead time of the supplier', function (): void {
    $business = actingAsOwner();
    $supplier = purchaseSupplier($business);
    ['order' => $order, 'line' => $line, 'variant' => $variant] = orderWithBottle($business, $supplier);
    $later = anotherBottle($business, $order, $variant);
    Carbon::setTestNow('2026-12-07 16:00:00 UTC');
    $path = PURCHASES_PATH.'/'.draftPurchase($supplier, [$line])->json('data.id');

    $sent = postJson($path.'/envio')->assertOk()->assertJsonPath('data.estado', 'enviada');

    // The order still waits for another bottle, so it is not ordered yet; its customer cannot cancel it anymore.
    expect(Carbon::parse((string) $sent->json('data.enviada_en')))->toEqual(Carbon::parse('2026-12-07 16:00:00 UTC'))
        ->and(Carbon::parse((string) $sent->json('data.esperada_en')))->toEqual(Carbon::parse('2026-12-17 16:00:00 UTC'))
        ->and(purchaseColumn($business, 'order_lines', $line))->toBe('ordered')
        ->and(purchaseColumn($business, 'orders', $order))->toBe('confirmed');

    $second = draftPurchase($supplier, [$later])->json('data.id');
    postJson(PURCHASES_PATH.'/'.$second.'/envio')->assertOk();
    expect(purchaseColumn($business, 'orders', $order))->toBe('ordered');

    postJson($path.'/envio')->assertConflict();
});

it('does not send a draft with the bottle of an order that its customer cancelled', function (): void {
    $business = actingAsOwner();
    $supplier = purchaseSupplier($business);
    ['order' => $order, 'line' => $line] = orderWithBottle($business, $supplier);
    $path = PURCHASES_PATH.'/'.draftPurchase($supplier, [$line])->json('data.id');
    DB::table('orders')->where('id', $order)->update(['status' => 'cancelled']);

    postJson($path.'/envio')->assertConflict();
    getJson($path)->assertJsonPath('data.estado', 'borrador');
});

it('R44: records the payment of a sent order without any gateway', function (): void {
    $business = actingAsOwner();
    $supplier = purchaseSupplier($business);
    $path = PURCHASES_PATH.'/'.draftPurchase($supplier, [orderWithBottle($business, $supplier)['line']])->json('data.id');

    postJson($path.'/pago', ['monto' => 9000])->assertConflict();
    postJson($path.'/envio')->assertOk();
    postJson($path.'/pago', ['monto' => 0])->assertUnprocessable();
    postJson($path.'/pago', ['monto' => 9000, 'referencia' => 'FACT-1'])->assertOk()
        ->assertJsonPath('data.estado', 'pagada')->assertJsonPath('data.pagado', 9000)->assertJsonPath('data.referencia', 'FACT-1');
    postJson($path.'/pago', ['monto' => 9000])->assertConflict();
    expect(DB::table('payments')->count())->toBe(0);
});

it('R27: receiving the order makes its orders ready and tells each customer', function (): void {
    $notifier = FakeCustomerNotifier::install();
    $business = actingAsOwner();
    $supplier = purchaseSupplier($business);
    $complete = orderWithBottle($business, $supplier);
    $mixed = orderWithBottle($business, $supplier, withDecant: true);
    $draft = draftPurchase($supplier, [$complete['line'], $mixed['line']])->assertCreated();
    $path = PURCHASES_PATH.'/'.$draft->json('data.id');
    $lines = array_map(fn (array $line): array => ['id' => $line['id'], 'cantidad' => 1], $draft->json('data.lineas'));

    postJson($path.'/recepcion', ['lineas' => $lines])->assertConflict();
    postJson($path.'/envio')->assertOk();
    postJson($path.'/pago', ['monto' => 18000])->assertOk();
    postJson($path.'/recepcion', ['lineas' => [$lines[0]]])->assertUnprocessable()->assertJsonStructure(['errores' => ['lineas']]);
    postJson($path.'/recepcion', ['lineas' => $lines])->assertOk()
        ->assertJsonPath('data.estado', 'recibida')->assertJsonPath('data.lineas.0.cantidad_recibida', 1);

    // The decants of the mixed order are not prepared yet (#87).
    expect(purchaseColumn($business, 'orders', $complete['order']))->toBe('ready')
        ->and(purchaseColumn($business, 'order_lines', $complete['line']))->toBe('received')
        ->and(purchaseColumn($business, 'orders', $mixed['order']))->toBe('ordered')
        ->and(purchaseColumn($business, 'order_lines', $mixed['line']))->toBe('received')
        ->and(array_map(fn (array $notice): array => [$notice[0], $notice[3]], $notifier->notices))->toBe([[CustomerNotice::OrderReady, $complete['order']]]);

    foreach (['envio' => [], 'pago' => ['monto' => 1], 'recepcion' => ['lineas' => $lines], 'cancelacion' => []] as $action => $body) {
        postJson($path.'/'.$action, $body)->assertConflict();
    }
});

it('gives the bottles that arrived to the oldest orders when some are missing', function (): void {
    $business = actingAsOwner();
    $supplier = purchaseSupplier($business);
    ['order' => $order, 'line' => $line, 'variant' => $variant] = orderWithBottle($business, $supplier);
    $big = anotherBottle($business, $order, $variant, 2);
    [$id, $purchaseLine] = paidPurchase($supplier, [$line, $big]);

    postJson(PURCHASES_PATH.'/'.$id.'/recepcion', ['lineas' => [['id' => $purchaseLine, 'cantidad' => 4]]])->assertUnprocessable();
    postJson(PURCHASES_PATH.'/'.$id.'/recepcion', ['lineas' => [['id' => $purchaseLine, 'cantidad' => 1]]])->assertOk();

    expect(purchaseColumn($business, 'order_lines', $line))->toBe('received')
        ->and(purchaseColumn($business, 'order_lines', $big))->toBe('ordered')
        ->and(purchaseColumn($business, 'orders', $order))->toBe('ordered');
});

it('makes ready an order whose other bottle the supplier did not have', function (): void {
    $business = actingAsOwner();
    $supplier = purchaseSupplier($business);
    ['order' => $order, 'line' => $line, 'variant' => $variant] = orderWithBottle($business, $supplier);
    $missing = anotherBottle($business, $order, $variant);
    [$id, $purchaseLine] = paidPurchase($supplier, [$line, $missing]);
    DB::table('order_lines')->where('id', $missing)->update(['status' => 'unavailable']);

    postJson(PURCHASES_PATH.'/'.$id.'/recepcion', ['lineas' => [['id' => $purchaseLine, 'cantidad' => 1]]])->assertOk();

    expect(purchaseColumn($business, 'orders', $order))->toBe('ready')
        ->and(purchaseColumn($business, 'order_lines', $missing))->toBe('unavailable');
});

it('cancels a draft and frees its bottles, but not an order already sent', function (): void {
    $business = actingAsOwner();
    $supplier = purchaseSupplier($business);
    $line = orderWithBottle($business, $supplier)['line'];
    $path = PURCHASES_PATH.'/'.draftPurchase($supplier, [$line])->json('data.id');

    postJson($path.'/cancelacion')->assertOk()->assertJsonPath('data.estado', 'cancelada');
    expect(purchaseColumn($business, 'order_lines', $line, 'purchase_order_line_id'))->toBeNull()
        ->and(purchaseColumn($business, 'order_lines', $line))->toBe('pending');
    postJson($path.'/cancelacion')->assertConflict();
    postJson($path.'/envio')->assertConflict();

    [$paid] = paidPurchase($supplier, [$line]);
    postJson(PURCHASES_PATH.'/'.$paid.'/cancelacion')->assertConflict();
    $sent = draftPurchase($supplier, [orderWithBottle($business, $supplier)['line']])->json('data.id');
    postJson(PURCHASES_PATH.'/'.$sent.'/envio')->assertOk();
    postJson(PURCHASES_PATH.'/'.$sent.'/cancelacion')->assertConflict();
});

it('keeps the line of a draft when its order is saved meanwhile', function (): void {
    $business = actingAsOwner();
    $supplier = purchaseSupplier($business);
    ['order' => $order, 'line' => $line] = orderWithBottle($business, $supplier, withDecant: true);
    draftPurchase($supplier, [$line])->assertCreated();

    postJson('/api/v1/panel/pedidos/'.$order.'/preparacion')->assertOk();

    expect(purchaseColumn($business, 'order_lines', $line, 'purchase_order_line_id'))->not->toBeNull();
});

it('R43: filters the orders and adds up what comes, what was paid and what is owed to each supplier', function (): void {
    $other = actingAsOwner();
    $foreign = purchaseSupplier($other);
    paidPurchase($foreign, [orderWithBottle($other, $foreign)['line']]);

    $business = actingAsOwner();
    $first = purchaseSupplier($business);
    $second = purchaseSupplier($business, 'Bodega de Muestra');
    $send = function (string $supplier) use ($business): string {
        $id = (string) draftPurchase($supplier, [orderWithBottle($business, $supplier)['line']])->json('data.id');
        postJson(PURCHASES_PATH.'/'.$id.'/envio')->assertOk();

        return $id;
    };

    [$received, $line] = paidPurchase($first, [orderWithBottle($business, $first)['line']]);
    postJson(PURCHASES_PATH.'/'.$received.'/recepcion', ['lineas' => [['id' => $line, 'cantidad' => 1]]])->assertOk();
    [$paid] = paidPurchase($first, [orderWithBottle($business, $first)['line']]);
    $sent = $send($first);
    draftPurchase($first, [orderWithBottle($business, $first)['line']])->assertCreated();
    $cancelled = draftPurchase($first, [orderWithBottle($business, $first)['line']])->json('data.id');
    postJson(PURCHASES_PATH.'/'.$cancelled.'/cancelacion')->assertOk();
    $sentToSecond = $send($second);

    getJson(PURCHASES_PATH)->assertOk()->assertJsonPath('meta.total', 6);
    $ids = fn (string $query): array => array_column((array) getJson(PURCHASES_PATH.$query)->assertOk()->json('data'), 'id');
    expect($ids('?estado=recibida'))->toBe([$received])
        ->and($ids('?por_llegar=1'))->toEqualCanonicalizing([$paid, $sent, $sentToSecond])
        ->and($ids('?por_llegar=1&proveedor_id='.$second))->toBe([$sentToSecond])
        ->and($ids('?proveedor_id='.$foreign))->toBe([]);
    getJson(PURCHASES_PATH.'?estado=perdida')->assertUnprocessable();

    $totals = ['por_llegar' => 2, 'pagado' => 18000, 'por_pagar' => 9000];
    $balances = collect((array) getJson('/api/v1/panel/proveedores')->assertOk()->json('data'))->keyBy('id');
    expect($balances->get($first))->toMatchArray($totals)
        ->and($balances->get($second))->toMatchArray(['por_llegar' => 1, 'pagado' => 0, 'por_pagar' => 9000]);
    getJson('/api/v1/panel/proveedores/'.$first)->assertOk()->assertJsonFragment($totals);
    getJson('/api/v1/panel/proveedores/'.$foreign)->assertNotFound();
});

it('lists the suppliers with the same number of queries whatever their number', function (): void {
    $business = actingAsOwner();
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        getJson('/api/v1/panel/proveedores')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    purchaseSupplier($business);
    $one = $count();
    purchaseSupplier($business, 'Bodega de Muestra');
    purchaseSupplier($business, 'Casa de Muestra');

    expect($count())->toBe($one);
});

it('hides the orders of another business', function (): void {
    $other = actingAsOwner();
    $supplier = purchaseSupplier($other);
    $path = PURCHASES_PATH.'/'.draftPurchase($supplier, [orderWithBottle($other, $supplier)['line']])->json('data.id');
    actingAsOwner();

    getJson($path)->assertNotFound();
    patchJson($path, ['notas' => 'Ajena'])->assertNotFound();
    postJson($path.'/envio')->assertNotFound();
    postJson($path.'/pago', ['monto' => 1])->assertNotFound();
    postJson($path.'/recepcion', ['lineas' => [['id' => $supplier, 'cantidad' => 1]]])->assertNotFound();
    postJson($path.'/cancelacion')->assertNotFound();
});

it('forbids the staff', function (): void {
    $business = actingAsStaff();
    $supplier = purchaseSupplier($business);

    getJson(PURCHASES_PATH)->assertForbidden();
    draftPurchase($supplier, [$supplier])->assertForbidden();
    postJson(PURCHASES_PATH.'/'.$supplier.'/envio')->assertForbidden();
});
