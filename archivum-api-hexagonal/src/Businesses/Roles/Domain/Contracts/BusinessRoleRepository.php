<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Domain\Contracts;

use Src\Businesses\Roles\Domain\Entities\BusinessRole;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\UserId;

interface BusinessRoleRepository
{
    public function nextId(): string;

    /** @return list<BusinessRole> */
    public function all(BusinessId $businessId): array;

    public function find(BusinessId $businessId, string $id): ?BusinessRole;

    public function findByName(BusinessId $businessId, string $name): ?BusinessRole;

    public function save(BusinessRole $role): void;

    /** @return list<UserId> */
    public function assignedAccounts(BusinessRole $role): array;

    public function delete(BusinessRole $role): void;
}
