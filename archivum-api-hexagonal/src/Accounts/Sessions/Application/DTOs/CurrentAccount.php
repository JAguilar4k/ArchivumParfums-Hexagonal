<?php

declare(strict_types=1);

namespace Src\Accounts\Sessions\Application\DTOs;

use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;

final readonly class CurrentAccount
{
    /** @param list<string> $abilities */
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public AccountRole $role,
        public ?StaffMembership $membership,
        public ?string $memberId = null,
        public array $abilities = [],
    ) {}
}
