<?php

declare(strict_types=1);

namespace Src\Recommendations\Recommender\Infrastructure\Ai;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Src\Recommendations\Recommender\Domain\Contracts\AiRecommender;
use Src\Recommendations\Recommender\Domain\Exceptions\AiUnavailableException;
use Src\Recommendations\Recommender\Domain\Exceptions\InvalidRecommendationTextException;
use Src\Recommendations\Recommender\Domain\ValueObjects\CatalogPerfume;
use Src\Recommendations\Recommender\Domain\ValueObjects\CustomerPreferences;
use Src\Recommendations\Recommender\Domain\ValueObjects\Recommendation;
use Src\Recommendations\Recommender\Domain\ValueObjects\RecommendationOrigin;
use Src\Recommendations\Recommender\Domain\ValueObjects\SuggestedPerfume;
use Throwable;

/**
 * The AI recommender through laravel/ai, the anticorruption layer between the SDK and the domain (ADR 0008, ADR
 * 0012). The provider and the model come from config/ai.php; no type, exception or field name of the SDK or of the
 * provider leaves this class.
 */
final class LaravelAiRecommender implements AiRecommender
{
    /** The most seconds the notes of a description wait for the provider, out of the limit of the whole recommendation. */
    private const int NOTES_TIMEOUT_SECONDS = 4;

    /** When the notes of the description were asked for: the limit of the recommendation counts from then. */
    private ?Carbon $notesAskedAt = null;

    /** Receive the seconds the recommendation waits for the provider, fixed in config/archivum.php (R50). */
    public function __construct(private readonly int $timeoutSeconds) {}

    public function notesFor(string $text): array
    {
        $this->notesAskedAt = Carbon::now();

        try {
            $answer = (new NotesAgent)->prompt($text, timeout: min(self::NOTES_TIMEOUT_SECONDS, $this->timeoutSeconds))->toArray();
        } catch (Throwable) {
            throw new AiUnavailableException('recommendations.ai_failed');
        }

        return array_slice($this->notes($answer['notes'] ?? null), 0, NotesAgent::MAX_NOTES);
    }

    public function recommend(string $text, array $catalog): Recommendation
    {
        $startedAt = $this->notesAskedAt ?? Carbon::now();
        $this->notesAskedAt = null;

        try {
            return $this->ask($text, $catalog, $startedAt);
        } catch (AiUnavailableException $exception) {
            // The log keeps the cause and the duration of the failure, never the customer's text (R51).
            Log::warning('The AI recommender is unavailable.', [
                'cause' => $exception->translationKey(),
                'duration_ms' => (int) round($startedAt->diffInMilliseconds(Carbon::now())),
            ]);

            throw $exception;
        }
    }

    /**
     * Prompt the agent and translate its answer to the domain.
     *
     * @param  list<CatalogPerfume>  $catalog
     */
    private function ask(string $text, array $catalog, Carbon $startedAt): Recommendation
    {
        try {
            $remainingSeconds = max(1, $this->timeoutSeconds - (int) floor($startedAt->diffInSeconds(Carbon::now())));
            $response = (new RecommendationAgent($catalog))->prompt($text, timeout: $remainingSeconds);
        } catch (Throwable) {
            // No exception of the SDK or of the HTTP client leaves the adapter: the AI never brings the application down (R50).
            throw new AiUnavailableException($this->ranOutOfTime($startedAt) ? 'recommendations.ai_timed_out' : 'recommendations.ai_failed');
        }

        // laravel/ai repeats once a request the provider answers with 429 or 5xx and a short Retry-After, so an answer
        // can still arrive after the limit. It is discarded like any other late answer.
        if ($this->ranOutOfTime($startedAt)) {
            throw new AiUnavailableException('recommendations.ai_timed_out');
        }

        // Record the provider token usage and duration for cost visibility, never the customer's text (R51, #362).
        Log::info('The AI recommender answered.', [
            'input_tokens' => $response->usage->inputTokens,
            'output_tokens' => $response->usage->outputTokens,
            'total_tokens' => $response->usage->inputTokens + $response->usage->outputTokens,
            'duration_ms' => (int) round($startedAt->diffInMilliseconds(Carbon::now())),
        ]);

        return $this->recommendation($response->toArray());
    }

    /** Whether the limit of the recommendation passed since the request started. */
    private function ranOutOfTime(Carbon $startedAt): bool
    {
        return $startedAt->diffInSeconds(Carbon::now()) > $this->timeoutSeconds;
    }

    /**
     * Translate the answer to the domain, when it has the shape and the types of the schema: an object with the
     * topic decision, preferences and a list of at most five perfumes.
     * The values themselves, such as an identifier that is not in the catalog, are checked by SuggestionValidator.
     *
     * @param  array<mixed>  $answer
     */
    private function recommendation(array $answer): Recommendation
    {
        $offTopic = $answer['off_topic'] ?? null;

        if (! is_bool($offTopic)) {
            throw new AiUnavailableException('recommendations.ai_invalid_output');
        }

        if ($offTopic) {
            throw new InvalidRecommendationTextException('recommendations.off_topic');
        }

        $preferences = $answer['preferences'] ?? null;
        $perfumes = $answer['perfumes'] ?? null;

        if (! is_array($preferences) || ! is_array($perfumes) || ! array_is_list($perfumes) || count($perfumes) > Recommendation::MAX_PERFUMES) {
            throw new AiUnavailableException('recommendations.ai_invalid_output');
        }

        return new Recommendation(
            RecommendationOrigin::Ai,
            $this->preferences($preferences),
            array_map($this->perfume(...), $perfumes),
        );
    }

    /** @param  array<mixed>  $preferences */
    private function preferences(array $preferences): CustomerPreferences
    {
        $budget = $preferences['budget'] ?? null;

        if ($budget !== null && ! is_int($budget)) {
            throw new AiUnavailableException('recommendations.ai_invalid_output');
        }

        return new CustomerPreferences(
            $this->notes($preferences['notes'] ?? null),
            $this->optionalText($preferences, 'time_of_day'),
            $this->optionalText($preferences, 'climate'),
            $this->optionalText($preferences, 'occasion'),
            $budget,
        );
    }

    /**
     * The notes, a list of texts the schema requires even when it is empty.
     *
     * @return list<string>
     */
    private function notes(mixed $notes): array
    {
        if (! is_array($notes) || ! array_is_list($notes)) {
            throw new AiUnavailableException('recommendations.ai_invalid_output');
        }

        $names = [];

        foreach ($notes as $note) {
            if (! is_string($note)) {
                throw new AiUnavailableException('recommendations.ai_invalid_output');
            }

            $names[] = $note;
        }

        return $names;
    }

    private function perfume(mixed $perfume): SuggestedPerfume
    {
        if (! is_array($perfume) || ! is_string($perfume['id'] ?? null) || ! is_string($perfume['reason'] ?? null)) {
            throw new AiUnavailableException('recommendations.ai_invalid_output');
        }

        return new SuggestedPerfume($perfume['id'], $perfume['reason']);
    }

    /**
     * A text the schema lets the provider leave out: null when it is absent or null, the text when it is one.
     *
     * @param  array<mixed>  $object
     */
    private function optionalText(array $object, string $key): ?string
    {
        $value = $object[$key] ?? null;

        if ($value !== null && ! is_string($value)) {
            throw new AiUnavailableException('recommendations.ai_invalid_output');
        }

        return $value;
    }
}
