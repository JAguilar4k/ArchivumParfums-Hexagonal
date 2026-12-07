<?php

declare(strict_types=1);

namespace Src\Reporting\Revenue\Infrastructure\Persistence\Queries;

use Illuminate\Support\Facades\DB;
use Src\Reporting\Revenue\Application\Contracts\RevenueReader;
use Src\Reporting\Revenue\Application\DTOs\GatewayRevenue;
use Src\Shared\Domain\Contracts\BusinessContext;
use stdClass;

/** Read the report from the view v_daily_revenue, which PostgreSQL adds up under the row policies of the session. */
final readonly class PostgresRevenueReader implements RevenueReader
{
    /** Receive the business of the session, which the query filters by besides row-level security. */
    public function __construct(private BusinessContext $context) {}

    public function between(string $from, string $to): array
    {
        return array_values(DB::table('v_daily_revenue')
            ->where('business_id', $this->context->current()->value)
            ->whereBetween('day', [$from, $to])
            ->groupBy('gateway')
            ->selectRaw('gateway, sum(collected) AS collected, sum(refunded) AS refunded')
            ->get()
            ->map(fn (stdClass $row): GatewayRevenue => new GatewayRevenue((string) $row->gateway, (int) $row->collected, (int) $row->refunded))
            ->all());
    }
}
