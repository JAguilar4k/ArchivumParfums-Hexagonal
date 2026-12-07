<?php

declare(strict_types=1);

namespace Src\Reporting\BestSellers\Infrastructure\Persistence\Queries;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Src\Reporting\BestSellers\Application\Contracts\PerfumeSalesReader;
use Src\Reporting\BestSellers\Application\DTOs\PerfumeSales;
use Src\Shared\Domain\Contracts\BusinessContext;
use stdClass;

/** Read the report from the view v_perfume_sales in one query, under the row policies of the session. */
final readonly class PostgresPerfumeSalesReader implements PerfumeSalesReader
{
    /** Receive the business of the session, which the query filters by besides row-level security. */
    public function __construct(private BusinessContext $context) {}

    public function between(string $from, string $to, bool $byDecants, int $limit): array
    {
        // A tie goes to the perfume that sold more of the other kind, and then by brand and name.
        [$first, $second] = $byDecants ? ['decants', 'bottles'] : ['bottles', 'decants'];

        return array_values(DB::table('v_perfume_sales as s')
            ->join('perfumes as p', fn (JoinClause $join) => $join->on('p.id', '=', 's.perfume_id')->on('p.business_id', '=', 's.business_id'))
            ->where('s.business_id', $this->context->current()->value)
            ->whereBetween('s.day', [$from, $to])
            ->groupBy('p.id', 'p.brand', 'p.name')
            ->selectRaw('p.id, p.brand, p.name, sum(s.bottles) AS bottles, sum(s.decants) AS decants, sum(s.decant_ml) AS decant_ml')
            ->orderByDesc($first)->orderByDesc($second)->orderBy('p.brand')->orderBy('p.name')->orderBy('p.id')
            ->limit($limit)
            ->get()
            ->map(fn (stdClass $row): PerfumeSales => new PerfumeSales(
                (string) $row->id, (string) $row->brand, (string) $row->name, (int) $row->bottles, (int) $row->decants, (int) $row->decant_ml,
            ))
            ->all());
    }
}
