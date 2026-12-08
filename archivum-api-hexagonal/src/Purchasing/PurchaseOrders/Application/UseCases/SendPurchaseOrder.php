<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\UseCases;

use DateTimeImmutable;
use DateTimeZone;
use Src\Businesses\Profile\Domain\Contracts\BusinessRepository;
use Src\Purchasing\PurchaseOrders\Application\Contracts\OrderBottles;
use Src\Purchasing\PurchaseOrders\Domain\Contracts\PurchaseOrderRepository;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\InvalidPurchaseOrderTransitionException;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\PurchaseOrderNotFoundException;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderStatus;
use Src\Purchasing\Suppliers\Domain\Contracts\SupplierRepository;
use Src\Purchasing\Suppliers\Domain\Exceptions\SupplierNotFoundException;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class SendPurchaseOrder
{
    public function __construct(
        private PurchaseOrderRepository $orders,
        private SupplierRepository $suppliers,
        private BusinessRepository $businesses,
        private OrderBottles $bottles,
        private TransactionRunner $transaction,
    ) {}

    /** Send the draft to its supplier: its bottles are ordered, and it is expected after the lead time (R42). */
    public function execute(string $id, string $sentAt): void
    {
        $this->transaction->run(function () use ($id, $sentAt): void {
            $order = $this->orders->find(new PurchaseOrderId($id), true) ?? throw PurchaseOrderNotFoundException::create();
            $supplier = $this->suppliers->findById($order->supplierId) ?? throw SupplierNotFoundException::create();
            $timezone = $this->businesses->find($order->businessId)->timezone->value ?? 'UTC';

            $order->send(new DateTimeImmutable($sentAt), $supplier->leadTimeDays, new DateTimeZone($timezone));
            if (! $this->orders->saveIfStatus($order, PurchaseOrderStatus::Draft)) {
                throw new InvalidPurchaseOrderTransitionException('purchasing.purchase_order.invalid_transition');
            }
            $this->bottles->markOrdered($order->id);
        });
    }
}
