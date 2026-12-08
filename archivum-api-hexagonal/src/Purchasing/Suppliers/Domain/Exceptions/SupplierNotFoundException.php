<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\NotFoundException;

final class SupplierNotFoundException extends NotFoundException
{
    public static function create(): self
    {
        return new self('purchasing.supplier.not_found');
    }
}
