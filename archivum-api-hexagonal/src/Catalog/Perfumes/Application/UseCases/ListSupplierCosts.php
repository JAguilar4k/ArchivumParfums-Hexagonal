<?php

declare(strict_types=1);

namespace Src\Catalog\Perfumes\Application\UseCases;

use Src\Catalog\Perfumes\Application\Contracts\SupplierCosts;
use Src\Catalog\Perfumes\Domain\Entities\Perfume;

final readonly class ListSupplierCosts
{
    public function __construct(private SupplierCosts $costs) {}

    /** @return array<string, non-empty-list<array{supplierId: string, supplierName: string, cost: int}>> */
    public function execute(Perfume $perfume): array
    {
        return $this->costs->ofPerfume($perfume->id);
    }
}
