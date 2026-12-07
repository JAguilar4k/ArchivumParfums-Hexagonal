<?php

declare(strict_types=1);

namespace Src\Catalog\Perfumes\Application\Contracts;

use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeId;

interface SupplierCosts
{
    /**
     * Costs of the active suppliers for the presentations of a perfume, by presentation and from the cheapest.
     *
     * @return array<string, non-empty-list<array{supplierId: string, supplierName: string, cost: int}>>
     */
    public function ofPerfume(PerfumeId $perfume): array;
}
