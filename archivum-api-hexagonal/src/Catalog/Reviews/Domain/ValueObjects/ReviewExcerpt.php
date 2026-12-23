<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\ValueObjects;

/** All that a summary may know of a review: never who wrote it. */
final readonly class ReviewExcerpt
{
    public function __construct(public int $rating, public string $text) {}
}
