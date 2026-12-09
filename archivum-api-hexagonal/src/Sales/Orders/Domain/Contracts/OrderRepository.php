<?php

declare(strict_types=1);

namespace Src\Sales\Orders\Domain\Contracts;

use DateTimeImmutable;
use Src\Sales\Orders\Domain\Entities\Order;
use Src\Sales\Orders\Domain\ValueObjects\OrderId;
use Src\Sales\Orders\Domain\ValueObjects\OrderStatus;

interface OrderRepository
{
    public function nextId(): OrderId;

    public function nextLineId(): string;

    public function find(OrderId $id, bool $forUpdate = false): ?Order;

    /**
     * The orders of those lines, locked in the order of their identifiers.
     *
     * @param  list<string>  $lineIds
     * @return list<Order>
     */
    public function ofLinesForUpdate(array $lineIds): array;

    public function save(Order $order): void;

    /**
     * Count the orders of a customer of the current store that still wait for their payment at that moment: one whose
     * time to pay ended no longer takes a payment, even before the expiry marks it (R25).
     */
    public function countPendingPayment(string $customerId, DateTimeImmutable $at): int;

    /** Store the aggregate only while its row still has the status it was read with; answer whether it did. */
    public function saveIfStatus(Order $order, OrderStatus $expected): bool;
}
