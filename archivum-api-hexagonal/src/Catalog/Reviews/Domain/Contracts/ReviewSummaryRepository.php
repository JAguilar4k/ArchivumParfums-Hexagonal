<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\Contracts;

use Src\Catalog\Reviews\Domain\Entities\ReviewSummary;
use Src\Catalog\Reviews\Domain\ValueObjects\PerfumeId;

interface ReviewSummaryRepository
{
    public function find(PerfumeId $perfumeId): ?ReviewSummary;

    /** Store the summary in place of the last one of that perfume. */
    public function save(ReviewSummary $summary): void;

    public function delete(PerfumeId $perfumeId): void;
}
