<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Application\UseCases;

use Src\Catalog\Reviews\Application\Contracts\PerfumeReviews;
use Src\Catalog\Reviews\Domain\Contracts\ReviewSummaryRepository;
use Src\Catalog\Reviews\Domain\Entities\ReviewSummary;
use Src\Catalog\Reviews\Domain\Exceptions\ReviewedPerfumeNotFoundException;
use Src\Catalog\Reviews\Domain\ValueObjects\PerfumeId;

final readonly class GetPerfumeReviewSummary
{
    public function __construct(private PerfumeReviews $reviews, private ReviewSummaryRepository $summaries) {}

    /**
     * The last summary of the reviews of a perfume of the store, or null while it has none.
     *
     * @throws ReviewedPerfumeNotFoundException
     */
    public function execute(string $perfumeId): ?ReviewSummary
    {
        $perfume = new PerfumeId($perfumeId);

        if (! $this->reviews->perfumeExists($perfume)) {
            throw new ReviewedPerfumeNotFoundException('catalog.perfume_not_found');
        }

        return $this->summaries->find($perfume);
    }
}
