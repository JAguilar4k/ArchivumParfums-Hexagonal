<?php

declare(strict_types=1);

namespace Src\Shared\Domain\Contracts;

use Src\Shared\Domain\ValueObjects\BusinessId;

interface BusinessAccessLock
{
    /** Serialize staff access changes with token issuance until the transaction ends. */
    public function lock(BusinessId $businessId, bool $shared = false): void;
}
