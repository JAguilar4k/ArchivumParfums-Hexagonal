<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\DomainException;

final class AccountInUseException extends DomainException
{
    /** Build the exception for an account with an order in progress or an appointment to come. */
    public static function create(): self
    {
        return new self('accounts.deletion_in_use');
    }
}
