<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Application\UseCases;

use Src\Businesses\Roles\Domain\Contracts\BusinessRoleRepository;
use Src\Businesses\Roles\Domain\Entities\BusinessRole;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class ListRoles
{
    public function __construct(private BusinessContext $business, private BusinessRoleRepository $roles) {}

    /** @return list<BusinessRole> */
    public function execute(): array
    {
        return $this->roles->all($this->business->current());
    }
}
