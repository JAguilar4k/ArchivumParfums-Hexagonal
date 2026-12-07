<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Persistence\Queries;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Src\Scheduling\Appointments\Domain\Contracts\TestablePerfumes;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class PostgresTestablePerfumes implements TestablePerfumes
{
    public function __construct(private BusinessContext $business) {}

    /**
     * @param  list<string>  $perfumeIds
     * @return list<string>
     */
    public function among(array $perfumeIds): array
    {
        $found = DB::table('decant_bottles as bottle')
            ->join('perfume_variants as variant', function (JoinClause $join): void {
                $join->on('variant.id', '=', 'bottle.perfume_variant_id')->on('variant.business_id', '=', 'bottle.business_id');
            })
            ->where('bottle.business_id', $this->business->current()->value)
            ->where('bottle.status', 'open')
            ->whereColumn('bottle.remaining_ml', '>', 'bottle.reserved_ml')
            ->whereIn('variant.perfume_id', $perfumeIds)
            ->distinct()
            ->pluck('variant.perfume_id')
            ->all();

        return array_values(array_map(strval(...), $found));
    }
}
