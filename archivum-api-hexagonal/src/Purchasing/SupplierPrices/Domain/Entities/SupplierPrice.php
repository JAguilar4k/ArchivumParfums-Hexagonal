<?php

declare(strict_types=1);

namespace Src\Purchasing\SupplierPrices\Domain\Entities;

use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeVariantId;
use Src\Purchasing\SupplierPrices\Domain\ValueObjects\SupplierPriceId;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\Colones;

final readonly class SupplierPrice
{
    private function __construct(
        public SupplierPriceId $id,
        public BusinessId $businessId,
        public SupplierId $supplierId,
        public PerfumeVariantId $perfumeVariantId,
        public Colones $cost,
        public ?string $supplierSku,
    ) {}

    public static function create(
        SupplierPriceId $id,
        BusinessId $businessId,
        SupplierId $supplierId,
        PerfumeVariantId $perfumeVariantId,
        Colones $cost,
        ?string $supplierSku = null,
    ): self {
        return new self($id, $businessId, $supplierId, $perfumeVariantId, $cost, $supplierSku);
    }

    public static function reconstitute(
        SupplierPriceId $id,
        BusinessId $businessId,
        SupplierId $supplierId,
        PerfumeVariantId $perfumeVariantId,
        Colones $cost,
        ?string $supplierSku,
    ): self {
        return new self($id, $businessId, $supplierId, $perfumeVariantId, $cost, $supplierSku);
    }
}
