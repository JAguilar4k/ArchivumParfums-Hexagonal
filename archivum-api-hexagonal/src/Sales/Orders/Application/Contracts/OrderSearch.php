<?php

declare(strict_types=1);

namespace Src\Sales\Orders\Application\Contracts;

use Src\Sales\Orders\Application\DTOs\OrderPage;
use Src\Sales\Orders\Domain\Entities\Order;
use Src\Sales\Orders\Domain\ValueObjects\OrderStatus;

interface OrderSearch
{
    /** @return list<Order> */
    public function all(?string $userId = null, ?OrderStatus $status = null): array;

    /** One page of the orders of the store, newest first, read from the database with its total. */
    public function page(?OrderStatus $status, int $page, int $perPage): OrderPage;
}
