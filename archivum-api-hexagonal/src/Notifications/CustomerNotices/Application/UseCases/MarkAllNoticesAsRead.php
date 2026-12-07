<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Application\UseCases;

use Src\Accounts\Users\Application\Contracts\CustomerBusinessScope;
use Src\Notifications\CustomerNotices\Application\Contracts\CustomerNotices;

final readonly class MarkAllNoticesAsRead
{
    public function __construct(private CustomerNotices $notices) {}

    public function execute(CustomerBusinessScope $scope, string $userId, string $readAt): void
    {
        $scope->eachBusiness(function () use ($userId, $readAt): void {
            $this->notices->markAllAsRead($userId, $readAt);
        });
    }
}
