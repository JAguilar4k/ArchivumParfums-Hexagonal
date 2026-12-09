<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Application\UseCases;

use Src\Businesses\Roles\Application\DTOs\RoleFields;
use Src\Businesses\Roles\Domain\Contracts\BusinessRoleRepository;
use Src\Businesses\Roles\Domain\Entities\BusinessRole;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class CreateRole
{
    public function __construct(private BusinessContext $business, private BusinessRoleRepository $roles) {}

    public function execute(RoleFields $fields): BusinessRole
    {
        $role = BusinessRole::create($this->roles->nextId(), $this->business->current(), $fields->name ?? '', $fields->abilities ?? []);
        $this->roles->save($role);

        return $role;
    }
}
