<?php

declare(strict_types=1);

namespace Src\Businesses\Members\Infrastructure\Persistence\Queries;

use Illuminate\Support\Facades\DB;
use Src\Businesses\Members\Application\Contracts\Memberships;
use Src\Businesses\Members\Application\DTOs\Membership;
use Src\Businesses\Members\Domain\ValueObjects\MemberRole;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\UserId;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;

final readonly class PostgresMemberships implements Memberships
{
    /** Receive the transaction that pins the business of a member. */
    public function __construct(private BusinessTransaction $transaction = new BusinessTransaction) {}

    /**
     * Ask fn_member_business, which reads members before any business is pinned: the policy of members only shows
     * the rows of the business of the transaction, and the business of a person is what this lookup finds.
     */
    public function of(UserId $userId): ?Membership
    {
        $row = DB::selectOne('select business_id, role from fn_member_business(?)', [$userId->value]);

        return $row === null ? null : new Membership($row->business_id, MemberRole::from($row->role));
    }

    /** Read the member with its business pinned, because the policy of members hides every row without one. */
    public function memberId(UserId $userId, BusinessId $businessId): ?string
    {
        $id = $this->transaction->run($businessId->value, fn (): mixed => DB::table('members')
            ->where('business_id', $businessId->value)
            ->where('user_id', $userId->value)
            ->where('is_active', true)
            ->value('id'));

        return is_string($id) ? $id : null;
    }
}
