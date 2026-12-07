<?php

declare(strict_types=1);

namespace Src\Reporting\BestSellers\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Src\Reporting\BestSellers\Application\Contracts\PerfumeSalesReader;
use Src\Reporting\BestSellers\Infrastructure\Persistence\Queries\PostgresPerfumeSalesReader;

final class BestSellersServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        PerfumeSalesReader::class => PostgresPerfumeSalesReader::class,
    ];
}
