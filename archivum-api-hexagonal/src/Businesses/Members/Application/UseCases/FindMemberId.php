<?php

declare(strict_types=1);

namespace Src\Businesses\Members\Application\UseCases;

use Src\Businesses\Members\Application\Contracts\Memberships;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\UserId;

final readonly class FindMemberId
{
    /** Receive the port that reads the memberships of the accounts. */
    public function __construct(private Memberships $memberships) {}

    /** Identify the active person of the staff behind an account, or null when the account is not on that staff. */
    public function execute(string $userId, string $businessId): ?string
    {
        return $this->memberships->memberId(new UserId($userId), new BusinessId($businessId));
    }
}
