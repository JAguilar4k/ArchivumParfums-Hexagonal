<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Application\DTOs;

use Src\Purchasing\Suppliers\Domain\Entities\Supplier;

final readonly class SupplierWithBalance
{
    public function __construct(public Supplier $supplier, public SupplierBalance $balance) {}
}
