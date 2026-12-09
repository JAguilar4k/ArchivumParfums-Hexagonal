<?php

declare(strict_types=1);

namespace Src\Businesses\Logo\Application\Contracts;

use Src\Shared\Domain\ValueObjects\BusinessId;

interface BusinessLogos
{
    /** Lock the business for a logo change and read its current path, or null when it has none. */
    public function pathForUpdate(BusinessId $business): ?string;

    /** Update or clear the path of the business logo. */
    public function save(BusinessId $business, ?string $path): void;
}
