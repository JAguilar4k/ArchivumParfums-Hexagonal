<?php

declare(strict_types=1);

namespace Src\Sales\Orders\Application\UseCases;

use Src\Sales\Orders\Application\Contracts\OrderSearch;
use Src\Sales\Orders\Application\DTOs\OrderPage;
use Src\Sales\Orders\Domain\ValueObjects\OrderStatus;

final readonly class ListBusinessOrders
{
    public function __construct(private OrderSearch $search) {}

    /** One page of the orders of the store, optionally of one state; only that page is read from the database. */
    public function execute(?string $status, int $page, int $perPage): OrderPage
    {
        return $this->search->page($status === null ? null : OrderStatus::fromSpanish($status), $page, $perPage);
    }
}
