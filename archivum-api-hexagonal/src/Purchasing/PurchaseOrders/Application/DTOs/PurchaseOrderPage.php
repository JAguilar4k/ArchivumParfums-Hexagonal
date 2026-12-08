<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\DTOs;

final readonly class PurchaseOrderPage
{
    /** @param list<PurchaseOrderView> $items */
    public function __construct(public array $items, public int $total, public int $page, public int $perPage) {}
}
