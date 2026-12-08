<?php

declare(strict_types=1);

namespace Src\Recommendations\Recommender\Application\UseCases;

use Src\Recommendations\Recommender\Application\Contracts\DiscardedSuggestions;
use Src\Recommendations\Recommender\Application\Contracts\RecommendableCatalog;
use Src\Recommendations\Recommender\Application\DTOs\RecommendationResult;
use Src\Recommendations\Recommender\Application\DTOs\RecommendedPerfume;
use Src\Recommendations\Recommender\Application\DTOs\RecommendedVariant;
use Src\Recommendations\Recommender\Domain\Contracts\AiRecommender;
use Src\Recommendations\Recommender\Domain\Exceptions\AiUnavailableException;
use Src\Recommendations\Recommender\Domain\Services\PersonalDataMask;
use Src\Recommendations\Recommender\Domain\Services\RecommendationTextFilter;
use Src\Recommendations\Recommender\Domain\Services\RuleBasedRecommender;
use Src\Recommendations\Recommender\Domain\Services\SuggestionValidator;
use Src\Recommendations\Recommender\Domain\ValueObjects\CatalogPerfume;
use Src\Recommendations\Recommender\Domain\ValueObjects\CatalogVariant;
use Src\Recommendations\Recommender\Domain\ValueObjects\Recommendation;
use Src\Recommendations\Recommender\Domain\ValueObjects\SuggestedPerfume;
use Src\Scheduling\Appointments\Domain\Contracts\TestablePerfumes;
use Src\Shared\Domain\Contracts\FileStorage;

final readonly class RecommendPerfumes
{
    /**
     * The most perfumes of the showcase the AI reads on each request. About 50 perfumes are some 6 000 tokens of
     * catalog; the pilot showcase whole, about 2 500 perfumes, was some 280 000 (self-audit of December 2026).
     */
    public const int MAX_AI_CATALOG = 50;

    /**
     * Receive the showcase of the store, the text filters, the AI, the check of what it answers with the
     * record of what it discards, the recommender without AI and the perfumes that can be tried in an appointment.
     */
    public function __construct(
        private RecommendableCatalog $catalog,
        private PersonalDataMask $mask,
        private RecommendationTextFilter $textFilter,
        private AiRecommender $ai,
        private SuggestionValidator $validator,
        private DiscardedSuggestions $discarded,
        private RuleBasedRecommender $rules,
        private TestablePerfumes $testablePerfumes,
        private FileStorage $storage,
    ) {}

    /**
     * Recommend up to five perfumes of the showcase of the store of the address for what the customer describes (R48).
     * Only the text, without the emails and phones it may carry, and the catalog reach the AI (R51): this use case does
     * not even know who asks. The AI reads only the perfumes that share the most with the text, at most
     * MAX_AI_CATALOG. What the AI suggests is checked against the catalog it read (R49), and when the AI fails, runs
     * out of time or nothing it suggests is valid, the rules recommender answers instead (R50). Brand, name and prices
     * always come from the catalog.
     */
    public function execute(string $text): RecommendationResult
    {
        $text = $this->mask->apply($text);
        $this->textFilter->validate($text);
        $catalog = $this->catalog->perfumes();
        $recommendation = $this->recommendation($text, $catalog);

        $byId = [];
        foreach ($catalog as $perfume) {
            $byId[$perfume->id] = $perfume;
        }

        $testable = $this->testablePerfumes->among(array_map(
            fn (SuggestedPerfume $suggested): string => $suggested->perfumeId,
            $recommendation->perfumes,
        ));

        $perfumes = [];
        foreach ($recommendation->perfumes as $suggested) {
            // Both recommenders suggest only perfumes of this catalog, so every identifier is found.
            $perfume = $byId[$suggested->perfumeId];
            $perfumes[] = new RecommendedPerfume(
                $perfume->id,
                $perfume->brand,
                $perfume->name,
                $suggested->reason,
                array_map(fn (CatalogVariant $variant): RecommendedVariant => new RecommendedVariant($variant->ml, $variant->price), $perfume->variants),
                in_array($perfume->id, $testable, true),
                $perfume->family,
                $perfume->photoPath === null ? null : $this->storage->url($perfume->photoPath),
                $perfume->photoPath === null ? [] : $this->storage->imageVariants($perfume->photoPath),
            );
        }

        $preferences = $recommendation->preferences;

        return new RecommendationResult(
            $recommendation->origin->value,
            $preferences->notes,
            $preferences->timeOfDay,
            $preferences->climate,
            $preferences->occasion,
            $preferences->budget,
            $perfumes,
            $preferences->minBudget,
        );
    }

    /**
     * What the AI suggests once validated, or what the rules recommend when it cannot answer. A store whose showcase is
     * empty has nothing to recommend, so the provider is not asked.
     *
     * @param  list<CatalogPerfume>  $catalog
     */
    private function recommendation(string $text, array $catalog): Recommendation
    {
        if ($catalog === []) {
            return $this->rules->recommend($text, $catalog);
        }

        $evoked = $this->evokedNotes($text, $catalog);
        $shortlist = $this->rules->shortlist($text, $catalog, self::MAX_AI_CATALOG, $evoked);

        try {
            $suggestion = $this->ai->recommend($text, $shortlist);
            $prices = $this->rules->prices($text);

            // The prices written in figures are read by the rules, so the AI cannot lose one end of a range.
            if (! $prices->isOpen()) {
                $suggestion = new Recommendation($suggestion->origin, $suggestion->preferences->withPrices($prices), $suggestion->perfumes);
            }

            $validation = $this->validator->validate($suggestion, $shortlist);

            if ($validation->discarded !== []) {
                $this->discarded->record($validation->discarded);
            }

            if ($validation->passed()) {
                return $validation->recommendation;
            }
        } catch (AiUnavailableException) {
            // The adapter already left the cause and the duration in the log, without the text (#120).
        }

        return $this->rules->recommend($text, $catalog, $evoked);
    }

    /**
     * The notes the AI finds in what the customer describes, which help to choose the perfumes of a large showcase that
     * it reads next. Without them, a memory such as "las mañanas en casa de mi abuela" would leave only the first
     * perfumes of the showcase. A showcase that fits whole needs none.
     *
     * @param  list<CatalogPerfume>  $catalog
     * @return list<string>
     */
    private function evokedNotes(string $text, array $catalog): array
    {
        if (count($catalog) <= self::MAX_AI_CATALOG) {
            return [];
        }

        try {
            return $this->ai->notesFor($text);
        } catch (AiUnavailableException) {
            return [];
        }
    }
}
