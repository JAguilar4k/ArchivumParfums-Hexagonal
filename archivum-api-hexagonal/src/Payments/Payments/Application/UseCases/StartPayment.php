<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\UseCases;

use Src\Payments\Payments\Application\Contracts\PayablePackReader;
use Src\Payments\Payments\Application\Contracts\PayableReader;
use Src\Payments\Payments\Application\Contracts\PaymentAttemptLock;
use Src\Payments\Payments\Application\DTOs\PayableCharge;
use Src\Payments\Payments\Application\DTOs\PaymentResult;
use Src\Payments\Payments\Application\Services\PaymentSettlement;
use Src\Payments\Payments\Domain\Contracts\PaymentGateways;
use Src\Payments\Payments\Domain\Contracts\PaymentRepository;
use Src\Payments\Payments\Domain\Entities\Payment;
use Src\Payments\Payments\Domain\Exceptions\GatewayUnavailableException;
use Src\Payments\Payments\Domain\Exceptions\InvalidPaymentTransitionException;
use Src\Payments\Payments\Domain\ValueObjects\ChargeReference;
use Src\Payments\Payments\Domain\ValueObjects\ChargeRequest;
use Src\Payments\Payments\Domain\ValueObjects\ChargeResult;
use Src\Payments\Payments\Domain\ValueObjects\Payable;
use Src\Payments\Payments\Domain\ValueObjects\PaymentMethod;
use Src\Payments\Payments\Domain\ValueObjects\PaymentPurpose;
use Src\Payments\Payments\Domain\ValueObjects\PaymentStatus;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\Colones;

final readonly class StartPayment
{
    public function __construct(
        private PayableReader $orders,
        private PayablePackReader $packs,
        private PaymentRepository $payments,
        private PaymentGateways $gateways,
        private TransactionRunner $transaction,
        private PaymentSettlement $settlement,
        private PaymentAttemptLock $attemptLock,
    ) {}

    /**
     * Start the payment of an order or decant pack using the server's amount. A change of gateway or
     * method can replace a pending attempt only after the old gateway confirms its outcome.
     */
    public function execute(Payable $payable, string $userId, PaymentMethod $method = PaymentMethod::Card, ?string $gateway = null): PaymentResult
    {
        $attempt = $this->transaction->run(function () use ($payable, $userId, $method, $gateway): Payment|PaymentResult {
            $charge = $this->charge($payable, $userId, $gateway);
            $pending = $this->payments->pending($payable, $charge->purpose);

            if ($pending !== null && ($pending->providerReference === null || ($pending->gateway === $charge->gateway && $pending->method === $method))) {
                return PaymentResult::from($pending, communicationError: $pending->providerReference === null);
            }

            $payment = $this->prepareAttempt($payable, $charge, $method);
            if ($pending !== null) {
                return $pending;
            }

            $this->payments->save($payment);

            return $payment;
        });

        if ($attempt instanceof Payment && $attempt->providerReference !== null) {
            $attempt = $this->replace($attempt, $userId, $method, $gateway);
        }

        if ($attempt instanceof PaymentResult) {
            return $attempt;
        }

        // The attempt is committed before the remote POST: losing its response cannot enable a second charge.
        try {
            $result = $this->gateways->for($attempt->gateway)->create(new ChargeRequest($attempt->id->value, $attempt->businessId->value, $attempt->amount->amount, $method, $attempt->exchangeRate));
        } catch (GatewayUnavailableException) {
            return PaymentResult::from($attempt, true, true);
        }

        return $this->transaction->run(function () use ($attempt, $result): PaymentResult {
            $payment = $this->payments->find($attempt->id, true) ?? throw new InvalidPaymentTransitionException('payments.unknown_outcome');
            $payment->attach($result);
            if (in_array($result->status, [PaymentStatus::Failed, PaymentStatus::Expired], true)) {
                $payment->apply($result->status);
            }
            // Creation alone cannot mark an order or a pack paid; a verified notice (#94) or the reconciliation (#96) asks the provider.
            $this->payments->save($payment);

            return PaymentResult::from($payment, true);
        });
    }

    /** Close the remote checkout outside the row-locking transactions. */
    private function replace(Payment $pending, string $userId, PaymentMethod $method, ?string $gateway): Payment|PaymentResult
    {
        try {
            return $this->attemptLock->run($pending->id, function () use ($pending, $userId, $method, $gateway): Payment|PaymentResult {
                $reference = new ChargeReference(
                    $pending->id->value,
                    $pending->providerReference ?? throw new InvalidPaymentTransitionException('payments.unknown_outcome'),
                    $pending->chargedCurrency,
                    $pending->chargedAmount,
                    $pending->checkoutReference,
                    captureAllowed: false,
                    captureReference: $pending->captureReference,
                );
                $result = $this->gateways->for($pending->gateway)->abandon($reference);

                return $this->transaction->run(fn (): Payment|PaymentResult => $this->finishReplacement($pending, $result, $userId, $method, $gateway));
            });
        } catch (GatewayUnavailableException) {
            return PaymentResult::from($pending, communicationError: true);
        }
    }

    private function finishReplacement(Payment $previous, ChargeResult $result, string $userId, PaymentMethod $method, ?string $gateway): Payment|PaymentResult
    {
        $payable = $previous->payable;
        $locked = $this->settlement->lockPayable($payable);
        $payment = $this->payments->find($previous->id, true) ?? throw new InvalidPaymentTransitionException('payments.unknown_outcome');

        if ($payment->status === PaymentStatus::Pending) {
            $this->settlement->settle($payment, $locked, $result);
        } elseif ($result->status === PaymentStatus::Succeeded) {
            $this->settlement->settleLate($payment, $locked, $result);

            return PaymentResult::from($payment);
        }

        if (! in_array($payment->status, [PaymentStatus::Failed, PaymentStatus::Expired], true)) {
            return PaymentResult::from($payment);
        }

        $charge = $this->charge($payable, $userId, $gateway);
        $pending = $this->payments->pending($payable, $charge->purpose);
        if ($pending !== null) {
            return PaymentResult::from($pending, communicationError: $pending->providerReference === null);
        }

        $attempt = $this->prepareAttempt($payable, $charge, $method);
        $this->payments->save($attempt);

        return $attempt;
    }

    private function prepareAttempt(Payable $payable, PayableCharge $charge, PaymentMethod $method): Payment
    {
        if ($charge->amount === 0) {
            throw new InvalidPaymentTransitionException('payments.not_payable');
        }
        if ($charge->gateway === 'paypal' && ($charge->exchangeRate === null || (float) $charge->exchangeRate <= 0)) {
            throw new InvalidValueException('payments.invalid_exchange_rate');
        }

        $gateway = $this->gateways->for($charge->gateway);
        if (! in_array($method, $gateway->supportedMethods(), true)) {
            throw new InvalidValueException('payments.unsupported_method');
        }

        $payment = Payment::create($this->payments->nextId(), new BusinessId($charge->businessId), $payable, $charge->purpose, new Colones($charge->amount), $charge->gateway, $method, $charge->exchangeRate);
        $gateway->validateCharge(new ChargeRequest($payment->id->value, $charge->businessId, $charge->amount, $method, $charge->exchangeRate));

        return $payment;
    }

    private function charge(Payable $payable, string $userId, ?string $gateway): PayableCharge
    {
        return $payable->type === 'decant_pack'
            ? $this->packCharge($payable->id, $userId, $gateway)
            : $this->orderCharge($payable->id, $userId, $gateway);
    }

    /** What a locked order owes now: its deposit or its total while it waits for its payment, its balance once ready. */
    private function orderCharge(string $orderId, string $userId, ?string $gateway): PayableCharge
    {
        $order = $this->orders->findForPayment($orderId, $userId, $gateway);
        if (! in_array($order->status, ['pending_payment', 'ready'], true)) {
            throw new InvalidPaymentTransitionException('payments.not_payable');
        }
        if ($order->refundPending) {
            throw new InvalidPaymentTransitionException('payments.refund_pending');
        }
        $purpose = $order->status === 'pending_payment' ? ($order->hasBottles ? PaymentPurpose::Deposit : PaymentPurpose::Full) : PaymentPurpose::Balance;
        $amount = match ($order->status) {
            'pending_payment' => max(0, $order->dueNow - $order->paid),
            default => max(0, $order->subtotal - $order->paid),
        };

        return new PayableCharge($order->businessId, $purpose, $amount, $order->gateway, $order->exchangeRate);
    }

    /** What a locked decant pack owes: the full price of its offer, only while it waits for its payment (R33). */
    private function packCharge(string $packId, string $userId, ?string $gateway): PayableCharge
    {
        $pack = $this->packs->findForPayment($packId, $userId, $gateway);
        if ($pack->status !== 'pending_payment') {
            throw new InvalidPaymentTransitionException('payments.not_payable');
        }

        return new PayableCharge($pack->businessId, PaymentPurpose::Full, $pack->price, $pack->gateway, $pack->exchangeRate);
    }
}
