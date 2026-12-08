<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\DTOs;

final readonly class PurchaseOrderFilters
{
    /** @param bool $incoming Only the orders sent or paid that were not received yet. */
    public function __construct(public ?string $supplierId = null, public ?string $status = null, public bool $incoming = false) {}
}
