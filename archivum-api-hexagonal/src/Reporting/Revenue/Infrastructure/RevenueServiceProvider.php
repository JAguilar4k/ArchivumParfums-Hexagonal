<?php

declare(strict_types=1);

namespace Src\Reporting\Revenue\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Src\Reporting\Revenue\Application\Contracts\RevenueReader;
use Src\Reporting\Revenue\Infrastructure\Persistence\Queries\PostgresRevenueReader;

final class RevenueServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        RevenueReader::class => PostgresRevenueReader::class,
    ];
}
