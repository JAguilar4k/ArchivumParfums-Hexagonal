<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure\Persistence\Repositories;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Catalog\Reviews\Domain\Contracts\ReviewRepository;
use Src\Catalog\Reviews\Domain\Entities\Review;
use Src\Catalog\Reviews\Domain\Exceptions\ReviewConflictException;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewId;
use Src\Catalog\Reviews\Domain\ValueObjects\VisitKind;
use Src\Catalog\Reviews\Infrastructure\Persistence\Models\ReviewModel;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class EloquentReviewRepository implements ReviewRepository
{
    public function __construct(private BusinessContext $business) {}

    public function nextId(): ReviewId
    {
        return new ReviewId((string) Str::uuid7());
    }

    /** Insert the review inside a savepoint and translate a repeated one. */
    public function add(Review $review): void
    {
        try {
            DB::transaction(fn (): ReviewModel => ReviewModel::query()->create([
                'id' => $review->id->value,
                'business_id' => $this->business->current()->value,
                'customer_id' => $review->customerId->value,
                'perfume_id' => $review->perfumeId->value,
                'appointment_id' => $review->visitKind === VisitKind::Appointment ? $review->visitId : null,
                'order_id' => $review->visitKind === VisitKind::Order ? $review->visitId : null,
                'rating' => $review->rating->value,
                'text' => $review->text->value,
                'created_at' => $review->createdAt,
            ]));
        } catch (UniqueConstraintViolationException) {
            throw new ReviewConflictException('catalog.review.already_reviewed');
        }
    }
}
