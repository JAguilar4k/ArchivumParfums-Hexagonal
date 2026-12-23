<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\Entities;

use DateTimeImmutable;
use Src\Catalog\Reviews\Domain\Exceptions\PerfumeNotInVisitException;
use Src\Catalog\Reviews\Domain\Exceptions\ReviewConflictException;
use Src\Catalog\Reviews\Domain\ValueObjects\CustomerId;
use Src\Catalog\Reviews\Domain\ValueObjects\PerfumeId;
use Src\Catalog\Reviews\Domain\ValueObjects\Rating;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewId;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewText;
use Src\Catalog\Reviews\Domain\ValueObjects\Visit;
use Src\Catalog\Reviews\Domain\ValueObjects\VisitKind;

/** What a customer thinks of one perfume they tried in an appointment or received in an order. */
final readonly class Review
{
    private function __construct(
        public ReviewId $id,
        public CustomerId $customerId,
        public VisitKind $visitKind,
        public string $visitId,
        public PerfumeId $perfumeId,
        public Rating $rating,
        public ReviewText $text,
        public DateTimeImmutable $createdAt,
    ) {}

    /**
     * Review a perfume of a finished visit.
     *
     * @throws ReviewConflictException
     * @throws PerfumeNotInVisitException
     */
    public static function leave(ReviewId $id, Visit $visit, PerfumeId $perfumeId, Rating $rating, ReviewText $text, DateTimeImmutable $at): self
    {
        if (! $visit->isFinished) {
            throw new ReviewConflictException("catalog.review.{$visit->kind->value}_not_finished");
        }

        if (! in_array($perfumeId->value, $visit->perfumeIds, true)) {
            throw new PerfumeNotInVisitException("catalog.review.perfume_not_in_{$visit->kind->value}");
        }

        return new self($id, $visit->customerId, $visit->kind, $visit->id, $perfumeId, $rating, $text, $at);
    }
}
