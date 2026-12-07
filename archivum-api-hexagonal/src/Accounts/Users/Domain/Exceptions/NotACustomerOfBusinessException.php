<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\InvalidValueException;

final class NotACustomerOfBusinessException extends InvalidValueException
{
    public static function create(): self
    {
        return new self('accounts.not_a_customer_of_business');
    }
}
