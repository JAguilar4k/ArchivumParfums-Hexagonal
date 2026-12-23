<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Businesses;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Src\Scheduling\Calendar\Application\Contracts\CalendarMembers;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\MemberId;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;

final readonly class BusinessesCalendarMembers implements CalendarMembers
{
    public function __construct(private BusinessContext $business, private BusinessTransaction $transaction) {}

    /** @throws AuthorizationException */
    public function attending(string $userId): MemberId
    {
        $businessId = $this->business->current()->value;
        $member = $this->transaction->run($businessId, fn (): mixed => DB::table('members')
            ->where('business_id', $businessId)
            ->where('user_id', $userId)
            ->where('attends_appointments', true)
            ->value('id'));

        return is_string($member) ? new MemberId($member) : throw new AuthorizationException;
    }
}
