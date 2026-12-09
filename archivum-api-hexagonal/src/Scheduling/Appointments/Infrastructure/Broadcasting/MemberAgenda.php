<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Broadcasting;

use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Businesses\Members\Application\UseCases\FindMemberId;
use Src\Shared\Domain\Contracts\BusinessContext;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The private channel with the appointments that one person attends, for that person alone (R47). */
final readonly class MemberAgenda
{
    /** Receive the business of the session and the use case that finds the person behind an account. */
    public function __construct(
        private BusinessContext $business,
        private FindMemberId $findMemberId,
    ) {}

    /** Let in that person. The channel of anyone else is not found, so it never says that it exists. */
    public function join(UserModel $user, string $memberId): bool
    {
        if (strtolower($memberId) !== $this->findMemberId->execute($user->id, $this->business->current()->value)) {
            throw new NotFoundHttpException;
        }

        return $user->tokenCan(Ability::AppointmentsViewOwn->value) || $user->tokenCan(Ability::AppointmentsViewAll->value);
    }
}
