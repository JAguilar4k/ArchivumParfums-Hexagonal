<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\UseCases;

use Src\Purchasing\PurchaseOrders\Application\DTOs\DraftPurchaseOrderCommand;
use Src\Purchasing\PurchaseOrders\Application\Services\PurchaseOrderLines;
use Src\Purchasing\PurchaseOrders\Domain\Contracts\PurchaseOrderRepository;
use Src\Purchasing\PurchaseOrders\Domain\Entities\PurchaseOrder;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\PurchaseOrderInputException;
use Src\Purchasing\Suppliers\Domain\Contracts\SupplierRepository;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class DraftPurchaseOrder
{
    public function __construct(
        private PurchaseOrderRepository $orders,
        private SupplierRepository $suppliers,
        private PurchaseOrderLines $lines,
        private BusinessContext $business,
        private TransactionRunner $transaction,
    ) {}

    /** Draft an order for a supplier with bottles that the customers already paid (R42). */
    public function execute(DraftPurchaseOrderCommand $command): PurchaseOrder
    {
        return $this->transaction->run(function () use ($command): PurchaseOrder {
            $supplier = new SupplierId($command->supplierId);
            if ($this->suppliers->findById($supplier) === null) {
                throw PurchaseOrderInputException::fields(['proveedor_id' => 'purchasing.supplier.not_found']);
            }

            ['lines' => $lines, 'assignments' => $assignments] = $this->lines->group($supplier, $command->orderLineIds);
            $order = PurchaseOrder::create($this->orders->nextId(), $this->business->current(), $supplier, $lines, $command->notes);
            $this->orders->add($order);
            $this->lines->assign($command->orderLineIds, $assignments);

            return $order;
        });
    }
}
