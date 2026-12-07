<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\Contracts;

/**
 * @phpstan-type PaymentView array{id: string, orderId: string|null, packId: string|null, purpose: string, amount: int, currency: string|null, chargedAmount: int|null, refundedAmount: int, gateway: string, status: string, createdAt: string}
 */
interface CustomerPayments
{
    /** @return list<PaymentView> Payments for the customer's orders and packs in the current business. */
    public function of(string $customerId): array;
}
