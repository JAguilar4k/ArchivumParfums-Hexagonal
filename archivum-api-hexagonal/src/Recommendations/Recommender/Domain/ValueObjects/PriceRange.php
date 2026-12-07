<?php

declare(strict_types=1);

namespace Src\Recommendations\Recommender\Domain\ValueObjects;

final readonly class PriceRange
{
    /**
     * The prices a customer's text asks for, in whole colones. Either end is null when the text does not give it.
     */
    public function __construct(
        public ?int $min,
        public ?int $max,
    ) {}

    /** Whether the text gives no price at all. */
    public function isOpen(): bool
    {
        return $this->min === null && $this->max === null;
    }
}
