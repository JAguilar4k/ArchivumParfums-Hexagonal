<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\UseCases;

use DateTimeImmutable;
use Src\Purchasing\PurchaseOrders\Application\Contracts\OrderBottles;
use Src\Purchasing\PurchaseOrders\Domain\Contracts\PurchaseOrderRepository;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\InvalidPurchaseOrderTransitionException;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\PurchaseOrderInputException;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\PurchaseOrderNotFoundException;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderStatus;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class ReceivePurchaseOrder
{
    public function __construct(
        private PurchaseOrderRepository $orders,
        private OrderBottles $bottles,
        private TransactionRunner $transaction,
    ) {}

    /**
     * Receive the order with the quantity that arrived of every line (R27). When fewer bottles arrive, the oldest
     * customer orders take them, and the rest stay ordered until the owner marks them as unavailable (#86).
     *
     * @param  array<string, int>  $quantities  By line of the purchase order.
     */
    public function execute(string $id, array $quantities, string $receivedAt): void
    {
        $this->transaction->run(function () use ($id, $quantities, $receivedAt): void {
            $order = $this->orders->find(new PurchaseOrderId($id), true) ?? throw PurchaseOrderNotFoundException::create();
            $isPaid = $order->status === PurchaseOrderStatus::Paid;
            if ($isPaid && array_diff_key($order->lines, $quantities) !== []) {
                throw PurchaseOrderInputException::fields(['lineas' => 'purchasing.purchase_order.missing_line']);
            }

            $order->receive(new DateTimeImmutable($receivedAt), $quantities);
            if (! $this->orders->saveIfStatus($order, PurchaseOrderStatus::Paid)) {
                throw new InvalidPurchaseOrderTransitionException('purchasing.purchase_order.invalid_transition');
            }

            $received = [];
            foreach ($this->bottles->waiting($order->id) as $line) {
                if ($line['quantity'] <= $quantities[$line['purchaseLineId']]) {
                    $quantities[$line['purchaseLineId']] -= $line['quantity'];
                    $received[] = $line['id'];
                }
            }
            $this->bottles->markReceived($received);
        });
    }
}
