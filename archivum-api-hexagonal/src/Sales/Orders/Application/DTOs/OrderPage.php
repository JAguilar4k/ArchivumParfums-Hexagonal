<?php

declare(strict_types=1);

namespace Src\Sales\Orders\Application\DTOs;

use Src\Sales\Orders\Domain\Entities\Order;

final readonly class OrderPage
{
    /** @param list<Order> $items */
    public function __construct(public array $items, public int $total, public int $page, public int $perPage) {}
}
