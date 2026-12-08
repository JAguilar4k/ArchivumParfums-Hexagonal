<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Persistence\Queries;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Src\Scheduling\Appointments\Domain\Contracts\TestablePerfumes;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;

final readonly class PostgresTestablePerfumes implements TestablePerfumes
{
    public function __construct(private BusinessContext $business, private BusinessTransaction $transaction) {}

    /**
     * The recommender asks outside of a transaction, where row-level security hides every bottle, so the query opens its own.
     *
     * @param  list<string>  $perfumeIds
     * @return list<string>
     */
    public function among(array $perfumeIds): array
    {
        $businessId = $this->business->current()->value;

        $found = $this->transaction->run($businessId, fn (): array => DB::table('decant_bottles as bottle')
            ->join('perfume_variants as variant', function (JoinClause $join): void {
                $join->on('variant.id', '=', 'bottle.perfume_variant_id')->on('variant.business_id', '=', 'bottle.business_id');
            })
            ->where('bottle.business_id', $businessId)
            ->where('bottle.status', 'open')
            ->whereColumn('bottle.remaining_ml', '>', 'bottle.reserved_ml')
            ->whereIn('variant.perfume_id', $perfumeIds)
            ->distinct()
            ->pluck('variant.perfume_id')
            ->all());

        return array_values(array_map(strval(...), $found));
    }
}
