<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\UseCases;

use Src\Purchasing\PurchaseOrders\Domain\Contracts\PurchaseOrderRepository;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\InvalidPurchaseOrderTransitionException;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\PurchaseOrderNotFoundException;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderStatus;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\ValueObjects\Colones;

final readonly class RecordPurchaseOrderPayment
{
    public function __construct(private PurchaseOrderRepository $orders, private TransactionRunner $transaction) {}

    /** Record what the store paid its supplier outside the system: no gateway takes part. */
    public function execute(string $id, int $amount, ?string $reference): void
    {
        $this->transaction->run(function () use ($id, $amount, $reference): void {
            $order = $this->orders->find(new PurchaseOrderId($id), true) ?? throw PurchaseOrderNotFoundException::create();
            $order->recordPayment(new Colones($amount), $reference);
            if (! $this->orders->saveIfStatus($order, PurchaseOrderStatus::Sent)) {
                throw new InvalidPurchaseOrderTransitionException('purchasing.purchase_order.invalid_transition');
            }
        });
    }
}
