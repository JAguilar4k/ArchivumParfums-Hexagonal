<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Src\Decants\Packs\Infrastructure\Persistence\Models\DecantPackPlanModel;
use Src\Payments\Payments\Application\UseCases\StartPayment;
use Src\Payments\Payments\Domain\Exceptions\InvalidPaymentTransitionException;
use Src\Payments\Payments\Domain\ValueObjects\Payable;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\CustomerNotice;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\Catalog\FixedBusinessContext;
use Tests\Support\Decants\StoredPacks;
use Tests\Support\Notifications\FakeCustomerNotifier;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\postJson;

pest()->use(RefreshDatabaseAsOwner::class);

it('R33 and R36: switches gateway for the same pack purchase or activates it if the old charge succeeded', function (bool $paid): void {
    $notifier = FakeCustomerNotifier::install();
    $business = actingAsCustomer();
    $business->business->update(['settings' => ['default_gateway' => 'onvo', 'usd_exchange_rate' => 500]]);
    $offer = DecantPackPlanModel::factory()->create(['business_id' => $business->business->id]);
    $url = '/api/v1/tiendas/'.$business->business->slug.'/paquetes/'.$offer->id.'/compra';
    $headers = ['Idempotency-Key' => 'compra-1'];
    config(['payments.onvo.secret_key' => 'onvo_test_fake', 'payments.paypal.client_id' => 'fake-client', 'payments.paypal.client_secret' => 'fake-secret']);
    Http::preventStrayRequests();
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response([
            'id' => 'pack-session', 'url' => 'https://checkout.onvopay.com/pay/pack-session', 'paymentIntentId' => 'pack-intent',
        ], 201),
        'api.onvopay.com/v1/checkout/sessions/pack-session/expire' => Http::response(status: $paid ? 409 : 200),
        'api.onvopay.com/v1/payment-intents/pack-intent/cancel' => Http::response(status: $paid ? 409 : 200),
        'api.onvopay.com/v1/checkout/sessions/pack-session' => Http::response([
            'id' => 'pack-session', 'status' => $paid ? 'complete' : 'expired', 'paymentIntentId' => 'pack-intent',
        ]),
        'api.onvopay.com/v1/payment-intents/pack-intent' => Http::response([
            'id' => 'pack-intent', 'mode' => 'test', 'amount' => 4_000_000, 'currency' => 'CRC', 'status' => $paid ? 'succeeded' : 'canceled',
        ]),
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'fake-token']),
        'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'paypal-pack', 'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=paypal-pack']]], 201),
    ]);

    $first = postJson($url, [], $headers)->assertCreated()->assertJsonPath('data.pago.pasarela', 'onvo');
    $packId = $first->json('data.id');
    $paymentId = $first->json('data.pago.id');
    $retry = postJson($url, ['pasarela' => 'paypal'], $headers)->assertOk()->assertJsonPath('data.id', $packId);

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseCount('decant_packs', 1);
    assertDatabaseHas('payments', ['id' => $paymentId, 'status' => $paid ? 'succeeded' : 'expired']);
    if ($paid) {
        $retry->assertJsonPath('data.estado', 'activo')->assertJsonPath('data.pago.id', $paymentId)->assertJsonPath('data.pago.estado', 'confirmado');
        assertDatabaseCount('payments', 1);
        $customerId = (string) DB::table('customers')->where('user_id', $business->customer->id)->value('id');
        expect($notifier->notices)->toBe([
            [CustomerNotice::PaymentSucceeded, $business->business->id, $customerId, $paymentId, [
                'purpose' => 'full', 'payable_type' => 'decant_pack', 'amount_crc' => '40000',
            ]],
        ]);
        Http::assertSentCount(5);

        return;
    }

    $retry->assertJsonPath('data.pago.pasarela', 'paypal')->assertJsonPath('data.pago.moneda_cobrada', 'USD')->assertJsonPath('data.pago.monto_cobrado', 8000);
    assertDatabaseHas('payments', ['id' => $retry->json('data.pago.id'), 'decant_pack_id' => $packId, 'gateway' => 'paypal', 'exchange_rate' => '500.000000']);
    assertDatabaseCount('payments', 2);
    expect($notifier->notices)->toBeEmpty();
    Http::assertSentCount(7);
})->with([false, true]);

// The purchase sent again answers the last attempt of a pack that no longer waits, so only StartPayment itself is left
// to refuse a new charge of a pack that was already paid, used up or expired.
it('starts no payment of a pack that no longer waits for it, so a pack paid, used up or expired is never charged again', function (array $pack) {
    $business = StaffedBusiness::create();
    $stored = StoredPacks::create($business, $pack);
    app()->instance(BusinessContext::class, new FixedBusinessContext(new BusinessId($business->business->id)));
    Http::fake();

    expect(fn () => app(StartPayment::class)->execute(new Payable('decant_pack', $stored['pack_id']), $business->customer->id))
        ->toThrow(InvalidPaymentTransitionException::class, 'payments.not_payable');

    app(BusinessTransaction::class)->scope($business->business->id);
    assertDatabaseCount('payments', 0);
    Http::assertNothingSent();
})->with([
    'active' => [['status' => 'active', 'expires_at' => now()->addDays(180)]],
    'exhausted' => [['status' => 'exhausted', 'remaining_decants' => 0]],
    'expired' => [['status' => 'expired']],
]);
