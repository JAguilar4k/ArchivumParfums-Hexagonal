<?php

declare(strict_types=1);

namespace Src\Sales\Orders\Application\UseCases;

use Src\Sales\Orders\Domain\Contracts\OrderRepository;
use Src\Sales\Orders\Domain\Exceptions\OrderConflictException;
use Src\Sales\Orders\Domain\ValueObjects\OrderStatus;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class MarkBottlesOrdered
{
    public function __construct(private OrderRepository $orders, private TransactionRunner $transaction) {}

    /**
     * Mark lines as ordered from their supplier, and the orders with no pending bottle left. An order that its customer
     * cancelled meanwhile stops the whole operation.
     *
     * @param  list<string>  $lineIds
     */
    public function execute(array $lineIds): void
    {
        $this->transaction->run(function () use ($lineIds): void {
            foreach ($this->orders->ofLinesForUpdate($lineIds) as $order) {
                if ($order->status !== OrderStatus::Confirmed) {
                    throw new OrderConflictException('orders.not_confirmed');
                }

                $order->markOrdered($lineIds);
                if (! $this->orders->saveIfStatus($order, OrderStatus::Confirmed)) {
                    throw new OrderConflictException('orders.transition');
                }
            }
        });
    }
}
