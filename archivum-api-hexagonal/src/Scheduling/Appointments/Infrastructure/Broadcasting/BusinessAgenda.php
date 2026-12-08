<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Broadcasting;

use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Businesses\Members\Application\UseCases\FindMemberByAccount;
use Src\Businesses\Members\Domain\ValueObjects\MemberRole;
use Src\Shared\Domain\Contracts\BusinessContext;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The private channel with every appointment of a store, for its owners (R47). */
final readonly class BusinessAgenda
{
    /** Receive the business of the session and the use case that finds the role of an account. */
    public function __construct(
        private BusinessContext $business,
        private FindMemberByAccount $findMember,
    ) {}

    /** Let in the owners of the store. The channel of another store is not found, so it never says that it exists. */
    public function join(UserModel $user, string $businessId): bool
    {
        if (strtolower($businessId) !== $this->business->current()->value) {
            throw new NotFoundHttpException;
        }

        return $this->findMember->execute($user->id)?->role === MemberRole::Owner;
    }
}
