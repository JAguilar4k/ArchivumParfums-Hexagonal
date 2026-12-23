<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Application\Contracts;

use Src\Catalog\Reviews\Domain\ValueObjects\PerfumeId;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewExcerpt;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewStats;

/** The perfumes of the current business and their reviews, without who wrote them. */
interface PerfumeReviews
{
    public function perfumeExists(PerfumeId $perfumeId): bool;

    public function stats(PerfumeId $perfumeId): ReviewStats;

    /** @return list<ReviewExcerpt> The newest first. */
    public function latest(PerfumeId $perfumeId, int $limit): array;
}
