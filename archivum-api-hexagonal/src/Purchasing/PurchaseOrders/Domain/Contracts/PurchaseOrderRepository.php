<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Domain\Contracts;

use Src\Purchasing\PurchaseOrders\Domain\Entities\PurchaseOrder;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderLineId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderStatus;

interface PurchaseOrderRepository
{
    public function nextId(): PurchaseOrderId;

    public function nextLineId(): PurchaseOrderLineId;

    public function add(PurchaseOrder $order): void;

    public function find(PurchaseOrderId $id, bool $forUpdate = false): ?PurchaseOrder;

    /** Store the order and its lines only while its row still has that status; answer whether it did. */
    public function saveIfStatus(PurchaseOrder $order, PurchaseOrderStatus $expected): bool;
}
