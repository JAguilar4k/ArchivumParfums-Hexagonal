<?php

declare(strict_types=1);

namespace Src\Catalog\Perfumes\Infrastructure\Pricing;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Src\Catalog\Perfumes\Application\Contracts\SupplierCosts;
use Src\Catalog\Perfumes\Domain\Contracts\VariantCost;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeId;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeVariantId;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\Colones;

/** Read the costs that the active suppliers of the business gave (R2). With a tie, the supplier first in the alphabet. */
final readonly class PostgresSupplierCosts implements SupplierCosts, VariantCost
{
    public function __construct(private BusinessContext $business) {}

    public function costOf(PerfumeVariantId $variant): ?Colones
    {
        $cost = $this->costs()->where('supplier_prices.perfume_variant_id', $variant->value)->value('supplier_prices.cost');

        return $cost === null ? null : new Colones((int) $cost);
    }

    public function ofPerfume(PerfumeId $perfume): array
    {
        $costs = [];
        $rows = $this->costs()
            ->join('perfume_variants', function (JoinClause $join): void {
                $join->on('perfume_variants.id', '=', 'supplier_prices.perfume_variant_id')
                    ->on('perfume_variants.business_id', '=', 'supplier_prices.business_id');
            })
            ->where('perfume_variants.perfume_id', $perfume->value)
            ->get(['supplier_prices.perfume_variant_id', 'suppliers.id', 'suppliers.name', 'supplier_prices.cost']);

        foreach ($rows as $row) {
            $costs[(string) $row->perfume_variant_id][] = [
                'supplierId' => (string) $row->id,
                'supplierName' => (string) $row->name,
                'cost' => (int) $row->cost,
            ];
        }

        return $costs;
    }

    private function costs(): Builder
    {
        return DB::table('supplier_prices')
            ->join('suppliers', function (JoinClause $join): void {
                $join->on('suppliers.id', '=', 'supplier_prices.supplier_id')
                    ->on('suppliers.business_id', '=', 'supplier_prices.business_id');
            })
            ->where('supplier_prices.business_id', $this->business->current()->value)
            ->where('suppliers.is_active', true)
            ->orderBy('supplier_prices.cost')
            ->orderBy('suppliers.name');
    }
}
