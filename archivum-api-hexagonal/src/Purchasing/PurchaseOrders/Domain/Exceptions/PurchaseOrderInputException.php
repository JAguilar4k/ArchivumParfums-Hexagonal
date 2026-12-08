<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\InvalidValueException;

final class PurchaseOrderInputException extends InvalidValueException
{
    /** @param array<string, string> $errors Fields and their translation keys. */
    public static function fields(array $errors): self
    {
        return new self('purchasing.purchase_order.invalid_input', $errors);
    }
}
