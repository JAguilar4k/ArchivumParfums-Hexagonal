<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Src\Payments\Payments\Domain\Exceptions\GatewayUnavailableException;
use Src\Payments\Payments\Domain\ValueObjects\ChargeReference;
use Src\Payments\Payments\Domain\ValueObjects\ChargeRequest;
use Src\Payments\Payments\Domain\ValueObjects\PaymentMethod;
use Src\Payments\Payments\Domain\ValueObjects\PaymentStatus;
use Src\Payments\Payments\Domain\ValueObjects\RefundRequest;
use Src\Payments\Payments\Infrastructure\Gateways\Onvo\OnvoGateway;
use Src\Shared\Domain\Exceptions\InvalidValueException;

beforeEach(function (): void {
    Http::preventStrayRequests();
});

it('creates a hosted checkout in CRC cents with the requested supported method', function (PaymentMethod $method, string $providerMethod): void {
    Http::fake(['api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response([
        'id' => 'session-1', 'url' => 'https://checkout.onvopay.com/pay/session-1', 'mode' => 'test', 'paymentIntentId' => 'intent-1',
    ], 201)]);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/return', 'https://example.test/cancel'))->create(new ChargeRequest('payment-1', 'business-1', 15_000, $method));

    expect($result->status)->toBe(PaymentStatus::Pending);
    expect($result->providerReference)->toBe('session-1');
    expect($result->captureReference)->toBe('intent-1');
    expect($result->chargedAmount)->toBe(15_000);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request['lineItems'] === [['quantity' => 1, 'unitAmount' => 1_500_000, 'currency' => 'CRC', 'description' => 'payment-1']]
        && $request['paymentMethodTypes'] === [$providerMethod]
        && $request['metadata'] === ['paymentId' => 'payment-1', 'businessId' => 'business-1']
        && $request['redirectUrl'] === 'https://example.test/return'
        && $request->hasHeader('Authorization', 'Bearer onvo_test_fake'));
})->with([[PaymentMethod::Card, 'card'], [PaymentMethod::SinpeMobile, 'mobile_number']]);

it('rejects an explicitly invalid checkout mode even though the field is optional', function (mixed $mode): void {
    Http::fake(['api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response([
        'id' => 'session-1', 'url' => 'https://checkout.onvopay.com/pay/session-1', 'mode' => $mode,
    ], 201)]);

    expect(fn () => (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->create(new ChargeRequest('payment-1', 'business-1', 5_000)))->toThrow(GatewayUnavailableException::class);

    Http::assertSentCount(1);
})->with([['live'], [null], ['unknown'], [false], [['test']]]);

it('rejects an explicitly invalid queried checkout mode before reading the intent', function (mixed $mode): void {
    Http::fake(['api.onvopay.com/v1/checkout/sessions/session-1' => Http::response([
        'id' => 'session-1', 'mode' => $mode, 'paymentIntentId' => 'intent-1',
    ])]);

    expect(fn () => (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->status(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000)))->toThrow(GatewayUnavailableException::class);

    Http::assertSentCount(1);
})->with(['live', null]);

it('requires an explicit test mode on the intent when checkout omits mode', function (array $modeFields): void {
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/session-1' => Http::response(['id' => 'session-1', 'paymentIntentId' => 'intent-1']),
        'api.onvopay.com/v1/payment-intents/intent-1' => Http::response(['id' => 'intent-1', 'amount' => 500_000, 'currency' => 'CRC', 'status' => 'succeeded', ...$modeFields]),
    ]);

    expect(fn () => (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->status(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000)))->toThrow(GatewayUnavailableException::class);

    Http::assertSentCount(2);
})->with([[
    [],
], [
    ['mode' => 'live'],
], [
    ['mode' => null],
]]);

it('reports a checkout refusal as failed and logs only the status and error code', function (int $status, string $code, ?string $loggedCode): void {
    $logged = [];
    Log::listen(function (MessageLogged $message) use (&$logged): void {
        $logged[] = [$message->level, $message->message, $message->context];
    });
    Http::fake(['api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['code' => $code, 'detail' => 'Private provider details'], $status)]);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->create(new ChargeRequest('payment-1', 'business-1', 5_000));

    expect($result->status)->toBe(PaymentStatus::Failed)
        ->and($result->checkoutUrl)->toBeNull();
    expect($logged)->toBe([['warning', 'ONVO refused checkout creation.', ['http_status' => $status, 'error_code' => $loggedCode]]]);
    Http::assertSentCount(1);
})->with([
    'invalid request' => [400, 'checkout.invalid_amount', 'checkout.invalid_amount'],
    'decline' => [402, 'declined', 'declined'],
    'unprocessable request with a malformed code' => [422, 'buyer@example.test', null],
    'refusal with a key in the code field' => [400, 'onvo_test_fake', null],
]);

it('reports communication errors without retrying an uncertain checkout creation', function (): void {
    Http::fake(['api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::failedConnection()]);

    expect(fn () => (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->create(new ChargeRequest('payment-1', 'business-1', 5_000)))->toThrow(GatewayUnavailableException::class);

    Http::assertSentCount(1);
});

it('reports an upstream checkout failure as unavailable instead of a decline', function (): void {
    Http::fake(['api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['error' => 'unavailable'], 503)]);

    expect(fn () => (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->create(new ChargeRequest('payment-1', 'business-1', 5_000)))->toThrow(GatewayUnavailableException::class);

    Http::assertSentCount(1);
});

it('requires the authoritative intent outcome even when checkout reports paid', function (string $status, int $attempts, PaymentStatus $expected): void {
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/session-1' => Http::response(['id' => 'session-1', 'mode' => 'test', 'status' => 'expired', 'paymentStatus' => 'paid', 'paymentIntentId' => 'intent-1']),
        'api.onvopay.com/v1/payment-intents/intent-1' => Http::response(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000.0, 'currency' => 'CRC', 'status' => $status, 'confirmationAttempts' => $attempts]),
    ]);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->status(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000));

    expect($result->status)->toBe($expected);
    expect($result->providerReference)->toBe('session-1');
    Http::assertSentCount(2);
})->with([
    ['succeeded', 1, PaymentStatus::Succeeded],
    ['failed', 1, PaymentStatus::Failed],
    ['requires_payment_method', 0, PaymentStatus::Pending],
    ['processing', 1, PaymentStatus::Pending],
    ['canceled', 1, PaymentStatus::Expired],
]);

it('closes the declined checkout and intent before reporting a terminal failure', function (array $rejection): void {
    Http::fakeSequence()
        ->push(['id' => 'session-1', 'mode' => 'test', 'status' => 'open', 'paymentIntentId' => 'intent-1'])
        ->push(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => 'requires_payment_method', ...$rejection])
        ->push([], 201)
        ->push([], 201)
        ->push(['id' => 'session-1', 'mode' => 'test', 'status' => 'expired', 'paymentIntentId' => 'intent-1'])
        ->push(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => 'canceled']);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->status(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000));

    expect($result->status)->toBe(PaymentStatus::Failed);
    expect($result->captureReference)->toBe('intent-1');
    Http::assertSentInOrder(array_map(fn (string $expected): Closure => fn (Request $request): bool => $request->method().' '.$request->url() === $expected, [
        'GET https://api.onvopay.com/v1/checkout/sessions/session-1',
        'GET https://api.onvopay.com/v1/payment-intents/intent-1',
        'POST https://api.onvopay.com/v1/checkout/sessions/session-1/expire',
        'POST https://api.onvopay.com/v1/payment-intents/intent-1/cancel',
        'GET https://api.onvopay.com/v1/checkout/sessions/session-1',
        'GET https://api.onvopay.com/v1/payment-intents/intent-1',
    ]));
})->with([
    'confirmation attempt' => [['confirmationAttempts' => 1]],
    'documented last payment error without an attempt counter' => [['lastPaymentError' => ['code' => 'declined']]],
]);

it('keeps the payment pending until remote closure is verified', function (string $initialStatus, string $sessionStatus, string $intentStatus): void {
    Http::fakeSequence()
        ->push(['id' => 'session-1', 'mode' => 'test', 'status' => 'open', 'paymentIntentId' => 'intent-1'])
        ->push(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => $initialStatus, 'confirmationAttempts' => 1])
        ->push([], 201)
        ->push([], 201)
        ->push(['id' => 'session-1', 'mode' => 'test', 'status' => $sessionStatus, 'paymentIntentId' => 'intent-1'])
        ->push(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => $intentStatus]);

    expect(fn () => (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->status(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000)))->toThrow(GatewayUnavailableException::class);

    Http::assertSentCount(6);
})->with([
    ['requires_payment_method', 'open', 'canceled'],
    ['requires_payment_method', 'expired', 'requires_payment_method'],
    ['requires_payment_method', 'expired', 'processing'],
    ['canceled', 'open', 'canceled'],
    ['failed', 'open', 'failed'],
    ['failed', 'expired', 'processing'],
    ['failed', 'expired', 'requires_payment_method'],
]);

it('closes a failed checkout without requiring a canceled intent', function (string $finalStatus): void {
    Http::fakeSequence()
        ->push(['id' => 'session-1', 'status' => 'open', 'paymentIntentId' => 'intent-1'])
        ->push(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => 'failed'])
        ->push([], 201)
        ->push([], 400)
        ->push(['id' => 'session-1', 'status' => 'expired', 'paymentIntentId' => 'intent-1'])
        ->push(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => $finalStatus]);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->status(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000));

    expect($result->status)->toBe(PaymentStatus::Failed);
    expect($result->captureReference)->toBe('intent-1');
    Http::assertSentCount(6);
})->with(['failed', 'canceled']);

it('closes a declined checkout whose session responses omit mode', function (): void {
    Http::fakeSequence()
        ->push(['id' => 'session-1', 'status' => 'open', 'paymentIntentId' => 'intent-1'])
        ->push(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => 'requires_payment_method', 'confirmationAttempts' => 1])
        ->push([], 201)
        ->push([], 201)
        ->push(['id' => 'session-1', 'status' => 'expired', 'paymentIntentId' => 'intent-1'])
        ->push(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => 'canceled']);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->status(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000));

    expect($result->status)->toBe(PaymentStatus::Failed);
    Http::assertSentCount(6);
});

it('confirms a charge that succeeds during checkout closure', function (string $initialStatus): void {
    Http::fakeSequence()
        ->push(['id' => 'session-1', 'mode' => 'test', 'status' => 'open', 'paymentIntentId' => 'intent-1'])
        ->push(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => $initialStatus, 'lastPaymentError' => ['code' => 'declined']])
        ->push([], 400)
        ->push([], 400)
        ->push(['id' => 'session-1', 'mode' => 'test', 'status' => 'complete', 'paymentIntentId' => 'intent-1'])
        ->push(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => 'succeeded']);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->status(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000));

    expect($result->status)->toBe(PaymentStatus::Succeeded);
    expect($result->captureReference)->toBe('intent-1');
    Http::assertSentCount(6);
})->with(['requires_payment_method', 'failed']);

it('verifies closed remote state after losing both cancellation responses', function (): void {
    Http::fakeSequence()
        ->push(['id' => 'session-1', 'mode' => 'test', 'status' => 'open', 'paymentIntentId' => 'intent-1'])
        ->push(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => 'requires_payment_method', 'confirmationAttempts' => 1])
        ->pushResponse(Http::failedConnection())
        ->pushResponse(Http::failedConnection())
        ->push(['id' => 'session-1', 'mode' => 'test', 'status' => 'expired', 'paymentIntentId' => 'intent-1'])
        ->push(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => 'canceled']);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->status(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000));

    expect($result->status)->toBe(PaymentStatus::Failed);
    Http::assertSentCount(6);
});

it('rejects closure with a changed intent or amount', function (string $sessionIntent, int $amount, string $exception): void {
    Http::fakeSequence()
        ->push(['id' => 'session-1', 'mode' => 'test', 'status' => 'open', 'paymentIntentId' => 'intent-1'])
        ->push(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => 'requires_payment_method', 'confirmationAttempts' => 1])
        ->push([], 201)
        ->push([], 201)
        ->push(['id' => 'session-1', 'mode' => 'test', 'status' => 'expired', 'paymentIntentId' => $sessionIntent])
        ->push(['id' => 'intent-1', 'mode' => 'test', 'amount' => $amount, 'currency' => 'CRC', 'status' => 'canceled']);

    expect(fn () => (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->status(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000)))->toThrow($exception);
})->with([['intent-other', 500_000, GatewayUnavailableException::class], ['intent-1', 499_999, InvalidValueException::class]]);

it('keeps an unknown intent status pending and logs only local context', function (): void {
    Log::shouldReceive('warning')->once()->with('Unknown payment status received from gateway.', ['gateway' => 'onvo', 'payment_id' => 'payment-1']);
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/session-1' => Http::response(['id' => 'session-1', 'mode' => 'test', 'paymentIntentId' => 'intent-1']),
        'api.onvopay.com/v1/payment-intents/intent-1' => Http::response(['id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => 'future-status']),
    ]);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->status(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000));

    expect($result->status)->toBe(PaymentStatus::Pending);
    Http::assertSentCount(2);
});

it('rejects an authoritative intent with an unexpected amount or currency', function (mixed $amount, string $currency): void {
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/session-1' => Http::response(['id' => 'session-1', 'mode' => 'test', 'paymentIntentId' => 'intent-1']),
        'api.onvopay.com/v1/payment-intents/intent-1' => Http::response(['id' => 'intent-1', 'mode' => 'test', 'amount' => $amount, 'currency' => $currency, 'status' => 'succeeded']),
    ]);

    expect(fn () => (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->status(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000)))->toThrow(InvalidValueException::class);

    Http::assertSentCount(2);
})->with([[50_000, 'CRC'], [500_000.01, 'CRC'], ['500000', 'CRC'], [500_000, 'USD']]);

it('does not accept a live key or a live checkout response', function (): void {
    expect(fn () => new OnvoGateway('invalid-key', 'https://example.test/r', 'https://example.test/c'))->toThrow(InvalidValueException::class);
    Http::fake(['api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['id' => 'session-1', 'url' => 'https://checkout.onvopay.com/pay/session-1', 'mode' => 'live'], 201)]);

    expect(fn () => (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->create(new ChargeRequest('payment-1', 'business-1', 5_000)))->toThrow(GatewayUnavailableException::class);

    Http::assertSentCount(1);
});

it('expires only a session with no intention and an authoritative expired state', function (string $status, PaymentStatus $expected): void {
    Http::fake(['api.onvopay.com/v1/checkout/sessions/session-1' => Http::response(['id' => 'session-1', 'mode' => 'test', 'status' => $status, 'paymentStatus' => 'paid'])]);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->status(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000));

    expect($result->status)->toBe($expected);
    Http::assertSentCount(1);
})->with([['expired', PaymentStatus::Expired], ['complete', PaymentStatus::Pending]]);

it('R39: expires a checkout that has not created an intent', function (): void {
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/session-1/expire' => Http::response(),
        'api.onvopay.com/v1/checkout/sessions/session-1' => Http::response(['id' => 'session-1', 'status' => 'expired']),
    ]);

    $gateway = new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c');
    $result = $gateway->abandon(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000));

    expect($result->status)->toBe(PaymentStatus::Expired)->and($result->captureReference)->toBeNull();
    Http::assertSentCount(2);
});

it('R39: looks up and attempts to cancel an intent learned after creating checkout', function (string $providerStatus, PaymentStatus $status): void {
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/session-1/expire' => Http::response(),
        'api.onvopay.com/v1/checkout/sessions/session-1' => Http::response(['id' => 'session-1', 'status' => 'expired', 'paymentIntentId' => 'intent-1']),
        'api.onvopay.com/v1/payment-intents/intent-1/cancel' => Http::response(status: $providerStatus === 'canceled' ? 200 : 409),
        'api.onvopay.com/v1/payment-intents/intent-1' => Http::response([
            'id' => 'intent-1', 'mode' => 'test', 'amount' => 500_000, 'currency' => 'CRC', 'status' => $providerStatus,
        ]),
    ]);

    $gateway = new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c');
    $result = $gateway->abandon(new ChargeReference('payment-1', 'session-1', 'CRC', 5_000));

    expect($result->status)->toBe($status)->and($result->captureReference)->toBe('intent-1');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && str_ends_with($request->url(), '/intent-1/cancel'));
    Http::assertSentCount(5);
})->with([
    ['canceled', PaymentStatus::Expired],
    ['processing', PaymentStatus::Pending],
    ['succeeded', PaymentStatus::Succeeded],
    ['failed', PaymentStatus::Failed],
]);

it('refuses a checkout URL outside the provider domain', function (): void {
    Http::fake(['api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['id' => 'session-1', 'mode' => 'test', 'url' => 'https://onvopay.com.evil.test/pay'], 201)]);

    expect(fn () => (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->create(new ChargeRequest('payment-1', 'business-1', 5_000)))->toThrow(GatewayUnavailableException::class);

    Http::assertSentCount(1);
});

it('requests and queries a refund in cents against its original intent', function (string $status): void {
    Http::fake([
        'api.onvopay.com/v1/refunds' => Http::response(['id' => 'refund-1'], 201),
        'api.onvopay.com/v1/refunds/refund-1' => Http::response(['id' => 'refund-1', 'mode' => 'test', 'paymentIntentId' => 'intent-1', 'amount' => 250_000, 'currency' => 'CRC', 'status' => $status]),
    ]);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->refund(new RefundRequest('local-refund', '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a62', 'session-1', 2_500, 'intent-1'));

    expect($result->status)->toBe($status);
    expect($result->providerReference)->toBe('refund-1');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request['paymentIntentId'] === 'intent-1' && $request['amount'] === 250_000);
    Http::assertSentCount(2);
})->with(['pending', 'succeeded', 'failed']);

it('queries an existing pending refund without sending a second refund request', function (): void {
    Http::fake(['api.onvopay.com/v1/refunds/refund-1' => Http::response(['id' => 'refund-1', 'mode' => 'test', 'paymentIntentId' => 'intent-1', 'amount' => 250_000, 'currency' => 'CRC', 'status' => 'succeeded'])]);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->refund(new RefundRequest('local-refund', '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a62', 'session-1', 2_500, 'intent-1', providerRefundReference: 'refund-1'));

    expect($result->status)->toBe('succeeded');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET');
    Http::assertSentCount(1);
});

it('resolves the refund intent from a checkout that omits mode', function (): void {
    Http::fake([
        'api.onvopay.com/v1/checkout/sessions/session-1' => Http::response(['id' => 'session-1', 'paymentIntentId' => 'intent-1']),
        'api.onvopay.com/v1/refunds' => Http::response(['id' => 'refund-1'], 201),
        'api.onvopay.com/v1/refunds/refund-1' => Http::response(['id' => 'refund-1', 'mode' => 'test', 'paymentIntentId' => 'intent-1', 'amount' => 250_000, 'currency' => 'CRC', 'status' => 'succeeded']),
    ]);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->refund(new RefundRequest('local-refund', '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a62', 'session-1', 2_500));

    expect($result->status)->toBe('succeeded');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request['paymentIntentId'] === 'intent-1' && $request['amount'] === 250_000);
    Http::assertSentCount(3);
});

it('requires an explicit test mode on a refund before accepting its outcome', function (array $modeFields): void {
    Http::fake(['api.onvopay.com/v1/refunds/refund-1' => Http::response([
        'id' => 'refund-1', 'paymentIntentId' => 'intent-1', 'amount' => 250_000, 'currency' => 'CRC', 'status' => 'succeeded', ...$modeFields,
    ])]);

    expect(fn () => (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->refund(new RefundRequest('local-refund', '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a62', 'session-1', 2_500, 'intent-1', providerRefundReference: 'refund-1')))->toThrow(GatewayUnavailableException::class);

    Http::assertSentCount(1);
})->with([[
    [],
], [
    ['mode' => 'live'],
], [
    ['mode' => null],
]]);

it('preserves the refund reference when its subsequent query cannot communicate', function (): void {
    Http::fake([
        'api.onvopay.com/v1/refunds' => Http::response(['id' => 'refund-1'], 201),
        'api.onvopay.com/v1/refunds/refund-1' => Http::failedConnection(),
    ]);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->refund(new RefundRequest('local-refund', '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a62', 'session-1', 2_500, 'intent-1'));

    expect($result->status)->toBe('pending');
    expect($result->providerReference)->toBe('refund-1');
    Http::assertSentCount(2);
});

it('reports a refusal of ONVO as a failed refund without a reference and without asking for it', function (int $status): void {
    Http::fake(['api.onvopay.com/v1/refunds' => Http::response(['code' => 'refused'], $status)]);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->refund(new RefundRequest('local-refund', '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a62', 'session-1', 2_500, 'intent-1'));

    // ONVO created no refund, so there is no reference of the provider to keep or to query.
    expect($result->status)->toBe('failed')->and($result->providerReference)->toBeNull();
    Http::assertSentCount(1);
})->with([
    'a declined refund' => [402],
    'an invalid request' => [400],
    'a key ONVO does not accept' => [401],
    'a request ONVO does not allow' => [403],
    'an intent ONVO does not know' => [404],
    'a refund ONVO cannot process' => [422],
]);

it('reports a refusal of ONVO to find the intent of a checkout as a failed refund, without requesting it', function (): void {
    Http::fake(['api.onvopay.com/v1/checkout/sessions/session-1' => Http::response(['code' => 'not_found'], 404)]);

    $result = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->refund(new RefundRequest('local-refund', '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a62', 'session-1', 2_500));

    expect($result->status)->toBe('failed')->and($result->providerReference)->toBeNull();
    Http::assertSentCount(1);
});

it('reports a refund request whose outcome ONVO does not say as unavailable, never as failed', function (Closure $answer): void {
    Http::fake(['api.onvopay.com/v1/refunds' => $answer()]);

    expect(fn () => (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->refund(new RefundRequest('local-refund', '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a62', 'session-1', 2_500, 'intent-1')))
        ->toThrow(GatewayUnavailableException::class);

    Http::assertSentCount(1);
})->with([
    'a timeout' => [fn () => Http::response(['code' => 'timeout'], 408)],
    'a conflict' => [fn () => Http::response(['code' => 'conflict'], 409)],
    'too many requests' => [fn () => Http::response(['code' => 'rate_limited'], 429)],
    'an error of its server' => [fn () => Http::response(['code' => 'server_error'], 500)],
    'a lost connection' => [fn () => Http::failedConnection()],
]);

it('never sends a refund whose answer was lost again, because ONVO documents no idempotency key', function (): void {
    expect((new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->resendsRefunds())->toBeFalse();
});

it('accepts only a notice signed with the configured secret within five minutes, regardless of header casing', function (): void {
    $gateway = new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c', 'whsec_fake');
    $body = '{"id":"evt_1","type":"payment_intent.succeeded"}';
    $now = Carbon::now()->getTimestamp();
    $sign = fn (string $secret, int $time, string $signed = ''): string => hash_hmac('sha256', $time.'.'.($signed === '' ? $body : $signed), $secret);

    expect($gateway->verifyWebhook($body, ['X-Onvo-Signature' => 't='.$now.',v1='.$sign('whsec_fake', $now)]))->toBeTrue()
        ->and($gateway->verifyWebhook($body, ['x-onvo-signature' => 't='.$now.', v1='.strtoupper($sign('whsec_fake', $now))]))->toBeTrue()
        ->and($gateway->verifyWebhook($body, ['x-onvo-signature' => 't='.($now - 300).',v1='.$sign('whsec_fake', $now - 300)]))->toBeTrue()
        ->and($gateway->verifyWebhook($body, ['x-onvo-signature' => 't='.$now.',v1='.$sign('whsec_old', $now).',v1='.$sign('whsec_fake', $now)]))->toBeTrue()
        ->and($gateway->verifyWebhook($body, ['x-onvo-signature' => 't='.$now.',v1='.$sign('whsec_other', $now)]))->toBeFalse()
        ->and($gateway->verifyWebhook($body.' ', ['x-onvo-signature' => 't='.$now.',v1='.$sign('whsec_fake', $now)]))->toBeFalse()
        ->and($gateway->verifyWebhook($body, ['x-onvo-signature' => 't='.($now + 1).',v1='.$sign('whsec_fake', $now)]))->toBeFalse()
        ->and($gateway->verifyWebhook($body, ['x-onvo-signature' => 't='.($now - 301).',v1='.$sign('whsec_fake', $now - 301)]))->toBeFalse()
        ->and($gateway->verifyWebhook($body, ['x-onvo-signature' => 't='.($now + 301).',v1='.$sign('whsec_fake', $now + 301)]))->toBeFalse()
        ->and($gateway->verifyWebhook($body, ['x-onvo-signature' => 'v1='.$sign('whsec_fake', $now)]))->toBeFalse()
        ->and($gateway->verifyWebhook($body, ['x-onvo-signature' => 't=soon,v1='.$sign('whsec_fake', $now)]))->toBeFalse()
        ->and($gateway->verifyWebhook($body, ['x-onvo-signature' => 't='.$now]))->toBeFalse()
        ->and($gateway->verifyWebhook($body, ['x-webhook-secret' => 'whsec_fake']))->toBeFalse()
        ->and($gateway->verifyWebhook($body, []))->toBeFalse();
    Http::assertNothingSent();
});

it('verifies nothing while no signing secret is configured', function (): void {
    $gateway = new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c');
    $now = Carbon::now()->getTimestamp();

    expect($gateway->verifyWebhook('{}', ['x-onvo-signature' => 't='.$now.',v1='.hash_hmac('sha256', $now.'.{}', '')]))->toBeFalse();
});

it('reads a paid checkout notice by its event identifier, with the identifiers Archivum sent and the total in whole colones', function (): void {
    $event = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->parseWebhook((string) json_encode([
        'id' => 'evt_1', 'object' => 'event', 'mode' => 'test', 'type' => 'checkout_session.succeeded',
        'data' => ['object' => ['object' => 'checkout_session', 'id' => 'session-1', 'status' => 'complete', 'currency' => 'CRC', 'amountTotal' => 750_000,
            'metadata' => ['businessId' => '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a62', 'paymentId' => '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a61']]],
    ]));

    expect($event->gateway)->toBe('onvo')
        ->and($event->eventId)->toBe('evt_1')
        ->and($event->type)->toBe('checkout_session.succeeded')
        ->and($event->aboutCharge())->toBeTrue()
        ->and($event->reference)->toBe('session-1')
        ->and($event->businessId?->value)->toBe('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a62')
        ->and($event->paymentId?->value)->toBe('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a61')
        ->and($event->currency)->toBe('CRC')
        ->and($event->amount)->toBe(7_500)
        ->and($event->reportsFailure)->toBeFalse();
    Http::assertNothingSent();
});

it('reads the notice of a failed intent as a failure without amount', function (): void {
    $event = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->parseWebhook((string) json_encode([
        'id' => 'evt_2', 'type' => 'payment_intent.failed',
        'data' => ['object' => ['id' => 'intent-1', 'accountId' => 'account-fictitious', 'currency' => 'CRC', 'capturableAmount' => 0, 'status' => 'requires_payment_method', 'metadata' => ['orderId' => 'order-fictitious']]],
    ]));

    expect($event->eventId)->toBe('evt_2')
        ->and($event->reference)->toBe('intent-1')
        ->and($event->currency)->toBe('CRC')
        ->and($event->amount)->toBeNull()
        ->and($event->reportsFailure)->toBeTrue();
    Http::assertNothingSent();
});

it('reads an intent notice by its own amount and ignores metadata that is not Archivum\'s', function (mixed $metadata, mixed $amount, ?int $colones): void {
    $event = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->parseWebhook((string) json_encode([
        'id' => 'evt_3', 'type' => 'payment_intent.failed', 'data' => ['object' => ['id' => 'intent-1', 'mode' => 'test', 'currency' => 'CRC', 'amount' => $amount, 'metadata' => $metadata]],
    ]));

    expect($event->reference)->toBe('intent-1')
        ->and($event->businessId)->toBeNull()
        ->and($event->paymentId)->toBeNull()
        ->and($event->amount)->toBe($colones);
})->with([
    'no metadata' => [null, 750_000, 7_500],
    'another integration' => [['orderId' => '42'], 750_000, 7_500],
    'only one identifier' => [['businessId' => '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a62', 'paymentId' => 'not-a-uuid'], 750_000, 7_500],
    'a fraction of a colón' => [null, 750_050, null],
    'a decimal amount' => [null, 7500.5, null],
]);

it('reads a notice that is not about a charge by its identifier and type only', function (string $body, string $id, string $type): void {
    $event = (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->parseWebhook($body);

    expect($event->eventId)->toBe($id)
        ->and($event->type)->toBe($type)
        ->and($event->aboutCharge())->toBeFalse()
        ->and($event->amount)->toBeNull();
})->with([
    'a subscription renewal' => ['{"id":"evt_4","type":"subscription_renewal.succeeded","data":{"object":{"id":"subscription-1","mode":"test","amount":1}}}', 'evt_4', 'subscription_renewal.succeeded'],
    'the test of the dashboard' => ['{"id":"evt_5","object":"event","mode":"test","type":"webhook_endpoint.test","data":{"object":{}}}', 'evt_5', 'webhook_endpoint.test'],
    'a notice in the previous format' => ['{"id":"evt_6","type":"payment-intent.succeeded","data":{"id":"intent-1","mode":"test","amount":750000}}', 'evt_6', 'payment-intent.succeeded'],
]);

it('refuses a body that is not a test notice of ONVO', function (string $body): void {
    expect(fn () => (new OnvoGateway('onvo_test_fake', 'https://example.test/r', 'https://example.test/c'))->parseWebhook($body))
        ->toThrow(InvalidValueException::class, 'payments.invalid_webhook');
})->with([
    'not JSON' => ['not-json'],
    'without identifier' => ['{"type":"checkout_session.succeeded","data":{"object":{"id":"session-1"}}}'],
    'without type' => ['{"id":"evt_1","data":{"object":{"id":"session-1"}}}'],
    'a charge without object' => ['{"id":"evt_1","type":"checkout_session.succeeded"}'],
    'a charge in the previous format' => ['{"id":"evt_1","type":"checkout_session.succeeded","data":{"id":"session-1","amountTotal":750000}}'],
    'an object without id' => ['{"id":"evt_1","type":"checkout_session.succeeded","data":{"object":{"amountTotal":750000}}}'],
    'a live event' => ['{"id":"evt_1","mode":"live","type":"subscription_renewal.succeeded","data":{"object":{"id":"subscription-1"}}}'],
    'a live object' => ['{"id":"evt_1","type":"checkout_session.succeeded","data":{"object":{"id":"session-1","mode":"live"}}}'],
]);
