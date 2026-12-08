<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Application\UseCases;

use Src\Accounts\Users\Domain\Exceptions\CustomerResourceNotFoundException;
use Src\Notifications\CustomerNotices\Application\Contracts\CustomerNotices;
use Src\Notifications\CustomerNotices\Application\DTOs\NoticeView;

final readonly class MarkNoticeAsRead
{
    public function __construct(private CustomerNotices $notices) {}

    public function execute(string $noticeId, string $userId, string $readAt): NoticeView
    {
        return $this->notices->markAsRead($noticeId, $userId, $readAt)
            ?? throw CustomerResourceNotFoundException::create();
    }
}
