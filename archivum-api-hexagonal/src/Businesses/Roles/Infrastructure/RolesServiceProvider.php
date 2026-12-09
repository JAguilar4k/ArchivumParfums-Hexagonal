<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Src\Businesses\Roles\Domain\Contracts\BusinessRoleRepository;
use Src\Businesses\Roles\Infrastructure\Persistence\Repositories\EloquentBusinessRoleRepository;

final class RolesServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        BusinessRoleRepository::class => EloquentBusinessRoleRepository::class,
    ];
}
