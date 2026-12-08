<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Catalog\Perfumes\Domain\Entities\Perfume;
use Src\Decants\Bottles\Infrastructure\Persistence\Models\DecantBottleModel;
use Src\Sales\Orders\Infrastructure\Persistence\Models\OrderLineModel;
use Src\Sales\Orders\Infrastructure\Persistence\Models\OrderModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\Catalog\StoredPerfumes;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\getJson;

pest()->use(RefreshDatabaseAsOwner::class);

const DECEMBER_SALES = '/api/v1/panel/reportes/mas-vendidos?desde=2026-12-01&hasta=2026-12-05';

/** Store a perfume of the business with presentations of 50 and 100 ml. */
function soldPerfume(StaffedBusiness $business, string $name): Perfume
{
    return StoredPerfumes::create($business->business->id, 'Casa Ficticia', $name, variants: [[50, 90000, 90000], [100, 150000, 150000]]);
}

/**
 * Store an order with one line of a perfume: bottles of a presentation or, with ml, a decant of an open bottle of it.
 */
function sale(StaffedBusiness $business, Perfume $perfume, int $quantity = 1, ?int $ml = null, string $order = 'confirmed', ?string $line = null, string $at = '2026-12-03T10:00:00-06:00', int $variant = 0): void
{
    $businessId = $business->business->id;
    app(BusinessTransaction::class)->run($businessId, function () use ($business, $businessId, $perfume, $quantity, $ml, $order, $line, $at, $variant): void {
        $customer = DB::table('customers')->where('business_id', $businessId)->where('user_id', $business->customer->id)->value('id');
        $stored = OrderModel::factory()->create(['business_id' => $businessId, 'customer_id' => $customer, 'status' => $order, 'created_at' => $at]);
        $variantId = $perfume->variants[$variant]->id->value;
        $columns = $ml === null
            ? ['kind' => 'bottle', 'perfume_variant_id' => $variantId, 'quantity' => $quantity, 'status' => $line ?? 'pending']
            : ['kind' => 'decant', 'decant_bottle_id' => DecantBottleModel::factory()->forPresentation($businessId, $variantId, 100)->create()->id,
                'ml' => $ml, 'quantity' => 1, 'status' => $line ?? 'reserved'];
        OrderLineModel::query()->create(['id' => (string) Str::uuid7(), 'business_id' => $businessId, 'order_id' => $stored->id, 'unit_price' => 1000, ...$columns]);
    });
}

it('adds up the bottles and the decants of each perfume in all its presentations, by bottles', function () {
    $business = actingAsOwner();
    $oud = soldPerfume($business, 'Oud');
    $rose = soldPerfume($business, 'Rosa');
    sale($business, $oud);
    sale($business, $oud, 2, variant: 1);
    sale($business, $oud, ml: 5);
    sale($business, $rose);
    sale($business, $rose, ml: 10);
    sale($business, $rose, ml: 2, variant: 1);

    getJson(DECEMBER_SALES)->assertOk()->assertExactJson(['data' => [
        ['perfume' => ['id' => $oud->id->value, 'marca' => 'Casa Ficticia', 'nombre' => 'Oud'], 'botellas' => 3, 'decants' => 1, 'ml_decants' => 5],
        ['perfume' => ['id' => $rose->id->value, 'marca' => 'Casa Ficticia', 'nombre' => 'Rosa'], 'botellas' => 1, 'decants' => 2, 'ml_decants' => 12],
    ]]);
    getJson(DECEMBER_SALES.'&orden=decants')->assertOk()->assertJsonPath('data.*.perfume.nombre', ['Rosa', 'Oud']);
    getJson(DECEMBER_SALES.'&limite=1')->assertOk()->assertJsonPath('data.*.perfume.nombre', ['Oud']);
});

it('counts only the paid orders, without the lines that were not delivered', function () {
    $business = actingAsOwner();
    $oud = soldPerfume($business, 'Oud');
    foreach (['confirmed', 'ordered', 'ready', 'delivered', 'pending_payment', 'cancelled', 'expired'] as $status) {
        sale($business, $oud, order: $status);
    }
    sale($business, $oud, line: 'unavailable');
    sale($business, $oud, ml: 5, line: 'released');
    sale($business, $oud, ml: 5, line: 'prepared');

    getJson(DECEMBER_SALES)->assertOk()->assertJsonPath('data.0.botellas', 4)->assertJsonPath('data.0.decants', 1);
});

it('takes the days in the time zone of the store, both included', function () {
    $business = actingAsOwner();
    $oud = soldPerfume($business, 'Oud');
    sale($business, $oud, 1, at: '2026-11-30T23:59:59-06:00');
    sale($business, $oud, 10, at: '2026-12-01T00:00:00-06:00');
    sale($business, $oud, 100, at: '2026-12-05T23:59:59-06:00');
    sale($business, $oud, 1000, at: '2026-12-06T00:00:00-06:00');

    getJson(DECEMBER_SALES)->assertOk()->assertJsonPath('data.0.botellas', 110);
});

it('R54: never counts what another store sold', function () {
    $other = StaffedBusiness::create();
    sale($other, soldPerfume($other, 'Ajeno'));
    actingAsOwner();

    getJson(DECEMBER_SALES)->assertOk()->assertExactJson(['data' => []]);

    // Without a business in the transaction the view shows nothing: it runs with the policies of who asks.
    expect(DB::table('v_perfume_sales')->count())->toBe(0);
});

it('answers 422 datos-invalidos to a period, an order or a limit that is not valid', function (string $query, string $field) {
    actingAsOwner();

    getJson('/api/v1/panel/reportes/mas-vendidos?'.$query)->assertUnprocessable()->assertJsonStructure(['errores' => [$field]]);
})->with([
    'no days' => ['', 'desde'],
    'backwards' => ['desde=2026-12-05&hasta=2026-12-01', 'hasta'],
    'unknown order' => ['desde=2026-12-01&hasta=2026-12-05&orden=precio', 'orden'],
    'limit too low' => ['desde=2026-12-01&hasta=2026-12-05&limite=0', 'limite'],
    'limit too high' => ['desde=2026-12-01&hasta=2026-12-05&limite=51', 'limite'],
]);

it('forbids the staff and the customers, and asks a visitor for a session', function (string $role, int $status) {
    actingAsRole($role);

    getJson(DECEMBER_SALES)->assertStatus($status);
})->with([['colaborador', 403], ['cliente', 403], ['visitante', 401]]);
