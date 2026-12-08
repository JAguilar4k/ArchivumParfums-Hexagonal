<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Payments\Payments\Infrastructure\Persistence\Models\PaymentModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\Payments\StoredPayments;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Sales\StoredOrders;

use function Pest\Laravel\getJson;

pest()->use(RefreshDatabaseAsOwner::class);

const DECEMBER_REVENUE = '/api/v1/panel/reportes/ingresos?desde=2026-12-01&hasta=2026-12-05';

/** Store a payment of its own order, confirmed at a moment. */
function revenuePayment(StaffedBusiness $business, int $amount, string $status = 'succeeded', string $gateway = 'onvo', string $at = '2026-12-03T10:00:00-06:00'): PaymentModel
{
    $payment = StoredPayments::create($business, StoredOrders::create($business, 'confirmed')['order'], $status, $gateway, $amount);
    app(BusinessTransaction::class)->run($business->business->id, fn (): int => DB::table('payments')->where('id', $payment->id)->update(['confirmed_at' => $at]));

    return $payment;
}

/** Store a payment on delivery that the owner of the business recorded. */
function revenueManualPayment(StaffedBusiness $business, int $amount): void
{
    $order = StoredOrders::create($business, 'ready')['order'];
    app(BusinessTransaction::class)->run($business->business->id, fn (): PaymentModel => PaymentModel::factory()->create([
        'business_id' => $business->business->id, 'order_id' => $order->id, 'purpose' => 'balance', 'amount' => $amount, 'charged_amount' => $amount,
        'gateway' => 'manual', 'method' => null, 'status' => 'succeeded', 'manual_method' => 'sinpe', 'manual_reference' => 'SINPE 123',
        'recorded_by' => DB::table('members')->where('business_id', $business->business->id)->where('user_id', $business->owner->id)->value('id'),
        'confirmed_at' => '2026-12-03T10:00:00-06:00',
    ]));
}

/** Store a refund of a payment, confirmed at a moment unless it is not confirmed. */
function revenueRefund(StaffedBusiness $business, PaymentModel $payment, int $amount, string $status = 'succeeded', string $at = '2026-12-04T10:00:00-06:00'): void
{
    app(BusinessTransaction::class)->run($business->business->id, fn (): bool => DB::table('refunds')->insert([
        'id' => (string) Str::uuid7(), 'business_id' => $business->business->id, 'payment_id' => $payment->id, 'amount' => $amount,
        'status' => $status, 'confirmed_at' => $status === 'succeeded' ? $at : null, 'created_at' => now(), 'updated_at' => now(),
    ]));
}

it('adds up what the store collected and refunded in the period, in total and by gateway, in colones', function () {
    $business = actingAsOwner();
    $refunded = revenuePayment($business, 20000, 'refunded');
    $partly = revenuePayment($business, 10000, 'partially_refunded', 'paypal');
    revenuePayment($business, 5000);
    revenueManualPayment($business, 7500);
    revenueRefund($business, $refunded, 20000);
    revenueRefund($business, $partly, 4000);

    getJson(DECEMBER_REVENUE)->assertOk()->assertExactJson(['data' => [
        'desde' => '2026-12-01', 'hasta' => '2026-12-05', 'cobrado' => 42500, 'reembolsado' => 24000, 'neto' => 18500,
        'pasarelas' => [
            ['pasarela' => 'onvo', 'cobrado' => 25000, 'reembolsado' => 20000, 'neto' => 5000],
            ['pasarela' => 'paypal', 'cobrado' => 10000, 'reembolsado' => 4000, 'neto' => 6000],
            ['pasarela' => 'manual', 'cobrado' => 7500, 'reembolsado' => 0, 'neto' => 7500],
        ],
    ]]);
});

it('counts no payment or refund that is not confirmed', function () {
    $business = actingAsOwner();
    foreach (['pending', 'failed', 'expired'] as $status) {
        revenuePayment($business, 9000, $status);
    }
    $paid = revenuePayment($business, 5000);
    revenueRefund($business, $paid, 1000, 'pending');
    revenueRefund($business, $paid, 1000, 'failed');

    getJson(DECEMBER_REVENUE)->assertOk()->assertJsonPath('data.cobrado', 5000)->assertJsonPath('data.reembolsado', 0);
});

it('takes the days in the time zone of the store, both included', function () {
    $business = actingAsOwner();
    revenuePayment($business, 1, at: '2026-11-30T23:59:59-06:00');
    revenuePayment($business, 10, at: '2026-12-01T00:00:00-06:00');
    revenuePayment($business, 100, at: '2026-12-05T23:59:59-06:00');
    revenuePayment($business, 1000, at: '2026-12-06T00:00:00-06:00');

    getJson(DECEMBER_REVENUE)->assertOk()->assertJsonPath('data.cobrado', 110);
});

it('takes a refund away on the day it was confirmed and not on the day of its payment', function () {
    $business = actingAsOwner();
    revenueRefund($business, revenuePayment($business, 8000, 'refunded', at: '2026-11-20T10:00:00-06:00'), 8000);

    getJson(DECEMBER_REVENUE)->assertOk()->assertJsonPath('data.cobrado', 0)->assertJsonPath('data.reembolsado', 8000)->assertJsonPath('data.neto', -8000);
});

it('keeps the moment a payment was confirmed when it changes later', function () {
    $business = StaffedBusiness::create();
    $payment = StoredPayments::create($business, StoredOrders::create($business)['order']);

    [$before, $confirmed, $after] = app(BusinessTransaction::class)->run($business->business->id, function () use ($payment): array {
        $read = fn (): mixed => DB::table('payments')->where('id', $payment->id)->value('confirmed_at');
        $before = $read();
        DB::table('payments')->where('id', $payment->id)->update(['status' => 'succeeded']);
        $confirmed = $read();
        DB::table('payments')->where('id', $payment->id)->update(['confirmed_at' => '2026-12-03 10:00:00-06']);
        DB::table('payments')->where('id', $payment->id)->update(['status' => 'refunded', 'refunded_amount' => 7500]);

        return [$before, $confirmed, $read()];
    });

    expect($before)->toBeNull()->and($confirmed)->not->toBeNull()->and($after)->toBe('2026-12-03 10:00:00-06');
});

it('R54: never counts what another store collected', function () {
    revenuePayment(StaffedBusiness::create(), 99000);
    actingAsOwner();

    getJson(DECEMBER_REVENUE)->assertOk()->assertJsonPath('data.cobrado', 0);

    // Without a business in the transaction the view shows nothing: it runs with the policies of who asks.
    expect(DB::table('v_daily_revenue')->count())->toBe(0);
});

it('answers 422 datos-invalidos when a day is absent, malformed or the period ends before it starts', function (string $query, string $field) {
    actingAsOwner();

    getJson('/api/v1/panel/reportes/ingresos'.$query)->assertUnprocessable()->assertJsonStructure(['errores' => [$field]]);
})->with([
    'no days' => ['', 'desde'],
    'no end' => ['?desde=2026-12-01', 'hasta'],
    'malformed' => ['?desde=01/12/2026&hasta=2026-12-05', 'desde'],
    'backwards' => ['?desde=2026-12-05&hasta=2026-12-01', 'hasta'],
]);

it('forbids the staff and the customers, and asks a visitor for a session', function (string $role, int $status) {
    actingAsRole($role);

    getJson(DECEMBER_REVENUE)->assertStatus($status);
})->with([['colaborador', 403], ['cliente', 403], ['visitante', 401]]);
