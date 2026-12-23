<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Application\UseCases;

use DateTimeImmutable;
use Src\Catalog\Reviews\Application\Contracts\PerfumeReviews;
use Src\Catalog\Reviews\Domain\Contracts\ReviewSummarizer;
use Src\Catalog\Reviews\Domain\Contracts\ReviewSummaryRepository;
use Src\Catalog\Reviews\Domain\Entities\ReviewSummary;
use Src\Catalog\Reviews\Domain\Exceptions\SummarizerUnavailableException;
use Src\Catalog\Reviews\Domain\ValueObjects\PerfumeId;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewExcerpt;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewOpinion;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class SummarizePerfumeReviews
{
    /** With fewer reviews there is nothing to sum up: the owner reads the numbers. */
    public const int MIN_FOR_AI = 3;

    /** The most reviews the AI reads, the newest: they bound the cost of each summary. */
    public const int MAX_FOR_AI = 50;

    public function __construct(
        private PerfumeReviews $reviews,
        private ReviewSummarizer $summarizer,
        private ReviewSummaryRepository $summaries,
        private TransactionRunner $transaction,
    ) {}

    /**
     * Write again the summary of the reviews of a perfume. The AI answers outside any transaction; when it cannot, the
     * summary keeps only the numbers. A summary of reviews that changed meanwhile is discarded, because that change
     * asked for its own.
     */
    public function execute(string $perfumeId, DateTimeImmutable $now): void
    {
        $perfume = new PerfumeId($perfumeId);
        [$stats, $latest] = $this->transaction->run(fn (): array => [
            $this->reviews->stats($perfume),
            $this->reviews->latest($perfume, self::MAX_FOR_AI),
        ]);

        $opinion = $stats->count < self::MIN_FOR_AI ? null : $this->opinionOf($latest);

        $this->transaction->run(function () use ($perfume, $stats, $opinion, $now): void {
            if (! $this->reviews->stats($perfume)->equals($stats)) {
                return;
            }

            if ($stats->count === 0) {
                $this->summaries->delete($perfume);

                return;
            }

            $this->summaries->save(new ReviewSummary($perfume, $stats, $opinion, $now));
        });
    }

    /** @param  list<ReviewExcerpt>  $reviews */
    private function opinionOf(array $reviews): ?ReviewOpinion
    {
        try {
            return $this->summarizer->summarize($reviews);
        } catch (SummarizerUnavailableException) {
            // The adapter already left the cause in the log, without the reviews.
            return null;
        }
    }
}
