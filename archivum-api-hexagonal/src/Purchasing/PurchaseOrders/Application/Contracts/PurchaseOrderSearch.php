<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\Contracts;

use Src\Purchasing\PurchaseOrders\Application\DTOs\PurchaseOrderFilters;
use Src\Purchasing\PurchaseOrders\Application\DTOs\PurchaseOrderPage;
use Src\Purchasing\PurchaseOrders\Application\DTOs\PurchaseOrderView;

interface PurchaseOrderSearch
{
    public function view(string $id): ?PurchaseOrderView;

    public function page(PurchaseOrderFilters $filters, int $page, int $perPage): PurchaseOrderPage;
}
