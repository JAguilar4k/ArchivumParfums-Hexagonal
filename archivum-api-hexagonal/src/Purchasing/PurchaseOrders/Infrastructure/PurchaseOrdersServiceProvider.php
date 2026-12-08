<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Src\Purchasing\PurchaseOrders\Application\Contracts\OrderBottles;
use Src\Purchasing\PurchaseOrders\Application\Contracts\PurchaseOrderSearch;
use Src\Purchasing\PurchaseOrders\Domain\Contracts\PurchaseOrderRepository;
use Src\Purchasing\PurchaseOrders\Infrastructure\Persistence\PostgresPurchaseOrderRepository;
use Src\Purchasing\PurchaseOrders\Infrastructure\Sales\SalesOrderBottles;

final class PurchaseOrdersServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        PurchaseOrderRepository::class => PostgresPurchaseOrderRepository::class,
        PurchaseOrderSearch::class => PostgresPurchaseOrderRepository::class,
        OrderBottles::class => SalesOrderBottles::class,
    ];
}
