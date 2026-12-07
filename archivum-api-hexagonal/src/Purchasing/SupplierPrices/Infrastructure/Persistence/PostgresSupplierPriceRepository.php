<?php

declare(strict_types=1);

namespace Src\Purchasing\SupplierPrices\Infrastructure\Persistence;

use Illuminate\Support\Facades\DB;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeVariantId;
use Src\Purchasing\SupplierPrices\Domain\Contracts\SupplierPriceRepository;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\Colones;

final readonly class PostgresSupplierPriceRepository implements SupplierPriceRepository
{
    public function __construct(private BusinessContext $business) {}

    public function has(SupplierId $supplier, PerfumeVariantId $variant): bool
    {
        return DB::table('supplier_prices')
            ->where('business_id', $this->business->current()->value)
            ->where('supplier_id', $supplier->value)
            ->where('perfume_variant_id', $variant->value)
            ->exists();
    }

    public function costOf(SupplierId $supplier, PerfumeVariantId $variant): ?Colones
    {
        $cost = DB::table('supplier_prices')
            ->where('business_id', $this->business->current()->value)
            ->where('supplier_id', $supplier->value)
            ->where('perfume_variant_id', $variant->value)
            ->value('cost');

        return $cost === null ? null : new Colones((int) $cost);
    }

    public function put(SupplierId $supplier, PerfumeVariantId $variant, Colones $cost): void
    {
        $now = now();
        DB::table('supplier_prices')->upsert([
            'business_id' => $this->business->current()->value,
            'supplier_id' => $supplier->value,
            'perfume_variant_id' => $variant->value,
            'cost' => $cost->amount,
            'created_at' => $now,
            'updated_at' => $now,
        ], ['business_id', 'supplier_id', 'perfume_variant_id'], ['cost', 'updated_at']);
    }
}
