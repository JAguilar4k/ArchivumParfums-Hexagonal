<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\InvalidValueException;

final class PerfumesNotTestableException extends InvalidValueException
{
    /** @var list<int> */
    private array $positions = [];

    /** @param  list<int>  $positions  where each refused perfume comes in the choice of the customer */
    public static function at(array $positions): self
    {
        $exception = new self('scheduling.booking.perfume_not_testable');
        $exception->positions = $positions;

        return $exception;
    }

    /** @return list<int> */
    public function positions(): array
    {
        return $this->positions;
    }
}
