<?php

declare(strict_types=1);

namespace Src\Reporting\Revenue\Application\Contracts;

use Src\Reporting\Revenue\Application\DTOs\GatewayRevenue;

interface RevenueReader
{
    /**
     * Add up the confirmed payments and refunds of the business of the session between two of its local days, both
     * included. A gateway without movements is left out.
     *
     * @return list<GatewayRevenue>
     */
    public function between(string $from, string $to): array;
}
