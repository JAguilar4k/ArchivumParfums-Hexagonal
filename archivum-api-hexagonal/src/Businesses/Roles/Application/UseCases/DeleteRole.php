<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Application\UseCases;

use Src\Businesses\Roles\Domain\Contracts\BusinessRoleRepository;
use Src\Businesses\Roles\Domain\Exceptions\BusinessRoleNotFoundException;
use Src\Shared\Domain\Contracts\BusinessAccessLock;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class DeleteRole
{
    public function __construct(
        private BusinessContext $business,
        private BusinessRoleRepository $roles,
        private BusinessAccessLock $access,
        private TransactionRunner $transactions,
    ) {}

    public function execute(string $id): void
    {
        $businessId = $this->business->current();

        $this->transactions->run(function () use ($businessId, $id): void {
            $this->access->lock($businessId);
            $role = $this->roles->find($businessId, $id) ?? throw new BusinessRoleNotFoundException('roles.not_found');
            $this->roles->delete($role);
        });
    }
}
