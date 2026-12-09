<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Application\UseCases;

use Src\Businesses\Roles\Domain\Contracts\BusinessRoleRepository;
use Src\Businesses\Roles\Domain\Entities\BusinessRole;
use Src\Businesses\Roles\Domain\Exceptions\BusinessRoleNotFoundException;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class ShowRole
{
    public function __construct(private BusinessContext $business, private BusinessRoleRepository $roles) {}

    public function execute(string $id): BusinessRole
    {
        return $this->roles->find($this->business->current(), $id)
            ?? throw new BusinessRoleNotFoundException('roles.not_found');
    }
}
