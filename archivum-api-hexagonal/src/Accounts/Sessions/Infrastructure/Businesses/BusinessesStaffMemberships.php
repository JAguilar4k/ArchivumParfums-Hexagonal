<?php

declare(strict_types=1);

namespace Src\Accounts\Sessions\Infrastructure\Businesses;

use Closure;
use Illuminate\Support\Facades\DB;
use Src\Accounts\Sessions\Application\Contracts\StaffMemberships;
use Src\Accounts\Sessions\Application\DTOs\StaffMembership;
use Src\Accounts\Sessions\Domain\Exceptions\InvalidCredentialsException;
use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;
use Src\Businesses\Members\Application\UseCases\FindMemberId;
use Src\Businesses\Members\Domain\ValueObjects\MemberRole;
use Src\Businesses\Profile\Application\UseCases\FindBusiness;
use Src\Businesses\Roles\Domain\Contracts\BusinessRoleRepository;
use Src\Shared\Domain\Contracts\BusinessAccessLock;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\UserId;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;

final readonly class BusinessesStaffMemberships implements StaffMemberships
{
    public function __construct(
        private FindBusiness $findBusiness,
        private FindMemberId $findMemberId,
        private BusinessRoleRepository $roles,
        private BusinessTransaction $transaction,
        private BusinessAccessLock $access,
    ) {}

    public function of(UserId $userId): ?StaffMembership
    {
        $businessId = $this->businessId($userId);

        return $businessId === null ? null : $this->transaction->run(
            $businessId->value,
            fn (): ?StaffMembership => $this->membership($userId, $businessId),
        );
    }

    public function withLockedMembership(UserId $userId, Closure $issue): mixed
    {
        $businessId = $this->businessId($userId);

        if ($businessId === null) {
            return $issue(null);
        }

        return $this->transaction->run($businessId->value, function () use ($businessId, $userId, $issue): mixed {
            $this->access->lock($businessId, shared: true);

            return $issue($this->membership($userId, $businessId) ?? throw InvalidCredentialsException::create());
        });
    }

    private function businessId(UserId $userId): ?BusinessId
    {
        $id = DB::scalar('select fn_member_business_for_session(?)', [$userId->value]);

        return is_string($id) ? new BusinessId($id) : null;
    }

    private function membership(UserId $userId, BusinessId $businessId): ?StaffMembership
    {
        $member = DB::table('members')->where('business_id', $businessId->value)
            ->where('user_id', $userId->value)->where('is_active', true)->first(['role', 'business_role_id']);
        $business = $member === null ? null : $this->findBusiness->execute($businessId->value);

        if ($member === null || $business === null) {
            return null;
        }

        $roleId = $member->business_role_id;
        $role = is_string($roleId) ? $this->roles->find($businessId, $roleId) : null;

        return new StaffMembership(
            $member->role === MemberRole::Owner->value ? AccountRole::Owner : AccountRole::Staff,
            $business->id->value,
            $business->name->value,
            $business->slug->value,
            $role?->name,
            $role->abilities ?? [],
        );
    }

    /** Ask Members for the person behind the account. */
    public function memberId(UserId $userId, string $businessId): ?string
    {
        return $this->findMemberId->execute($userId->value, $businessId);
    }
}
