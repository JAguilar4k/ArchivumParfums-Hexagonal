<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Application\DTOs;

final readonly class SupplierBalance
{
    /** @param int $incomingOrders Orders sent or paid that did not arrive yet. */
    public function __construct(public int $incomingOrders = 0, public int $paid = 0, public int $payable = 0) {}
}
