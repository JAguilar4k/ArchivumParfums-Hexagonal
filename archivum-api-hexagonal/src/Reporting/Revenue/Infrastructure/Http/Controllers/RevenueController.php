<?php

declare(strict_types=1);

namespace Src\Reporting\Revenue\Infrastructure\Http\Controllers;

use Src\Reporting\Revenue\Application\UseCases\GetRevenue;
use Src\Reporting\Revenue\Infrastructure\Http\Requests\ShowRevenue;
use Src\Reporting\Revenue\Infrastructure\Http\Resources\RevenueResource;

final readonly class RevenueController
{
    /**
     * Report what the business of the session collected and refunded between two local days, both included, in total
     * and by gateway. Only confirmed payments and refunds count, each one on the day it was confirmed.
     */
    public function show(ShowRevenue $request, GetRevenue $revenue): RevenueResource
    {
        return new RevenueResource($revenue->execute($request->string('desde')->toString(), $request->string('hasta')->toString()));
    }
}
