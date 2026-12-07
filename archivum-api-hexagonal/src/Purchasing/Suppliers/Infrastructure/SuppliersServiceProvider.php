<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Src\Purchasing\Suppliers\Domain\Contracts\SupplierRepository;
use Src\Purchasing\Suppliers\Infrastructure\Persistence\Repositories\EloquentSupplierRepository;

final class SuppliersServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        SupplierRepository::class => EloquentSupplierRepository::class,
    ];
}
