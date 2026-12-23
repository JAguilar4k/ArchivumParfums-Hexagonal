<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure\Persistence\Queries;

use Illuminate\Database\Eloquent\Builder;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeModel;
use Src\Catalog\Reviews\Application\Contracts\PerfumeReviews;
use Src\Catalog\Reviews\Domain\ValueObjects\PerfumeId;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewExcerpt;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewStats;
use Src\Catalog\Reviews\Infrastructure\Persistence\Models\ReviewModel;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class EloquentPerfumeReviews implements PerfumeReviews
{
    public function __construct(private BusinessContext $business) {}

    public function perfumeExists(PerfumeId $perfumeId): bool
    {
        return PerfumeModel::query()->where('business_id', $this->business->current()->value)->whereKey($perfumeId->value)->exists();
    }

    public function stats(PerfumeId $perfumeId): ReviewStats
    {
        $counts = [];

        foreach ($this->reviewsOf($perfumeId)->toBase()->select('rating')->selectRaw('count(*) AS reviews')->groupBy('rating')->get() as $row) {
            $counts[(int) $row->rating] = (int) $row->reviews;
        }

        return ReviewStats::fromCounts($counts);
    }

    public function latest(PerfumeId $perfumeId, int $limit): array
    {
        return array_values($this->reviewsOf($perfumeId)->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get(['rating', 'text'])
            ->map(fn (ReviewModel $review): ReviewExcerpt => new ReviewExcerpt($review->rating, $review->text))->all());
    }

    /** @return Builder<ReviewModel> */
    private function reviewsOf(PerfumeId $perfumeId): Builder
    {
        return ReviewModel::query()->where('business_id', $this->business->current()->value)->where('perfume_id', $perfumeId->value);
    }
}
