<?php

declare(strict_types=1);

use Src\Catalog\Reviews\Domain\Entities\Review;
use Src\Catalog\Reviews\Domain\Exceptions\PerfumeNotInVisitException;
use Src\Catalog\Reviews\Domain\Exceptions\ReviewConflictException;
use Src\Catalog\Reviews\Domain\ValueObjects\CustomerId;
use Src\Catalog\Reviews\Domain\ValueObjects\PerfumeId;
use Src\Catalog\Reviews\Domain\ValueObjects\Rating;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewId;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewText;
use Src\Catalog\Reviews\Domain\ValueObjects\Visit;
use Src\Catalog\Reviews\Domain\ValueObjects\VisitKind;
use Src\Shared\Domain\Exceptions\InvalidValueException;

const REVIEWED_PERFUME = '0199a000-0000-7000-8000-000000000001';

const OTHER_PERFUME = '0199a000-0000-7000-8000-000000000002';

const REVIEW_ID = '0199a000-0000-7000-8000-000000000003';

function reviewOf(string $perfumeId, bool $isFinished = true, VisitKind $kind = VisitKind::Order): Review
{
    return Review::leave(
        new ReviewId(REVIEW_ID),
        new Visit($kind, REVIEW_ID, new CustomerId(REVIEW_ID), $isFinished, [REVIEWED_PERFUME]),
        new PerfumeId($perfumeId),
        new Rating(4),
        new ReviewText('  Fresco y duradero.  '),
        new DateTimeImmutable('2026-12-23T10:00:00-06:00'),
    );
}

it('reviews a perfume of a finished visit', function () {
    $review = reviewOf(REVIEWED_PERFUME);

    expect($review->rating->value)->toBe(4)
        ->and($review->text->value)->toBe('Fresco y duradero.')
        ->and($review->visitKind)->toBe(VisitKind::Order);
});

it('rejects a perfume that was not in the visit', function () {
    reviewOf(OTHER_PERFUME);
})->throws(PerfumeNotInVisitException::class);

it('waits for the visit to finish', function (VisitKind $kind) {
    reviewOf(REVIEWED_PERFUME, isFinished: false, kind: $kind);
})->with(VisitKind::cases())->throws(ReviewConflictException::class);

it('accepts the whole scale and nothing outside it', function () {
    expect(array_map(fn (int $value): int => new Rating($value)->value, range(1, 5)))->toBe([1, 2, 3, 4, 5])
        ->and(fn () => new Rating(0))->toThrow(InvalidValueException::class)
        ->and(fn () => new Rating(6))->toThrow(InvalidValueException::class);
});

it('rejects an empty or oversized text', function (string $text) {
    new ReviewText($text);
})->with(['empty' => '   ', 'oversized' => str_repeat('ñ', ReviewText::MAX_LENGTH + 1)])->throws(InvalidValueException::class);
