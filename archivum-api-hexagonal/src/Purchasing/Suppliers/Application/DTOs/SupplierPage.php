<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Application\DTOs;

use Src\Purchasing\Suppliers\Domain\Entities\Supplier;

final readonly class SupplierPage
{
    /** @param list<Supplier> $items */
    public function __construct(public array $items, public int $total, public int $page, public int $perPage) {}
}
