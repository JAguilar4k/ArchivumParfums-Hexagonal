<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Application\DTOs;

final readonly class SupplierPage
{
    /** @param list<SupplierWithBalance> $items */
    public function __construct(public array $items, public int $total, public int $page, public int $perPage) {}
}
