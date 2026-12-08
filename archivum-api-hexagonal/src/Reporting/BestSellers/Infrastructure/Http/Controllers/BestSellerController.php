<?php

declare(strict_types=1);

namespace Src\Reporting\BestSellers\Infrastructure\Http\Controllers;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Src\Reporting\BestSellers\Application\UseCases\GetBestSellers;
use Src\Reporting\BestSellers\Infrastructure\Http\Requests\IndexBestSellers;
use Src\Reporting\BestSellers\Infrastructure\Http\Resources\PerfumeSalesResource;

final readonly class BestSellerController
{
    /**
     * List the perfumes that the business of the session sold the most between two local days, both included, with the
     * bottles, the decants and the ml of those decants. An order counts on the day it was placed, once it was paid.
     */
    public function index(IndexBestSellers $request, GetBestSellers $bestSellers): AnonymousResourceCollection
    {
        return PerfumeSalesResource::collection($bestSellers->execute(
            $request->string('desde')->toString(),
            $request->string('hasta')->toString(),
            $request->string('orden')->toString() === 'decants',
            $request->integer('limite', GetBestSellers::DEFAULT_LIMIT),
        ));
    }
}
