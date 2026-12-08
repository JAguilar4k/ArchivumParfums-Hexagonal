<?php

declare(strict_types=1);

namespace Src\Recommendations\Recommender\Domain\ValueObjects;

final readonly class CustomerPreferences
{
    /**
     * What the customer's text asks for (R48). What the text does not mention is null or an empty list. In what the
     * AI answers, the values are only what it read: SuggestionValidator discards a moment, a climate or a budget that
     * does not exist before the recommendation is used.
     *
     * @param  list<string>  $notes  The notes the text names.
     * @param  string|null  $timeOfDay  day, afternoon or night, as the catalog tags it.
     * @param  string|null  $climate  warm, temperate or cold, as the catalog tags it.
     * @param  int|null  $budget  The most the customer wants to pay, in whole colones.
     * @param  int|null  $minBudget  The least the customer wants to pay, when the text gives a range or a minimum.
     */
    public function __construct(
        public array $notes,
        public ?string $timeOfDay,
        public ?string $climate,
        public ?string $occasion,
        public ?int $budget,
        public ?int $minBudget = null,
    ) {}

    /** The same preferences with the prices given. */
    public function withPrices(PriceRange $prices): self
    {
        return new self($this->notes, $this->timeOfDay, $this->climate, $this->occasion, $prices->max, $prices->min);
    }
}
