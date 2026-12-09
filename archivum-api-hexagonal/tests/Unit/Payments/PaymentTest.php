<?php

declare(strict_types=1);

use Src\Payments\Payments\Domain\Entities\Payment;
use Src\Payments\Payments\Domain\Exceptions\InvalidPaymentTransitionException;
use Src\Payments\Payments\Domain\ValueObjects\ChargeResult;
use Src\Payments\Payments\Domain\ValueObjects\ExchangeRate;
use Src\Payments\Payments\Domain\ValueObjects\ManualPaymentMethod;
use Src\Payments\Payments\Domain\ValueObjects\ManualRecord;
use Src\Payments\Payments\Domain\ValueObjects\Payable;
use Src\Payments\Payments\Domain\ValueObjects\PaymentId;
use Src\Payments\Payments\Domain\ValueObjects\PaymentMethod;
use Src\Payments\Payments\Domain\ValueObjects\PaymentPurpose;
use Src\Payments\Payments\Domain\ValueObjects\PaymentStatus;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\Colones;
use Src\Shared\Domain\ValueObjects\MemberId;

function requestedPayment(int $amount = 7500, string $gateway = 'onvo'): Payment
{
    return Payment::create(new PaymentId('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a61'), new BusinessId('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a62'), new Payable('order', '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a63'), PaymentPurpose::Deposit, new Colones($amount), $gateway, PaymentMethod::Card);
}

/** What the owner records about a balance received on delivery. */
function deliveryRecord(string $reference = 'SINPE-2026-0001'): ManualRecord
{
    return new ManualRecord(new MemberId('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a64'), ManualPaymentMethod::Sinpe, $reference, new DateTimeImmutable('2026-11-02T10:30:00-06:00'));
}

/** A balance that the owner received on delivery and recorded by hand. */
function paymentReceivedOnDelivery(int $amount = 7500): Payment
{
    return Payment::recordManually(new PaymentId('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a65'), new BusinessId('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a62'), new Payable('order', '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a63'), new Colones($amount), deliveryRecord());
}

it('R36: creates a pending payment without confirming the resource', function () {
    $payment = requestedPayment();
    expect($payment->status)->toBe(PaymentStatus::Pending)->and($payment->providerReference)->toBeNull()->and($payment->amount->amount)->toBe(7500);
});

it('refuses zero charges and an unknown gateway', function (int $amount, string $gateway) {
    expect(fn () => requestedPayment($amount, $gateway))->toThrow(InvalidValueException::class);
})->with([[0, 'onvo'], [100, 'unknown']]);

it('applies each terminal status to a pending payment', function (PaymentStatus $status) {
    $payment = requestedPayment();
    $payment->apply($status);
    $payment->apply($status);
    expect($payment->status)->toBe($status);
})->with([PaymentStatus::Succeeded, PaymentStatus::Failed, PaymentStatus::Expired]);

it('refuses a terminal payment going back to pending or to another outcome', function (PaymentStatus $status, PaymentStatus $next) {
    $payment = requestedPayment();
    $payment->apply($status);
    expect(fn () => $payment->apply($next))->toThrow(InvalidPaymentTransitionException::class);
})->with([
    [PaymentStatus::Succeeded, PaymentStatus::Pending], [PaymentStatus::Succeeded, PaymentStatus::Failed],
    [PaymentStatus::Failed, PaymentStatus::Succeeded], [PaymentStatus::Expired, PaymentStatus::Succeeded],
]);

it('does not allow a pending payment to become refunded', function () {
    expect(fn () => requestedPayment()->apply(PaymentStatus::Refunded))->toThrow(InvalidPaymentTransitionException::class);
    expect(fn () => requestedPayment()->refund(100))->toThrow(InvalidPaymentTransitionException::class);
});

it('R40: accumulates confirmed refunds without exceeding the original amount', function () {
    $payment = requestedPayment();
    $payment->apply(PaymentStatus::Succeeded);
    $payment->refund(2500);
    expect($payment->status)->toBe(PaymentStatus::PartiallyRefunded)->and($payment->refundedAmount)->toBe(2500);
    $payment->refund(5000);
    expect($payment->status)->toBe(PaymentStatus::Refunded)->and($payment->refundedAmount)->toBe(7500);
    expect(fn () => $payment->refund(1))->toThrow(InvalidPaymentTransitionException::class);
});

it('refuses a zero or excessive refund', function (int $amount) {
    $payment = requestedPayment();
    $payment->apply(PaymentStatus::Succeeded);
    expect(fn () => $payment->refund($amount))->toThrow(InvalidPaymentTransitionException::class);
})->with([0, -1, 7501]);

it('preserves the checkout URL and capture identity when a status query omits navigation fields', function () {
    $payment = requestedPayment();
    $payment->attach(new ChargeResult('session', PaymentStatus::Pending, 'CRC', 7500, 'https://checkout.onvopay.com/pay/session', 'session', 'intent'));
    $payment->attach(new ChargeResult('session', PaymentStatus::Pending, 'CRC', 7500));
    expect($payment->checkoutUrl)->toBe('https://checkout.onvopay.com/pay/session')
        ->and($payment->checkoutReference)->toBe('session')->and($payment->captureReference)->toBe('intent');
});

it('keeps the exchange rate as a positive exact decimal', function () {
    expect(new ExchangeRate('500.125')->scaled)->toBe(500125000);
});

it('refuses an invalid exchange rate before creating a remote charge', function (string $rate) {
    expect(fn () => new ExchangeRate($rate))->toThrow(InvalidValueException::class);
})->with(['0', '-1', 'not-a-rate', '1e3', '0.0000001']);

it('converts provider rates within the supported precision', function (): void {
    expect(ExchangeRate::fromNumber(445.79)->scaled)->toBe(445_790_000)
        ->and(ExchangeRate::fromNumber(0.000001)->scaled)->toBe(1);
});

it('rejects numeric provider rates outside the supported range', function (float $rate): void {
    expect(fn () => ExchangeRate::fromNumber($rate))->toThrow(InvalidValueException::class);
})->with([0.0, -1.0, 0.0000009, 1_000_000_000.0, INF, NAN]);

it('knows the provider references of its charge, checkout and capture', function () {
    $payment = requestedPayment();
    expect($payment->hasReference('session'))->toBeFalse();

    $payment->attach(new ChargeResult('session', PaymentStatus::Pending, 'CRC', 7500, 'https://checkout.onvopay.com/pay/session', 'session', 'intent'));

    expect($payment->hasReference('session'))->toBeTrue()
        ->and($payment->hasReference('intent'))->toBeTrue()
        ->and($payment->hasReference('another-session'))->toBeFalse()
        ->and($payment->hasReference(''))->toBeFalse();
});

it('matches only the exact charged currency and amount, which only a failure may leave out', function (?string $currency, ?int $amount, bool $failure, bool $matches) {
    $payment = requestedPayment();
    $payment->attach(new ChargeResult('session', PaymentStatus::Pending, 'CRC', 7500));

    expect($payment->matchesCharge($currency, $amount, $failure))->toBe($matches);
})->with([
    'the charge' => ['CRC', 7500, false, true],
    'another amount' => ['CRC', 7499, false, false],
    'another currency' => ['USD', 7500, false, false],
    'no amount' => ['CRC', null, false, false],
    'no currency' => [null, 7500, false, false],
    'a failure without amount' => ['CRC', null, true, true],
    'a failure with the charge' => ['CRC', 7500, true, true],
    'a failure with another amount' => ['CRC', 7499, true, false],
    'a failure in another currency' => ['USD', null, true, false],
    'a failure without currency' => [null, null, true, false],
]);

it('matches nothing before the provider reports what it charged', function () {
    expect(requestedPayment()->matchesCharge('CRC', 0))->toBeFalse()
        ->and(requestedPayment()->matchesCharge('CRC', null, true))->toBeFalse();
});

it('R40: registers a pending refund tied to the confirmed payment, counting what it already returned and the pending refunds', function () {
    $payment = requestedPayment();
    $payment->apply(PaymentStatus::Succeeded);
    $payment->refund(2000);

    $refund = $payment->requestRefund('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a64', 2500, 3000, '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a65');

    expect($refund->paymentId)->toBe($payment->id->value)->and($refund->businessId)->toBe($payment->businessId->value)
        ->and($refund->amount)->toBe(2500)->and($refund->orderLineId)->toBe('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a65')
        ->and($refund->status)->toBe('pending')->and($refund->attempted)->toBeFalse()->and($refund->chargedAmount)->toBeNull();
    // Registering a refund returns nothing yet: only its confirmation does.
    expect($payment->refundedAmount)->toBe(2000)->and($payment->status)->toBe(PaymentStatus::PartiallyRefunded);
});

it('R40: refuses a refund above what the payment paid and has not returned or promised yet', function (int $amount, int $pending) {
    $payment = requestedPayment();
    $payment->apply(PaymentStatus::Succeeded);
    $payment->refund(2000);

    expect(fn () => $payment->requestRefund('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a64', $amount, $pending))
        ->toThrow(InvalidPaymentTransitionException::class, 'payments.invalid_refund');
})->with([
    'more than what is left' => [5501, 0],
    'more than what the pending refunds leave' => [2501, 3000],
    'nothing' => [0, 0],
    'a negative amount' => [-1, 0],
    'a negative pending amount' => [100, -1],
]);

it('R40: refuses a refund of a payment with no confirmed money left', function (PaymentStatus $status) {
    $payment = requestedPayment();
    if ($status !== PaymentStatus::Pending) {
        $payment->apply($status);
    }

    expect(fn () => $payment->requestRefund('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a64', 100, 0))
        ->toThrow(InvalidPaymentTransitionException::class, 'payments.not_refundable');
})->with([PaymentStatus::Pending, PaymentStatus::Failed, PaymentStatus::Expired]);

it('R40: refuses another refund once the payment returned everything', function () {
    $payment = requestedPayment();
    $payment->apply(PaymentStatus::Succeeded);
    $payment->refund(7500);

    expect(fn () => $payment->requestRefund('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a64', 1, 0))
        ->toThrow(InvalidPaymentTransitionException::class, 'payments.not_refundable');
});

it('R29: records a balance received on delivery as a confirmed payment in colones with no online method', function () {
    $payment = paymentReceivedOnDelivery(5000);

    expect($payment->gateway)->toBe('manual')
        ->and($payment->purpose)->toBe(PaymentPurpose::Balance)
        ->and($payment->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->method)->toBeNull()
        ->and($payment->chargedCurrency)->toBe('CRC')
        ->and($payment->chargedAmount)->toBe(5000)
        ->and($payment->refundedAmount)->toBe(0)
        ->and($payment->providerReference)->toBeNull()
        ->and($payment->manual)->toEqual(deliveryRecord());
});

it('never sends a payment received on delivery back through a gateway', function () {
    $payment = paymentReceivedOnDelivery();

    expect(fn () => $payment->attach(new ChargeResult('session', PaymentStatus::Succeeded, 'CRC', 7500)))->toThrow(InvalidPaymentTransitionException::class)
        ->and(fn () => $payment->apply(PaymentStatus::Failed))->toThrow(InvalidPaymentTransitionException::class)
        ->and($payment->hasReference('SINPE-2026-0001'))->toBeFalse();
});

it('keeps an online method only on gateway payments and a manual record only on payments received on delivery', function (string $gateway, ?PaymentMethod $method, bool $withRecord) {
    expect(fn () => Payment::reconstitute(new PaymentId('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a61'), new BusinessId('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a62'), new Payable('order', '0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a63'), PaymentPurpose::Balance, new Colones(7500), $gateway, $method, null, PaymentStatus::Succeeded, null, null, null, null, 'CRC', 7500, 0, $withRecord ? deliveryRecord() : null))
        ->toThrow(InvalidValueException::class, 'payments.invalid_payment');
})->with([
    'manual with an online method' => ['manual', PaymentMethod::SinpeMobile, true],
    'manual without its record' => ['manual', null, false],
    'online without a method' => ['onvo', null, false],
    'online with a manual record' => ['onvo', PaymentMethod::Card, true],
]);

it('R29: requires a reference of at most 255 characters on a payment received on delivery', function (string $reference) {
    expect(fn () => deliveryRecord($reference))->toThrow(InvalidValueException::class, 'payments.invalid_manual_reference');
})->with(['empty' => [''], 'blank' => ['   '], 'too long' => [str_repeat('a', ManualRecord::MAX_REFERENCE_LENGTH + 1)]]);

it('keeps a reference of exactly 255 characters', function () {
    $reference = str_repeat('á', ManualRecord::MAX_REFERENCE_LENGTH);

    expect(deliveryRecord($reference)->reference)->toBe($reference);
});

it('R39: confirms a charge the provider reports after the expiry closed the payment, keeping what it charged and its capture', function () {
    $payment = requestedPayment();
    $payment->attach(new ChargeResult('session', PaymentStatus::Pending, 'CRC', 7500, 'https://checkout.onvopay.com/pay/session', 'session'));
    $payment->apply(PaymentStatus::Expired);

    $payment->confirmLate(new ChargeResult('session', PaymentStatus::Succeeded, 'CRC', 7500, checkoutReference: 'session', captureReference: 'intent'));

    expect($payment->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->captureReference)->toBe('intent')
        ->and($payment->checkoutUrl)->toBe('https://checkout.onvopay.com/pay/session')
        ->and($payment->chargedAmount)->toBe(7500);
    // Once confirmed, the payment returns its money as any other confirmed payment does.
    expect($payment->requestRefund('0190a1b2-c3d4-7e5f-8a6b-1c2d3e4f5a64', 7500, 0)->amount)->toBe(7500);
});

it('confirms late only an expired payment, and only with a success', function (PaymentStatus $current, PaymentStatus $answer) {
    $payment = requestedPayment();
    $payment->attach(new ChargeResult('session', PaymentStatus::Pending, 'CRC', 7500));
    if ($current !== PaymentStatus::Pending) {
        $payment->apply($current);
    }

    expect(fn () => $payment->confirmLate(new ChargeResult('session', $answer, 'CRC', 7500)))
        ->toThrow(InvalidPaymentTransitionException::class, 'payments.invalid_transition');
    expect($payment->status)->toBe($current);
})->with([
    'a pending payment' => [PaymentStatus::Pending, PaymentStatus::Succeeded],
    'a failed payment' => [PaymentStatus::Failed, PaymentStatus::Succeeded],
    'a confirmed payment' => [PaymentStatus::Succeeded, PaymentStatus::Succeeded],
    'an expired payment the provider reports expired' => [PaymentStatus::Expired, PaymentStatus::Expired],
    'an expired payment the provider reports failed' => [PaymentStatus::Expired, PaymentStatus::Failed],
    'an expired payment still waiting at the provider' => [PaymentStatus::Expired, PaymentStatus::Pending],
]);
