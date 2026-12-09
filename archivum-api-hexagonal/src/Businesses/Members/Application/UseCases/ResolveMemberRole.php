<?php

declare(strict_types=1);

namespace Src\Businesses\Members\Application\UseCases;

use Src\Businesses\Members\Domain\ValueObjects\MemberRole;
use Src\Businesses\Roles\Domain\Contracts\BusinessRoleRepository;
use Src\Businesses\Roles\Domain\Entities\BusinessRole;
use Src\Businesses\Roles\Domain\Exceptions\BusinessRoleNotFoundException;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BusinessId;

final readonly class ResolveMemberRole
{
    public function __construct(private BusinessRoleRepository $roles) {}

    /** Resolve an assignment while the business access lock is held. */
    public function execute(BusinessId $businessId, MemberRole $role, ?string $roleId): ?BusinessRole
    {
        if ($role === MemberRole::Owner) {
            return null;
        }

        if ($roleId === null) {
            return $this->roles->findByName($businessId, BusinessRole::DEFAULT_NAME)
                ?? throw new InvalidValueException('roles.default_missing');
        }

        return $this->roles->find($businessId, $roleId)
            ?? throw new BusinessRoleNotFoundException('roles.not_found');
    }
}
