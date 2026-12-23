<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Application\Contracts;

use Src\Catalog\Reviews\Domain\ValueObjects\PerfumeId;

interface ReviewSummaryRefresh
{
    /** Ask for a new summary of the reviews of that perfume, once the current change is saved. */
    public function request(PerfumeId $perfumeId): void;
}
