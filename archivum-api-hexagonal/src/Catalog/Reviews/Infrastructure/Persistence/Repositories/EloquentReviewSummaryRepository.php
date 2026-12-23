<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure\Persistence\Repositories;

use Src\Catalog\Reviews\Domain\Contracts\ReviewSummaryRepository;
use Src\Catalog\Reviews\Domain\Entities\ReviewSummary;
use Src\Catalog\Reviews\Domain\ValueObjects\PerfumeId;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewOpinion;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewStats;
use Src\Catalog\Reviews\Domain\ValueObjects\Tone;
use Src\Catalog\Reviews\Infrastructure\Persistence\Models\ReviewSummaryModel;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class EloquentReviewSummaryRepository implements ReviewSummaryRepository
{
    public function __construct(private BusinessContext $business) {}

    public function find(PerfumeId $perfumeId): ?ReviewSummary
    {
        $model = ReviewSummaryModel::query()->where($this->key($perfumeId))->first();

        if ($model === null) {
            return null;
        }

        return new ReviewSummary(
            $perfumeId,
            ReviewStats::fromCounts($model->distribution),
            $model->tone === null ? null : new ReviewOpinion($model->pros, $model->cons, Tone::from($model->tone)),
            $model->generated_at,
        );
    }

    public function save(ReviewSummary $summary): void
    {
        ReviewSummaryModel::query()->updateOrCreate($this->key($summary->perfumeId), [
            'origin' => $summary->origin()->value,
            'pros' => $summary->opinion->pros ?? [],
            'cons' => $summary->opinion->cons ?? [],
            'tone' => $summary->opinion?->tone->value,
            'reviews_count' => $summary->stats->count,
            'average_rating' => $summary->stats->average,
            'distribution' => $summary->stats->distribution,
            'generated_at' => $summary->generatedAt,
        ]);
    }

    public function delete(PerfumeId $perfumeId): void
    {
        ReviewSummaryModel::query()->where($this->key($perfumeId))->delete();
    }

    /** @return array{business_id: string, perfume_id: string} */
    private function key(PerfumeId $perfumeId): array
    {
        return ['business_id' => $this->business->current()->value, 'perfume_id' => $perfumeId->value];
    }
}
