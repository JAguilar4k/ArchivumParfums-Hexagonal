<?php

declare(strict_types=1);

namespace Src\Sales\Orders\Application\UseCases;

use Src\Sales\Orders\Domain\Contracts\OrderRepository;
use Src\Sales\Orders\Domain\Entities\OrderLine;
use Src\Sales\Orders\Domain\Exceptions\OrderConflictException;
use Src\Sales\Orders\Domain\ValueObjects\OrderStatus;
use Src\Shared\Domain\Contracts\CustomerNotifier;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\ValueObjects\CustomerNotice;

final readonly class MarkBottlesReceived
{
    public function __construct(private OrderRepository $orders, private TransactionRunner $transaction, private CustomerNotifier $notifier) {}

    /**
     * Mark lines as received, and tell the customers whose order became ready (R27).
     *
     * @param  list<string>  $lineIds
     */
    public function execute(array $lineIds): void
    {
        $this->transaction->run(function () use ($lineIds): void {
            foreach ($this->orders->ofLinesForUpdate($lineIds) as $order) {
                $status = $order->status;
                $ownLines = array_map(fn (OrderLine $line): string => $line->id, $order->lines);
                $order->receiveBottles(array_values(array_intersect($ownLines, $lineIds)));
                if (! $this->orders->saveIfStatus($order, $status)) {
                    throw new OrderConflictException('orders.transition');
                }

                if ($order->status === OrderStatus::Ready) {
                    $this->notifier->schedule(CustomerNotice::OrderReady, $order->businessId->value, $order->customerId, $order->id->value, [
                        'balance' => (string) $order->amounts->balance,
                    ]);
                }
            }
        });
    }
}
