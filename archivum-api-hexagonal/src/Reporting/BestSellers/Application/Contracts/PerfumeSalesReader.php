<?php

declare(strict_types=1);

namespace Src\Reporting\BestSellers\Application\Contracts;

use Src\Reporting\BestSellers\Application\DTOs\PerfumeSales;

interface PerfumeSalesReader
{
    /**
     * Read what the business of the session sold between two of its local days, both included, starting with the
     * perfume that sold the most.
     *
     * @param  bool  $byDecants  Order by the decants sold instead of the bottles.
     * @return list<PerfumeSales>
     */
    public function between(string $from, string $to, bool $byDecants, int $limit): array;
}
