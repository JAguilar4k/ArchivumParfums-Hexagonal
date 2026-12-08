<?php

declare(strict_types=1);

namespace Src\Purchasing\SupplierPrices\Domain\Contracts;

use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeVariantId;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;
use Src\Shared\Domain\ValueObjects\Colones;

interface SupplierPriceRepository
{
    public function has(SupplierId $supplier, PerfumeVariantId $variant): bool;

    public function costOf(SupplierId $supplier, PerfumeVariantId $variant): ?Colones;

    public function put(SupplierId $supplier, PerfumeVariantId $variant, Colones $cost): void;
}
