<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\Services;

use Src\Payments\Payments\Domain\Entities\Payment;
use Src\Shared\Domain\Contracts\CustomerNotifier;
use Src\Shared\Domain\ValueObjects\CustomerNotice;

final readonly class SchedulePaymentConfirmation
{
    public function __construct(private CustomerNotifier $notifier) {}

    public function schedule(Payment $payment, string $customerId): void
    {
        $details = [
            'purpose' => $payment->purpose->value,
            'payable_type' => $payment->payable->type,
            'amount_crc' => (string) $payment->amount->amount,
        ];
        if ($payment->gateway === 'paypal') {
            $details['amount_usd_cents'] = (string) $payment->chargedAmount;
        }

        $this->notifier->schedule(CustomerNotice::PaymentSucceeded, $payment->businessId->value, $customerId, $payment->id->value, $details);
    }
}
