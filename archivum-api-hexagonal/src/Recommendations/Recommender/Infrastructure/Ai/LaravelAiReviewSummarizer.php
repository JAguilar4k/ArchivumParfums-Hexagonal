<?php

declare(strict_types=1);

namespace Src\Recommendations\Recommender\Infrastructure\Ai;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Src\Catalog\Reviews\Domain\Contracts\ReviewSummarizer;
use Src\Catalog\Reviews\Domain\Exceptions\SummarizerUnavailableException;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewExcerpt;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewOpinion;
use Src\Catalog\Reviews\Domain\ValueObjects\Tone;
use Src\Recommendations\Recommender\Domain\Services\PersonalDataMask;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Throwable;

final readonly class LaravelAiReviewSummarizer implements ReviewSummarizer
{
    /** Receive the mask of contact data and the seconds it waits for the provider, fixed in config/archivum.php (R50). */
    public function __construct(private PersonalDataMask $mask, private int $timeoutSeconds) {}

    public function summarize(array $reviews): ReviewOpinion
    {
        $startedAt = Carbon::now();

        try {
            return $this->ask($reviews, $startedAt);
        } catch (SummarizerUnavailableException $exception) {
            // The log keeps the cause and the duration of the failure, never a review (R51).
            Log::warning('The AI review summarizer is unavailable.', [
                'cause' => $exception->translationKey(),
                'duration_ms' => (int) round($startedAt->diffInMilliseconds(Carbon::now())),
            ]);

            throw $exception;
        }
    }

    /** @param  list<ReviewExcerpt>  $reviews */
    private function ask(array $reviews, Carbon $startedAt): ReviewOpinion
    {
        $message = json_encode(array_map(fn (ReviewExcerpt $review): array => [
            'rating' => $review->rating,
            'text' => $this->mask->apply($review->text),
        ], $reviews), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $response = (new ReviewSummaryAgent)->prompt($message, timeout: $this->timeoutSeconds);
        } catch (Throwable) {
            // No exception of the SDK or of the HTTP client leaves the adapter (R50).
            throw new SummarizerUnavailableException($this->ranOutOfTime($startedAt) ? 'recommendations.ai_timed_out' : 'recommendations.ai_failed');
        }

        // laravel/ai repeats some requests by itself, so an answer can still arrive after the limit.
        if ($this->ranOutOfTime($startedAt)) {
            throw new SummarizerUnavailableException('recommendations.ai_timed_out');
        }

        Log::info('The AI review summarizer answered.', [
            'input_tokens' => $response->usage->inputTokens,
            'output_tokens' => $response->usage->outputTokens,
            'total_tokens' => $response->usage->inputTokens + $response->usage->outputTokens,
            'duration_ms' => (int) round($startedAt->diffInMilliseconds(Carbon::now())),
        ]);

        $answer = $response->toArray();

        try {
            return new ReviewOpinion(
                $this->phrases($answer['pros'] ?? null),
                $this->phrases($answer['cons'] ?? null),
                Tone::tryFrom(is_string($answer['tone'] ?? null) ? $answer['tone'] : '') ?? throw $this->invalid(),
            );
        } catch (InvalidValueException) {
            throw $this->invalid();
        }
    }

    /** @return list<string> */
    private function phrases(mixed $phrases): array
    {
        if (! is_array($phrases)) {
            throw $this->invalid();
        }

        $texts = [];

        foreach ($phrases as $phrase) {
            $texts[] = is_string($phrase) ? $phrase : throw $this->invalid();
        }

        return $texts;
    }

    private function invalid(): SummarizerUnavailableException
    {
        return new SummarizerUnavailableException('recommendations.ai_invalid_output');
    }

    private function ranOutOfTime(Carbon $startedAt): bool
    {
        return $startedAt->diffInSeconds(Carbon::now()) > $this->timeoutSeconds;
    }
}
