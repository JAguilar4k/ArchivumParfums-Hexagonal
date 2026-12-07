<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Domain\Exceptions;

use Src\Scheduling\Waitlist\Domain\ValueObjects\WaitlistEntryStatus;
use Src\Shared\Domain\Exceptions\DomainException;

final class InvalidWaitlistEntryTransitionException extends DomainException
{
    public static function from(WaitlistEntryStatus $current, WaitlistEntryStatus $target): self
    {
        return new self('scheduling.waitlist.invalid_transition', [
            'from' => $current->value,
            'to' => $target->value,
        ]);
    }
}
