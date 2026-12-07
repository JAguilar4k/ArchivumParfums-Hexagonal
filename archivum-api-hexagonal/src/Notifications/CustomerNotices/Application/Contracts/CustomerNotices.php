<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Application\Contracts;

use Src\Accounts\Users\Application\Contracts\CustomerBusinessScope;
use Src\Notifications\CustomerNotices\Application\DTOs\NoticePage;
use Src\Notifications\CustomerNotices\Application\DTOs\NoticeView;

interface CustomerNotices
{
    public function page(CustomerBusinessScope $scope, string $userId, bool $unreadOnly, int $page, int $perPage): NoticePage;

    public function markAsRead(string $noticeId, string $userId, string $readAt): ?NoticeView;

    public function markAllAsRead(string $userId, string $readAt): void;
}
