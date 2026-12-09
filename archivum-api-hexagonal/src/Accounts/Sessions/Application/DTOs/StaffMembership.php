<?php

declare(strict_types=1);

namespace Src\Accounts\Sessions\Application\DTOs;

use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;

final readonly class StaffMembership
{
    /** @param list<string> $abilities */
    public function __construct(
        public AccountRole $role,
        public string $businessId,
        public string $businessName,
        public string $businessSlug,
        public ?string $roleName = null,
        public array $abilities = [],
    ) {}
}
