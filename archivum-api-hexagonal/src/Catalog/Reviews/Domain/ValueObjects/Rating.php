<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\ValueObjects;

use Src\Shared\Domain\Exceptions\InvalidValueException;

final readonly class Rating
{
    public const int MIN = 1;

    public const int MAX = 5;

    /** Reject a rating outside the scale. */
    public function __construct(public int $value)
    {
        if ($value < self::MIN || $value > self::MAX) {
            throw new InvalidValueException('catalog.review.rating_invalid', ['min' => self::MIN, 'max' => self::MAX]);
        }
    }
}
