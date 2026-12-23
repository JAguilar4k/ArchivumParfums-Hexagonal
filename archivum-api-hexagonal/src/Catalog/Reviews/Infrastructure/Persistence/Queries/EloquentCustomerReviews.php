<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure\Persistence\Queries;

use Src\Catalog\Reviews\Application\Contracts\CustomerReviews;
use Src\Catalog\Reviews\Application\DTOs\ReviewView;
use Src\Catalog\Reviews\Infrastructure\Persistence\Models\ReviewModel;

final readonly class EloquentCustomerReviews implements CustomerReviews
{
    public function of(string $customerId): array
    {
        return array_values(ReviewModel::query()->where('customer_id', $customerId)
            ->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (ReviewModel $review): ReviewView => new ReviewView(
                $review->id, $review->perfume_id, $review->rating, $review->text, $review->created_at,
            ))->all());
    }
}
