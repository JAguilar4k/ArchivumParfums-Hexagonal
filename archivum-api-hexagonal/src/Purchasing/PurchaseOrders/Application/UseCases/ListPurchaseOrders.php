<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\UseCases;

use Src\Purchasing\PurchaseOrders\Application\Contracts\PurchaseOrderSearch;
use Src\Purchasing\PurchaseOrders\Application\DTOs\PurchaseOrderFilters;
use Src\Purchasing\PurchaseOrders\Application\DTOs\PurchaseOrderPage;

final readonly class ListPurchaseOrders
{
    public function __construct(private PurchaseOrderSearch $orders) {}

    public function execute(PurchaseOrderFilters $filters, int $page, int $perPage): PurchaseOrderPage
    {
        return $this->orders->page($filters, $page, $perPage);
    }
}
