<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\UseCases;

use Src\Purchasing\PurchaseOrders\Application\Contracts\PurchaseOrderSearch;
use Src\Purchasing\PurchaseOrders\Application\DTOs\PurchaseOrderView;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\PurchaseOrderNotFoundException;

final readonly class GetPurchaseOrder
{
    public function __construct(private PurchaseOrderSearch $orders) {}

    public function execute(string $id): PurchaseOrderView
    {
        return $this->orders->view($id) ?? throw PurchaseOrderNotFoundException::create();
    }
}
