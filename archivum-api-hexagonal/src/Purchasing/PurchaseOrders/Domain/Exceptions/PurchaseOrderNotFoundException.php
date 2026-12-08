<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\NotFoundException;

final class PurchaseOrderNotFoundException extends NotFoundException
{
    public static function create(): self
    {
        return new self('purchasing.purchase_order.not_found');
    }
}
