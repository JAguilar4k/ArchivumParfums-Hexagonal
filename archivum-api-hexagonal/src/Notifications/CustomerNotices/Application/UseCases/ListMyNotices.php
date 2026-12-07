<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Application\UseCases;

use Src\Accounts\Users\Application\Contracts\CustomerBusinessScope;
use Src\Notifications\CustomerNotices\Application\Contracts\CustomerNotices;
use Src\Notifications\CustomerNotices\Application\DTOs\NoticePage;

final readonly class ListMyNotices
{
    public function __construct(private CustomerNotices $notices) {}

    public function execute(CustomerBusinessScope $scope, string $userId, bool $unreadOnly, int $page, int $perPage): NoticePage
    {
        return $this->notices->page($scope, $userId, $unreadOnly, $page, $perPage);
    }
}
