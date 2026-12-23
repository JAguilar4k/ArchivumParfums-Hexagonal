<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\ValueObjects;

/** How many reviews of each rating a perfume has. */
final readonly class ReviewStats
{
    public int $count;

    public float $average;

    /** @param  array<int, int>  $distribution  How many reviews each rating from 1 to 5 has. */
    private function __construct(public array $distribution)
    {
        $this->count = array_sum($distribution);
        $total = 0;

        foreach ($distribution as $rating => $reviews) {
            $total += $rating * $reviews;
        }

        $this->average = $this->count === 0 ? 0.0 : round($total / $this->count, 2);
    }

    /** @param  array<int, int>  $counts  How many reviews each rating has; a rating without reviews may be missing. */
    public static function fromCounts(array $counts): self
    {
        $distribution = [];

        foreach (range(Rating::MIN, Rating::MAX) as $rating) {
            $distribution[$rating] = $counts[$rating] ?? 0;
        }

        return new self($distribution);
    }

    public function equals(self $other): bool
    {
        return $this->distribution === $other->distribution;
    }
}
