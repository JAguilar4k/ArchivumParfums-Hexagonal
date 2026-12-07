<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\Contracts;

use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderLineId;

/** The bottles of the orders of the customers, which the sales module owns. */
interface OrderBottles
{
    /**
     * The lines that a purchase order may take: pending bottles of confirmed orders, in no other purchase order (R42).
     *
     * @param  list<string>  $lineIds
     * @return array<string, array{variantId: string, quantity: int}> By line identifier.
     */
    public function available(array $lineIds): array;

    /** Tie an available line to the line of a purchase order; answer whether it was still available. */
    public function assign(string $lineId, PurchaseOrderLineId $purchaseLine): bool;

    /** Untie every line of the purchase order. */
    public function release(PurchaseOrderId $purchase): void;

    /** Mark as ordered the lines of the purchase order, and the orders with no pending bottle left. */
    public function markOrdered(PurchaseOrderId $purchase): void;

    /**
     * The lines of the purchase order that still wait for their bottles, from the oldest order to the newest.
     *
     * @return list<array{id: string, purchaseLineId: string, quantity: int}>
     */
    public function waiting(PurchaseOrderId $purchase): array;

    /**
     * Mark lines as received, and as ready the orders that wait for nothing else (R27).
     *
     * @param  list<string>  $lineIds
     */
    public function markReceived(array $lineIds): void;
}
