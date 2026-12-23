<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\Entities;

use DateTimeImmutable;
use Src\Catalog\Reviews\Domain\ValueObjects\PerfumeId;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewOpinion;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewStats;
use Src\Catalog\Reviews\Domain\ValueObjects\SummaryOrigin;

/** The last summary of the reviews of one perfume, with their numbers at that moment. */
final readonly class ReviewSummary
{
    /** @param  ReviewOpinion|null  $opinion  What the AI read; the rules only have the numbers. */
    public function __construct(
        public PerfumeId $perfumeId,
        public ReviewStats $stats,
        public ?ReviewOpinion $opinion,
        public DateTimeImmutable $generatedAt,
    ) {}

    public function origin(): SummaryOrigin
    {
        return $this->opinion === null ? SummaryOrigin::Rules : SummaryOrigin::Ai;
    }
}
