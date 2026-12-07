<?php

declare(strict_types=1);

namespace Src\Sales\Orders\Application\UseCases;

use Src\Sales\Orders\Domain\Contracts\OrderRepository;
use Src\Sales\Orders\Domain\Entities\Order;
use Src\Sales\Orders\Domain\Exceptions\OrderConflictException;
use Src\Sales\Orders\Domain\Exceptions\OrderNotFoundException;
use Src\Sales\Orders\Domain\ValueObjects\OrderId;
use Src\Sales\Orders\Domain\ValueObjects\OrderStatus;
use Src\Shared\Domain\Contracts\CustomerNotifier;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\ValueObjects\CustomerNotice;

final readonly class MarkOrderReady
{
    public function __construct(private OrderRepository $orders, private TransactionRunner $transaction, private CustomerNotifier $notifier) {}

    public function execute(string $orderId): Order
    {
        return $this->transaction->run(function () use ($orderId): Order {
            $order = $this->orders->find(new OrderId($orderId), true) ?? throw new OrderNotFoundException('orders.not_found');
            $order->markReady();
            if (! $this->orders->saveIfStatus($order, OrderStatus::Ordered)) {
                throw new OrderConflictException('orders.transition');
            }

            $this->notifier->schedule(CustomerNotice::OrderReady, $order->businessId->value, $order->customerId, $order->id->value, [
                'balance' => (string) $order->amounts->balance,
            ]);

            return $order;
        });
    }
}
