<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\Contracts;

use Src\Catalog\Reviews\Domain\Entities\Review;
use Src\Catalog\Reviews\Domain\Exceptions\ReviewConflictException;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewId;

interface ReviewRepository
{
    public function nextId(): ReviewId;

    /**
     * Store a new review of the current business.
     *
     * @throws ReviewConflictException when that perfume already has a review in the same visit
     */
    public function add(Review $review): void;
}
