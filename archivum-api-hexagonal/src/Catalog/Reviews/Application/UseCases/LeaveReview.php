<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Application\UseCases;

use DateTimeImmutable;
use Src\Catalog\Reviews\Application\Contracts\ReviewSummaryRefresh;
use Src\Catalog\Reviews\Application\Contracts\Visits;
use Src\Catalog\Reviews\Application\DTOs\LeaveReviewCommand;
use Src\Catalog\Reviews\Application\DTOs\ReviewView;
use Src\Catalog\Reviews\Domain\Contracts\ReviewRepository;
use Src\Catalog\Reviews\Domain\Entities\Review;
use Src\Catalog\Reviews\Domain\Exceptions\PerfumeNotInVisitException;
use Src\Catalog\Reviews\Domain\Exceptions\ReviewConflictException;
use Src\Catalog\Reviews\Domain\Exceptions\VisitNotFoundException;
use Src\Catalog\Reviews\Domain\ValueObjects\PerfumeId;
use Src\Catalog\Reviews\Domain\ValueObjects\Rating;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewText;

final readonly class LeaveReview
{
    /** Receive the appointments and orders of the store, its reviews and what asks for a new summary of them. */
    public function __construct(private Visits $visits, private ReviewRepository $reviews, private ReviewSummaryRefresh $summary) {}

    /**
     * Leave the review of one perfume of an attended appointment or a delivered order, once per perfume. The route
     * already checked that the visit belongs to the customer of the session.
     *
     * @throws VisitNotFoundException
     * @throws ReviewConflictException
     * @throws PerfumeNotInVisitException
     */
    public function execute(LeaveReviewCommand $command): ReviewView
    {
        $visit = $this->visits->find($command->visitKind, $command->visitId)
            ?? throw new VisitNotFoundException('problems.no-encontrado.detail');

        $review = Review::leave(
            $this->reviews->nextId(),
            $visit,
            new PerfumeId($command->perfumeId),
            new Rating($command->rating),
            new ReviewText($command->text),
            new DateTimeImmutable,
        );
        $this->reviews->add($review);
        $this->summary->request($review->perfumeId);

        return new ReviewView($review->id->value, $review->perfumeId->value, $review->rating->value, $review->text->value, $review->createdAt);
    }
}
