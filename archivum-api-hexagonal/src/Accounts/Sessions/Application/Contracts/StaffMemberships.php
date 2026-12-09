<?php

declare(strict_types=1);

namespace Src\Accounts\Sessions\Application\Contracts;

use Closure;
use Src\Accounts\Sessions\Application\DTOs\StaffMembership;
use Src\Shared\Domain\ValueObjects\UserId;

interface StaffMemberships
{
    /** Find the role and the business of an account on a staff; null means the account is a customer. */
    public function of(UserId $userId): ?StaffMembership;

    /**
     * Hold the access lock through issuance so a concurrent edit either revokes this token or precedes its claims.
     *
     * @template TResult
     *
     * @param  Closure(?StaffMembership): TResult  $issue
     * @return TResult
     */
    public function withLockedMembership(UserId $userId, Closure $issue): mixed;

    /** Identify the person of the staff of a business behind an account. */
    public function memberId(UserId $userId, string $businessId): ?string;
}
