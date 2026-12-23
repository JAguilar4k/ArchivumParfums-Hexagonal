<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Application\Contracts;

use Src\Catalog\Reviews\Domain\ValueObjects\Visit;
use Src\Catalog\Reviews\Domain\ValueObjects\VisitKind;

/** The appointments and orders of the current business, as far as a review needs to know them. */
interface Visits
{
    public function find(VisitKind $kind, string $id): ?Visit;
}
