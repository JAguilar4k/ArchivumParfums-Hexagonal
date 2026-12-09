<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Broadcasting;

use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Shared\Domain\Contracts\BusinessContext;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The private channel with every appointment of a store (R47). */
final readonly class BusinessAgenda
{
    public function __construct(private BusinessContext $business) {}

    /** Check the business before granting access to its agenda. */
    public function join(UserModel $user, string $businessId): bool
    {
        if (strtolower($businessId) !== $this->business->current()->value) {
            throw new NotFoundHttpException;
        }

        return $user->tokenCan(Ability::AppointmentsViewAll->value);
    }
}
