<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Laravel\Sanctum\Sanctum;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Payments\Payments\Domain\Contracts\PaymentRepository;
use Src\Payments\Payments\Domain\Entities\Payment;
use Src\Payments\Payments\Infrastructure\Jobs\RequestRefundJob;
use Src\Payments\Payments\Infrastructure\Persistence\Repositories\EloquentPaymentRepository;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\Payments\FailPaymentSave;
use Tests\Support\Payments\StoredPayments;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Sales\StoredOrders;

use function Pest\Laravel\artisan;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;
use function Pest\Laravel\travelTo;

pest()->use(RefreshDatabaseAsOwner::class);

beforeEach(function (): void {
    config(['payments.onvo.secret_key' => 'onvo_test_fake', 'payments.paypal.client_id' => 'fake-client', 'payments.paypal.client_secret' => 'fake-secret']);
    Http::preventStrayRequests();
});

/**
 * Let the stored payments wait for their notice and run the reconciliation of #96, as the scheduler does: since #96 it
 * is the reconciliation, and not the customer's query, that asks the provider when no notice arrives.
 */
function reconcileWaitingPayments(): void
{
    travel(Payment::MINUTES_FOR_THE_NOTICE)->minutes();
    $command = artisan('archivum:reconcile-payments');
    assert($command instanceof PendingCommand);
    $command->assertSuccessful();
}

it('creates a charge from server values and ignores browser overrides', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business, withDecant: true)['order'];
    Http::fake(['api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['id' => 'session-1', 'mode' => 'test', 'url' => 'https://checkout.onvopay.com/pay/session-1', 'paymentIntentId' => 'intent-1'], 201)]);

    $response = postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos', ['monto' => 1, 'proposito' => 'saldo', 'estado' => 'confirmado', 'business_id' => (string) Str::uuid7()]);

    $response->assertCreated()->assertJsonPath('data.monto', 8300)->assertJsonPath('data.proposito', 'deposito')
        ->assertJsonPath('data.pasarela', 'onvo')->assertJsonPath('data.estado', 'pendiente')
        ->assertHeader('Location', route('payments.show', ['pago' => $response->json('data.id')]));
    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'pending_payment', 'paid' => 0]);
    assertDatabaseHas('payments', ['id' => $response->json('data.id'), 'business_id' => $business->business->id, 'amount' => 8300, 'status' => 'pending']);
    Http::assertSent(fn (Request $request): bool => $request['lineItems'][0]['unitAmount'] === 830000 && $request['metadata']['businessId'] === $business->business->id);
});

it('charges a decant-only order as a full payment', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business, withBottle: false, withDecant: true)['order'];
    Http::fake(['api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['id' => 'session-1', 'mode' => 'test', 'url' => 'https://checkout.onvopay.com/pay/session-1'], 201)]);

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos')->assertCreated()->assertJsonPath('data.proposito', 'total')->assertJsonPath('data.monto', 800);

    Http::assertSentCount(1);
});

it('confirms SINPE when checkout omits mode', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['id' => 'session-sinpe', 'url' => 'https://checkout.onvopay.com/pay/session-sinpe'], 201),
        'api.onvopay.com/v1/checkout/sessions/session-sinpe' => Http::response(['id' => 'session-sinpe', 'paymentIntentId' => 'intent-sinpe']),
        'api.onvopay.com/v1/payment-intents/intent-sinpe' => Http::response([
            'id' => 'intent-sinpe', 'mode' => 'test', 'amount' => 750_000, 'currency' => 'CRC', 'status' => 'succeeded',
            'paymentMethod' => ['id' => 'method-sinpe', 'mode' => 'test', 'type' => 'mobile_number'],
        ]),
    ]);

    $response = postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos', ['medio' => 'sinpe_movil']);

    $response->assertCreated()->assertJsonPath('data.medio', 'sinpe_movil')->assertJsonPath('data.estado', 'pendiente')
        ->assertJsonPath('data.pasarela', 'onvo')->assertJsonPath('data.moneda_cobrada', 'CRC')->assertJsonPath('data.monto_cobrado', 7500);
    $paymentId = (string) $response->json('data.id');
    getJson('/api/v1/cuenta/pagos/'.$paymentId)->assertOk()->assertJsonPath('data.estado', 'pendiente');
    Http::assertSentCount(1);
    reconcileWaitingPayments();
    getJson('/api/v1/cuenta/pagos/'.$paymentId)->assertOk()->assertJsonPath('data.medio', 'sinpe_movil')
        ->assertJsonPath('data.estado', 'confirmado')->assertJsonPath('data.consulta_pendiente', false);

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseHas('payments', ['id' => $paymentId, 'order_id' => $order->id, 'method' => 'sinpe_mobile', 'status' => 'succeeded', 'capture_reference' => 'intent-sinpe']);
    assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'confirmed', 'paid' => 7500, 'balance' => 7500]);
    assertDatabaseCount('payments', 1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://api.onvopay.com/v1/checkout/sessions/one-time-link'
        && $request['paymentMethodTypes'] === ['mobile_number']
        && $request['lineItems'][0]['unitAmount'] === 750_000);
    Http::assertSentCount(3);
});

it('R38: reads the stored payment without asking the provider or changing it, whatever the browser sends', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];
    $payment = StoredPayments::create($business, $order);
    // The provider would report the charge paid, but the query never asks it.
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/'.$payment->provider_reference => Http::response(['id' => $payment->provider_reference, 'mode' => 'test', 'paymentIntentId' => $payment->capture_reference]),
        'api.onvopay.com/v1/payment-intents/'.$payment->capture_reference => Http::response(['id' => $payment->capture_reference, 'mode' => 'test', 'amount' => 750000, 'currency' => 'CRC', 'status' => 'succeeded']),
    ]);
    $stored = fn (): array => app(BusinessTransaction::class)->run($business->business->id, fn (): array => [
        (array) DB::table('payments')->where('id', $payment->id)->first(),
        (array) DB::table('orders')->where('id', $order->id)->first(),
    ]);
    $before = $stored();
    travel(Payment::MINUTES_FOR_THE_NOTICE + 1)->minutes();

    getJson('/api/v1/cuenta/pagos/'.$payment->id.'?estado=confirmado')->assertOk()->assertJsonPath('data.estado', 'pendiente')->assertJsonPath('data.consulta_pendiente', false);
    getJson('/api/v1/cuenta/pagos/'.$payment->id)->assertOk()->assertJsonPath('data.estado', 'pendiente')->assertHeaderMissing('Retry-After')
        ->assertHeaderMissing('Location');

    Http::assertNothingSent();
    expect($stored())->toBe($before)
        ->and($before[0]['status'])->toBe('pending')
        ->and($before[1]['paid'])->toBe(0);
});

it('records a failed checkout and allows another attempt with the same decant reservation', function (int $status): void {
    $business = actingAsCustomer();
    ['order' => $order, 'bottle' => $bottle] = StoredOrders::create($business, withDecant: true);
    Http::fake(['api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::sequence()
        ->push(['code' => 'declined'], $status)
        ->push(['id' => 'session-retry', 'url' => 'https://checkout.onvopay.com/pay/session-retry'], 201)]);

    $endpoint = '/api/v1/cuenta/pedidos/'.$order->id.'/pagos';
    $failed = postJson($endpoint)->assertCreated()->assertJsonPath('data.estado', 'fallido')->assertJsonPath('data.url_pago', null);
    $retry = postJson($endpoint)->assertCreated()->assertJsonPath('data.estado', 'pendiente');

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseHas('payments', ['id' => $failed->json('data.id'), 'order_id' => $order->id, 'status' => 'failed']);
    assertDatabaseHas('payments', ['id' => $retry->json('data.id'), 'order_id' => $order->id, 'status' => 'pending']);
    assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'pending_payment', 'paid' => 0]);
    assertDatabaseHas('decant_bottles', ['id' => $bottle?->id, 'remaining_ml' => 100, 'reserved_ml' => 5]);
    Http::assertSentCount(2);
})->with([400, 402, 422]);

it('answers 422 before creating a PayPal attempt for a charge above the Orders v2 limit', function (): void {
    $business = actingAsCustomer();
    $business->business->update(['settings' => ['default_gateway' => 'paypal', 'usd_exchange_rate' => 100]]);
    $order = StoredOrders::create($business)['order'];
    app(BusinessTransaction::class)->run($business->business->id, fn () => $order->update([
        'subtotal' => 2_000_000_000, 'due_now' => 1_000_000_000, 'balance' => 1_000_000_000,
    ]));

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos')->assertUnprocessable()
        ->assertJsonPath('detail', 'El monto del cobro supera el máximo de PayPal. Elige otra pasarela o haz un pedido más pequeño.');

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseCount('payments', 0);
    Http::assertNothingSent();
});

it('allows one retry after a failed intent and an expired checkout', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];
    $payment = StoredPayments::create($business, $order);
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/'.$payment->provider_reference => Http::response(['id' => $payment->provider_reference, 'status' => 'expired', 'paymentIntentId' => $payment->capture_reference]),
        'api.onvopay.com/v1/payment-intents/'.$payment->capture_reference => Http::response(['id' => $payment->capture_reference, 'mode' => 'test', 'amount' => 750_000, 'currency' => 'CRC', 'status' => 'failed']),
        'api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['id' => 'session-retry', 'url' => 'https://checkout.onvopay.com/pay/session-retry', 'paymentIntentId' => 'intent-retry'], 201),
    ]);

    reconcileWaitingPayments();
    getJson('/api/v1/cuenta/pagos/'.$payment->id)->assertOk()->assertJsonPath('data.estado', 'fallido')->assertJsonPath('data.consulta_pendiente', false);
    Http::assertSentCount(2);

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'failed', 'refunded_amount' => 0]);
    assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'pending_payment', 'paid' => 0, 'balance' => 7500]);
    $response = postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos', ['medio' => 'tarjeta']);
    $response->assertCreated()->assertJsonPath('data.estado', 'pendiente')->assertJsonPath('data.monto', 7500);
    expect($response->json('data.id'))->not->toBe($payment->id);

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseCount('payments', 2);
    assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'failed']);
    assertDatabaseHas('payments', ['id' => $response->json('data.id'), 'order_id' => $order->id, 'status' => 'pending', 'provider_reference' => 'session-retry', 'capture_reference' => 'intent-retry']);
    assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'pending_payment', 'paid' => 0, 'balance' => 7500]);
    expect(DB::table('payments')->where('order_id', $order->id)->where('status', 'pending')->count())->toBe(1);
    Http::assertSentCount(3);
});

it('records a late approval and one full refund without reactivating a closed order', function (string $status): void {
    Queue::fake();
    $business = actingAsCustomer();
    $fixture = StoredOrders::create($business, withDecant: true);
    $order = $fixture['order'];
    $payment = StoredPayments::create($business, $order, amount: 8300);
    if ($status === 'cancelled') {
        postJson('/api/v1/cuenta/pedidos/'.$order->id.'/cancelacion')->assertOk();
    } else {
        app(BusinessTransaction::class)->scope($business->business->id);
        $order->update(['status' => 'expired']);
        $fixture['bottle']?->update(['reserved_ml' => 0]);
        DB::table('order_lines')->where('order_id', $order->id)->where('kind', 'decant')->update(['status' => 'released']);
    }
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/'.$payment->provider_reference => Http::response(['id' => $payment->provider_reference, 'mode' => 'test', 'paymentIntentId' => $payment->capture_reference]),
        'api.onvopay.com/v1/payment-intents/'.$payment->capture_reference => Http::response(['id' => $payment->capture_reference, 'mode' => 'test', 'amount' => 830000, 'currency' => 'CRC', 'status' => 'succeeded']),
    ]);

    reconcileWaitingPayments();
    reconcileWaitingPayments();
    getJson('/api/v1/cuenta/pagos/'.$payment->id)->assertOk()->assertJsonPath('data.estado', 'confirmado');

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseHas('orders', ['id' => $order->id, 'status' => $status, 'paid' => 8300]);
    assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'succeeded']);
    assertDatabaseHas('refunds', ['payment_id' => $payment->id, 'amount' => 8300, 'status' => 'pending', 'attempted_at' => null]);
    assertDatabaseCount('refunds', 1);
    assertDatabaseHas('decant_bottles', ['id' => $fixture['bottle']?->id, 'remaining_ml' => 100, 'reserved_ml' => 0]);
    // The refund is asked of the provider by its job, apart from the query that confirmed the charge.
    $refundId = (string) DB::table('refunds')->where('payment_id', $payment->id)->value('id');
    Queue::assertPushed(RequestRefundJob::class, 1);
    Queue::assertPushed(RequestRefundJob::class, fn (RequestRefundJob $job): bool => $job->refundId === $refundId && $job->businessId === $business->business->id);
    Http::assertSentCount(2);
})->with(['cancelled', 'expired']);

it('does not capture PayPal approval for a cancelled order', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];
    $payment = StoredPayments::create($business, $order, gateway: 'paypal');
    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/cancelacion')->assertOk();
    Http::fake([
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'fake-token']),
        'api-m.sandbox.paypal.com/v2/checkout/orders/'.$payment->provider_reference => Http::response(['id' => $payment->provider_reference, 'status' => 'APPROVED', 'purchase_units' => [['amount' => ['currency_code' => 'USD', 'value' => '15.00']]]]),
    ]);

    reconcileWaitingPayments();
    getJson('/api/v1/cuenta/pagos/'.$payment->id)->assertOk()->assertJsonPath('data.estado', 'pendiente');

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled', 'paid' => 0]);
    assertDatabaseCount('refunds', 0);
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/capture'));
    Http::assertSentCount(2);
});

it('reconciles an existing payment after the order deadline', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];
    $payment = StoredPayments::create($business, $order);
    app(BusinessTransaction::class)->scope($business->business->id);
    $order->update(['expires_at' => now()->subMinute()]);
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/'.$payment->provider_reference => Http::response(['id' => $payment->provider_reference, 'mode' => 'test', 'paymentIntentId' => $payment->capture_reference]),
        'api.onvopay.com/v1/payment-intents/'.$payment->capture_reference => Http::response(['id' => $payment->capture_reference, 'mode' => 'test', 'amount' => 750000, 'currency' => 'CRC', 'status' => 'succeeded']),
    ]);

    reconcileWaitingPayments();
    getJson('/api/v1/cuenta/pagos/'.$payment->id)->assertOk()->assertJsonPath('data.estado', 'confirmado');
    Http::assertSentCount(2);
});

it('reuses the payment while checkout closure is uncertain', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];
    $payment = StoredPayments::create($business, $order);
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/'.$payment->provider_reference => Http::response(['id' => $payment->provider_reference, 'mode' => 'test', 'status' => 'open', 'paymentIntentId' => $payment->capture_reference]),
        'api.onvopay.com/v1/payment-intents/'.$payment->capture_reference => Http::response(['id' => $payment->capture_reference, 'mode' => 'test', 'amount' => 750000, 'currency' => 'CRC', 'status' => 'requires_payment_method', 'confirmationAttempts' => 1]),
        'api.onvopay.com/v1/checkout/sessions/'.$payment->provider_reference.'/expire' => Http::failedConnection(),
        'api.onvopay.com/v1/payment-intents/'.$payment->capture_reference.'/cancel' => Http::failedConnection(),
    ]);

    reconcileWaitingPayments();
    getJson('/api/v1/cuenta/pagos/'.$payment->id)->assertOk()->assertJsonPath('data.estado', 'pendiente');
    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos')->assertOk()->assertJsonPath('data.id', $payment->id);

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseCount('payments', 1);
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/one-time-link'));
});

it('retains an uncertain creation and returns the same attempt without a second POST', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];
    Http::fake(['api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::failedConnection()]);

    $first = postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos')->assertAccepted()->assertHeader('Retry-After', '30')->assertHeaderMissing('Location')->assertJsonPath('data.consulta_pendiente', true);
    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos')->assertAccepted()->assertJsonPath('data.id', $first->json('data.id'));
    getJson('/api/v1/cuenta/pagos/'.$first->json('data.id'))->assertAccepted()->assertJsonPath('data.consulta_pendiente', true);

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseCount('payments', 1);
    assertDatabaseHas('orders', ['id' => $order->id, 'paid' => 0]);
    Http::assertSentCount(1);
});

it('returns 422 before creating an attempt when sandbox credentials are missing', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];
    config(['payments.onvo.secret_key' => '']);

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos')->assertUnprocessable()->assertJsonPath('detail', __('payments.invalid_configuration'));

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseCount('payments', 0);
    Http::assertNothingSent();
});

it('returns 422 with Spanish validation errors for an unsupported submitted method', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos', ['medio' => 'efectivo'])->assertUnprocessable()->assertJsonStructure(['errores' => ['medio']]);

    Http::assertNothingSent();
});

it('uses the business configuration when the customer omits the gateway', function (): void {
    $business = actingAsCustomer();
    $firstOrder = StoredOrders::create($business)['order'];
    $secondOrder = StoredOrders::create($business)['order'];
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['id' => 'session-1', 'mode' => 'test', 'url' => 'https://checkout.onvopay.com/pay/session-1'], 201),
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'fake-token']),
        'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'order-paypal', 'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=order-paypal']]], 201),
    ]);

    postJson('/api/v1/cuenta/pedidos/'.$firstOrder->id.'/pagos')->assertCreated()->assertJsonPath('data.pasarela', 'onvo');
    $business->business->update(['settings' => ['default_gateway' => 'paypal', 'usd_exchange_rate' => 500]]);
    postJson('/api/v1/cuenta/pedidos/'.$secondOrder->id.'/pagos')->assertCreated()->assertJsonPath('data.pasarela', 'paypal')->assertJsonPath('data.moneda_cobrada', 'USD')->assertJsonPath('data.monto_cobrado', 1500);

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseHas('payments', ['order_id' => $firstOrder->id, 'gateway' => 'onvo']);
    assertDatabaseHas('payments', ['order_id' => $secondOrder->id, 'gateway' => 'paypal', 'charged_amount' => 1500, 'exchange_rate' => '500.000000']);
    Http::assertSentCount(3);
});

it('R36 and R37: lets a customer choose PayPal in USD at an ONVO store', function (): void {
    $business = actingAsCustomer();
    $business->business->update(['settings' => ['default_gateway' => 'onvo', 'usd_exchange_rate' => 500]]);
    $order = StoredOrders::create($business)['order'];
    Http::fake([
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'fake-token']),
        'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'order-paypal', 'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=order-paypal']]], 201),
    ]);

    $response = postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos', ['pasarela' => 'paypal', 'medio' => 'tarjeta'])
        ->assertCreated()->assertJsonPath('data.pasarela', 'paypal')->assertJsonPath('data.moneda_cobrada', 'USD')->assertJsonPath('data.monto_cobrado', 1500);

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseHas('payments', ['id' => $response->json('data.id'), 'gateway' => 'paypal', 'exchange_rate' => '500.000000', 'charged_amount' => 1500]);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/v2/checkout/orders') &&
        $request['purchase_units'][0]['amount'] === ['currency_code' => 'USD', 'value' => '15.00']);
});

it('R36 and R39: confirms the old ONVO outcome before replacing a pending attempt', function (string $providerStatus, string $checkoutStatus, array $choice, ?string $replacementGateway): void {
    $business = actingAsCustomer();
    $business->business->update(['settings' => ['default_gateway' => 'onvo', 'usd_exchange_rate' => 500]]);
    $order = StoredOrders::create($business)['order'];
    $payment = StoredPayments::create($business, $order);
    $sessionUrl = 'https://api.onvopay.com/v1/checkout/sessions/'.$payment->provider_reference;
    $intentUrl = 'https://api.onvopay.com/v1/payment-intents/'.$payment->capture_reference;
    Http::fake([
        $sessionUrl.'/expire' => Http::response(status: $providerStatus === 'canceled' ? 200 : 409),
        $intentUrl.'/cancel' => Http::response(status: $providerStatus === 'canceled' ? 200 : 409),
        $sessionUrl => Http::response(['id' => $payment->provider_reference, 'status' => $checkoutStatus, 'paymentIntentId' => $payment->capture_reference]),
        $intentUrl => Http::response(['id' => $payment->capture_reference, 'mode' => 'test', 'amount' => 750_000, 'currency' => 'CRC', 'status' => $providerStatus]),
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'fake-token']),
        'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'order-paypal', 'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=order-paypal']]], 201),
        'api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['id' => 'session-sinpe', 'url' => 'https://checkout.onvopay.com/pay/session-sinpe'], 201),
    ]);

    $response = postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos', $choice);

    $requests = Http::recorded()->map(fn (array $pair): string => $pair[0]->method().' '.$pair[0]->url())->all();
    expect(array_slice($requests, 0, 4))->toBe(['POST '.$sessionUrl.'/expire', 'POST '.$intentUrl.'/cancel', 'GET '.$sessionUrl, 'GET '.$intentUrl]);
    app(BusinessTransaction::class)->scope($business->business->id);
    if ($replacementGateway !== null) {
        $response->assertCreated()->assertJsonPath('data.pasarela', $replacementGateway)
            ->assertJsonPath('data.medio', $choice['medio'] ?? 'tarjeta');
        assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'expired']);
        assertDatabaseHas('payments', ['id' => $response->json('data.id'), 'gateway' => $replacementGateway, 'status' => 'pending']);
        assertDatabaseCount('payments', 2);

        return;
    }

    $succeeded = $providerStatus === 'succeeded';
    $response->assertOk()->assertJsonPath('data.id', $payment->id)->assertJsonPath('data.estado', $succeeded ? 'confirmado' : 'pendiente');
    assertDatabaseHas('payments', ['id' => $payment->id, 'status' => $succeeded ? 'succeeded' : 'pending']);
    assertDatabaseHas('orders', ['id' => $order->id, 'status' => $succeeded ? 'confirmed' : 'pending_payment', 'paid' => $succeeded ? 7500 : 0]);
    assertDatabaseCount('payments', 1);
    Http::assertSentCount(4);
})->with([
    'switches to PayPal after cancellation' => ['canceled', 'expired', ['pasarela' => 'paypal'], 'paypal'],
    'switches to SINPE within ONVO' => ['canceled', 'expired', ['pasarela' => 'onvo', 'medio' => 'sinpe_movil'], 'onvo'],
    'settles the old charge when it wins the race' => ['succeeded', 'complete', ['pasarela' => 'paypal'], null],
    'keeps the old charge while it processes' => ['processing', 'expired', ['pasarela' => 'paypal'], null],
]);

it('R36: returns the same pending attempt for the same gateway and method', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];
    $payment = StoredPayments::create($business, $order);

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos', ['pasarela' => 'onvo', 'medio' => 'tarjeta'])
        ->assertOk()->assertJsonPath('data.id', $payment->id)->assertHeaderMissing('Location');

    Http::assertNothingSent();
});

it('R36: rejects an invalid gateway or PayPal with SINPE under errores.pasarela', function (array $choice, string $message): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos', $choice)->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')->assertJsonPath('errores.pasarela.0', $message);

    Http::assertNothingSent();
})->with([
    'unknown gateway' => [['pasarela' => 'bitcoin'], 'El valor seleccionado para pasarela de pago no es válido.'],
    'PayPal with SINPE' => [['pasarela' => 'paypal', 'medio' => 'sinpe_movil'], 'La pasarela no admite ese medio de pago.'],
]);

it('R36: abandons a PayPal approval without capturing it', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];
    $payment = StoredPayments::create($business, $order, gateway: 'paypal');
    app(BusinessTransaction::class)->scope($business->business->id);
    $payment->update(['capture_reference' => null]);
    Http::fake([
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'fake-token']),
        'api-m.sandbox.paypal.com/v2/checkout/orders/'.$payment->provider_reference => Http::response([
            'id' => $payment->provider_reference, 'status' => 'APPROVED',
            'purchase_units' => [['amount' => ['currency_code' => 'USD', 'value' => '15.00']]],
        ]),
        'api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['id' => 'session-onvo', 'url' => 'https://checkout.onvopay.com/pay/session-onvo'], 201),
    ]);

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos', ['pasarela' => 'onvo'])->assertCreated()->assertJsonPath('data.pasarela', 'onvo');

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'expired']);
    assertDatabaseHas('orders', ['id' => $order->id, 'paid' => 0]);
    Http::assertSentCount(3);
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/capture'));
});

it('charges in USD with the Hacienda sale rate when the store has no manual rate', function (): void {
    travelTo(new DateTimeImmutable('2026-12-09T05:59:59Z'));
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];
    $business->business->update(['settings' => ['default_gateway' => 'paypal']]);
    Http::fake([
        'api.hacienda.go.cr/indicadores/tc/dolar' => Http::response([
            'venta' => ['fecha' => '2026-12-08', 'valor' => 445.79],
            'compra' => ['fecha' => '2026-12-08', 'valor' => 440.36],
        ]),
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'fake-token']),
        'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'order-paypal', 'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=order-paypal']]], 201),
    ]);

    expect(Artisan::call('archivum:refresh-exchange-rate'))->toBe(0);
    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos')
        ->assertCreated()
        ->assertJsonPath('data.moneda_cobrada', 'USD')
        ->assertJsonPath('data.monto_cobrado', 1682);

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseHas('payments', ['order_id' => $order->id, 'exchange_rate' => '445.790000', 'charged_amount' => 1682]);
    Http::assertSentCount(3);
});

it('returns 422 for SINPE on PayPal or an unset conversion rate', function (bool $withRate): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];
    $business->business->update(['settings' => ['default_gateway' => 'paypal', 'usd_exchange_rate' => $withRate ? 500 : null]]);

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos', ['medio' => $withRate ? 'sinpe_movil' : 'tarjeta'])->assertUnprocessable()->assertJsonPath('detail', __($withRate ? 'payments.unsupported_method' : 'payments.invalid_exchange_rate'));

    Http::assertNothingSent();
})->with([true, false]);

it('returns 422 for unrepresentable USD amounts before creating a payment', function (int $amount, int $rate): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];
    app(BusinessTransaction::class)->scope($business->business->id);
    $order->update(['due_now' => $amount]);
    $business->business->update(['settings' => ['default_gateway' => 'paypal', 'usd_exchange_rate' => $rate]]);

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos')->assertUnprocessable();

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseCount('payments', 0);
    Http::assertNothingSent();
})->with([[1, 500], [7500, 999999999]]);

it('returns 401 without a session for charge query and refund actions', function (): void {
    $business = StaffedBusiness::create();
    $order = StoredOrders::create($business)['order'];
    $payment = StoredPayments::create($business, $order);

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos')->assertUnauthorized();
    getJson('/api/v1/cuenta/pagos/'.$payment->id)->assertUnauthorized();
    postJson('/api/v1/panel/pedidos/'.$order->id.'/reembolsos')->assertUnauthorized();

    Http::assertNothingSent();
});

it('returns 403 to staff roles on customer payment routes', function (string $role): void {
    $business = actingAsRole($role);
    $order = StoredOrders::create($business)['order'];
    $payment = StoredPayments::create($business, $order);

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos')->assertForbidden();
    getJson('/api/v1/cuenta/pagos/'.$payment->id)->assertForbidden();

    Http::assertNothingSent();
})->with(['dueno', 'colaborador']);

it('returns 403 to customers and collaborators on owner refunds', function (string $role): void {
    $business = actingAsRole($role);
    $order = StoredOrders::create($business)['order'];

    postJson('/api/v1/panel/pedidos/'.$order->id.'/reembolsos')->assertForbidden();

    Http::assertNothingSent();
})->with(['cliente', 'colaborador']);

it('returns 404 for another customer or tenant resource and for unknown identities', function (string $target): void {
    $business = actingAsCustomer();
    $other = $target === 'tenant' ? StaffedBusiness::create() : $business;
    $order = StoredOrders::create($other)['order'];
    $payment = StoredPayments::create($other, $order);
    if ($target === 'customer') {
        $user = UserModel::factory()->create();
        CustomerModel::factory()->create(['business_id' => $business->business->id, 'user_id' => $user->id]);
        Sanctum::actingAs($user, ['*']);
    }
    $orderId = $target === 'missing' ? (string) Str::uuid7() : $order->id;
    $paymentId = $target === 'missing' ? (string) Str::uuid7() : $payment->id;

    postJson('/api/v1/cuenta/pedidos/'.$orderId.'/pagos')->assertNotFound()->assertJsonPath('type', url('/problemas/no-encontrado'));
    getJson('/api/v1/cuenta/pagos/'.$paymentId)->assertNotFound();

    Http::assertNothingSent();
})->with(['customer', 'tenant', 'missing']);

it('returns 409 for a cancelled expired confirmed delivered or elapsed order', function (string $status): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business, $status === 'elapsed' ? 'pending_payment' : $status)['order'];
    if ($status === 'elapsed') {
        app(BusinessTransaction::class)->scope($business->business->id);
        $order->update(['expires_at' => now()->subSecond()]);
    }

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos')->assertConflict();

    Http::assertNothingSent();
})->with(['cancelled', 'expired', 'confirmed', 'delivered', 'elapsed']);

it('R29: permits the ready balance and calculates it from paid money', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business, 'ready')['order'];
    Http::fake(['api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['id' => 'session-balance', 'mode' => 'test', 'url' => 'https://checkout.onvopay.com/pay/session-balance'], 201)]);

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos', ['monto' => 1])->assertCreated()->assertJsonPath('data.proposito', 'saldo')->assertJsonPath('data.monto', 7500);

    Http::assertSentCount(1);
});

it('retains the committed attempt if saving its external reference fails', function (): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business)['order'];
    app()->bind(PaymentRepository::class, fn (): FailPaymentSave => new FailPaymentSave(app(EloquentPaymentRepository::class), afterReference: true));
    Http::fake(['api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['id' => 'session-uncertain', 'mode' => 'test', 'url' => 'https://checkout.onvopay.com/pay/session-uncertain'], 201)]);

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos')->assertInternalServerError();
    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos')->assertAccepted()->assertJsonPath('data.consulta_pendiente', true);

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseCount('payments', 1);
    assertDatabaseHas('payments', ['order_id' => $order->id, 'status' => 'pending', 'provider_reference' => null]);
    Http::assertSentCount(1);
});

it('R40: lists every refund of the order to the owner with its payment, line, amount, state and whether it waits for an answer', function (): void {
    $business = actingAsOwner();
    $order = StoredOrders::create($business, 'cancelled')['order'];
    $payment = StoredPayments::create($business, $order, 'partially_refunded');
    app(BusinessTransaction::class)->scope($business->business->id);
    $line = (string) DB::table('order_lines')->where('order_id', $order->id)->value('id');
    DB::table('payments')->where('id', $payment->id)->update(['refunded_amount' => 2000]);
    $ids = collect([Str::uuid7(), Str::uuid7(), Str::uuid7()])->map(fn ($id): string => (string) $id)->sort()->values()->all();
    foreach ([[2000, 'succeeded', null], [1500, 'failed', null], [4000, 'pending', $line]] as $index => [$amount, $status, $lineId]) {
        DB::table('refunds')->insert(['id' => $ids[$index], 'business_id' => $business->business->id, 'payment_id' => $payment->id, 'order_line_id' => $lineId,
            'amount' => $amount, 'status' => $status, 'charged_amount' => $amount, 'attempted_at' => now(), 'provider_reference' => 'refund-listed-'.$index]);
    }

    postJson('/api/v1/panel/pedidos/'.$order->id.'/reembolsos')->assertOk()->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0', ['id' => $ids[0], 'pago' => $payment->id, 'linea' => null, 'monto' => 2000, 'estado' => 'confirmado', 'consulta_pendiente' => false])
        ->assertJsonPath('data.1', ['id' => $ids[1], 'pago' => $payment->id, 'linea' => null, 'monto' => 1500, 'estado' => 'fallido', 'consulta_pendiente' => false])
        // The provider already answered this one with its reference: its notice or the reconciliation confirms it.
        ->assertJsonPath('data.2', ['id' => $ids[2], 'pago' => $payment->id, 'linea' => $line, 'monto' => 4000, 'estado' => 'pendiente', 'consulta_pendiente' => false]);

    Http::assertNothingSent();
});

it('R40: queues again only the refunds that never left for the provider', function (): void {
    Queue::fake();
    $business = actingAsOwner();
    $order = StoredOrders::create($business, 'cancelled')['order'];
    $payment = StoredPayments::create($business, $order, 'succeeded');
    app(BusinessTransaction::class)->scope($business->business->id);
    $ids = collect([Str::uuid7(), Str::uuid7(), Str::uuid7()])->map(fn ($id): string => (string) $id)->sort()->values()->all();
    $rows = [
        // Its job ran out of attempts before the refund started.
        ['amount' => 3000, 'status' => 'pending', 'charged_amount' => null, 'attempted_at' => null, 'provider_reference' => null],
        // It already left without an answer of ONVO: the owner sees it, and a person checks it in the provider.
        ['amount' => 2500, 'status' => 'pending', 'charged_amount' => 2500, 'attempted_at' => now(), 'provider_reference' => null],
        ['amount' => 2000, 'status' => 'failed', 'charged_amount' => 2000, 'attempted_at' => now(), 'provider_reference' => 'refund-rejected'],
    ];
    foreach ($rows as $index => $row) {
        DB::table('refunds')->insert(['id' => $ids[$index], 'business_id' => $business->business->id, 'payment_id' => $payment->id, ...$row]);
    }

    postJson('/api/v1/panel/pedidos/'.$order->id.'/reembolsos')->assertOk()->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.estado', 'pendiente')->assertJsonPath('data.1.estado', 'pendiente')->assertJsonPath('data.2.estado', 'fallido')
        ->assertJsonPath('data.0.consulta_pendiente', false)->assertJsonPath('data.1.consulta_pendiente', true)->assertJsonPath('data.2.consulta_pendiente', false);

    Queue::assertPushed(RequestRefundJob::class, 1);
    Queue::assertPushed(RequestRefundJob::class, fn (RequestRefundJob $job): bool => $job->refundId === $ids[0] && $job->businessId === $business->business->id);
    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseHas('refunds', ['id' => $ids[0], 'status' => 'pending', 'attempted_at' => null]);
    assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'succeeded', 'refunded_amount' => 0]);
    Http::assertNothingSent();
});

it('answers an empty list for an order without refunds', function (): void {
    Queue::fake();
    $business = actingAsOwner();
    $order = StoredOrders::create($business, 'confirmed')['order'];

    postJson('/api/v1/panel/pedidos/'.$order->id.'/reembolsos', ['pago' => (string) Str::uuid7(), 'monto' => 1])->assertOk()->assertExactJson(['data' => []]);

    Queue::assertNothingPushed();
    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseCount('refunds', 0);
});

it('returns 409 for a balance while the order still has an unresolved refund', function (string $status): void {
    $business = actingAsCustomer();
    $order = StoredOrders::create($business, 'ready')['order'];
    $payment = StoredPayments::create($business, $order, 'succeeded');
    app(BusinessTransaction::class)->scope($business->business->id);
    DB::table('refunds')->insert(['id' => (string) Str::uuid7(), 'business_id' => $business->business->id, 'payment_id' => $payment->id, 'amount' => 500, 'status' => $status]);

    postJson('/api/v1/cuenta/pedidos/'.$order->id.'/pagos')->assertConflict();

    Http::assertNothingSent();
})->with(['pending', 'failed']);

it('returns 404 to the owner for foreign and missing refund resources', function (): void {
    $business = actingAsOwner();
    $other = StaffedBusiness::create();
    $order = StoredOrders::create($other, 'confirmed')['order'];

    postJson('/api/v1/panel/pedidos/'.$order->id.'/reembolsos')->assertNotFound();
    postJson('/api/v1/panel/pedidos/'.Str::uuid7().'/reembolsos')->assertNotFound();

    Http::assertNothingSent();
});
