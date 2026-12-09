<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Application\UseCases;

use Src\Businesses\Members\Application\Contracts\StaffAccounts;
use Src\Businesses\Roles\Application\DTOs\RoleFields;
use Src\Businesses\Roles\Domain\Contracts\BusinessRoleRepository;
use Src\Businesses\Roles\Domain\Entities\BusinessRole;
use Src\Businesses\Roles\Domain\Exceptions\BusinessRoleNotFoundException;
use Src\Shared\Domain\Contracts\BusinessAccessLock;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class EditRole
{
    public function __construct(
        private BusinessContext $business,
        private BusinessRoleRepository $roles,
        private StaffAccounts $accounts,
        private BusinessAccessLock $access,
        private TransactionRunner $transactions,
    ) {}

    public function execute(string $id, RoleFields $fields): BusinessRole
    {
        $businessId = $this->business->current();

        return $this->transactions->run(function () use ($businessId, $id, $fields): BusinessRole {
            $this->access->lock($businessId);
            $role = $this->roles->find($businessId, $id) ?? throw new BusinessRoleNotFoundException('roles.not_found');
            $updated = $role->edit($fields->name, $fields->abilities);
            $this->roles->save($updated);

            if ($role->abilities !== $updated->abilities) {
                foreach ($this->roles->assignedAccounts($role) as $userId) {
                    $this->accounts->revokeSessions($userId);
                }
            }

            return $updated;
        });
    }
}
