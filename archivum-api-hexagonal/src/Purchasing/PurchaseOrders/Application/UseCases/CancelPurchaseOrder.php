<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\UseCases;

use Src\Purchasing\PurchaseOrders\Application\Contracts\OrderBottles;
use Src\Purchasing\PurchaseOrders\Domain\Contracts\PurchaseOrderRepository;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\InvalidPurchaseOrderTransitionException;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\PurchaseOrderNotFoundException;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderStatus;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class CancelPurchaseOrder
{
    public function __construct(
        private PurchaseOrderRepository $orders,
        private OrderBottles $bottles,
        private TransactionRunner $transaction,
    ) {}

    /** Cancel a draft and leave its bottles for another order. An order already sent cannot go back yet (#177). */
    public function execute(string $id): void
    {
        $this->transaction->run(function () use ($id): void {
            $order = $this->orders->find(new PurchaseOrderId($id), true) ?? throw PurchaseOrderNotFoundException::create();
            $order->cancel();
            if (! $this->orders->saveIfStatus($order, PurchaseOrderStatus::Draft)) {
                throw new InvalidPurchaseOrderTransitionException('purchasing.purchase_order.invalid_transition');
            }
            $this->bottles->release($order->id);
        });
    }
}
