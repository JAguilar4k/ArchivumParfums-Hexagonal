<?php

declare(strict_types=1);

namespace Src\Sales\Orders\Application\Contracts;

use Src\Accounts\Users\Application\Contracts\CustomerBusinessScope;
use Src\Sales\Orders\Application\DTOs\OrderPage;
use Src\Sales\Orders\Domain\Entities\Order;
use Src\Sales\Orders\Domain\ValueObjects\OrderStatus;

interface OrderSearch
{
    /** One page of the account's orders across its businesses, newest first. */
    public function customerPage(CustomerBusinessScope $scope, string $userId, int $page, int $perPage): OrderPage;

    /** @return list<Order> All orders of the account in the current business, with their lines. */
    public function ofAccount(string $userId): array;

    /** One page of the orders of the store, newest first, read from the database with its total. */
    public function page(?OrderStatus $status, int $page, int $perPage): OrderPage;
}
