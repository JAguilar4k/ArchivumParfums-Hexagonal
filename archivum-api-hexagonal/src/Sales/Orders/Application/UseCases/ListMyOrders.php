<?php

declare(strict_types=1);

namespace Src\Sales\Orders\Application\UseCases;

use Src\Accounts\Users\Application\Contracts\CustomerBusinessScope;
use Src\Sales\Orders\Application\Contracts\OrderSearch;
use Src\Sales\Orders\Application\DTOs\OrderPage;

final readonly class ListMyOrders
{
    public function __construct(private OrderSearch $search) {}

    public function execute(CustomerBusinessScope $scope, string $userId, int $page, int $perPage): OrderPage
    {
        return $this->search->customerPage($scope, $userId, $page, $perPage);
    }
}
