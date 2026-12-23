<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Src\Catalog\Reviews\Application\Contracts\CustomerReviews;
use Src\Catalog\Reviews\Application\Contracts\PerfumeReviews;
use Src\Catalog\Reviews\Application\Contracts\ReviewSummaryRefresh;
use Src\Catalog\Reviews\Application\Contracts\Visits;
use Src\Catalog\Reviews\Application\UseCases\SummarizePerfumeReviews;
use Src\Catalog\Reviews\Domain\Contracts\ReviewRepository;
use Src\Catalog\Reviews\Domain\Contracts\ReviewSummarizer;
use Src\Catalog\Reviews\Domain\Contracts\ReviewSummaryRepository;
use Src\Catalog\Reviews\Infrastructure\Persistence\Queries\EloquentCustomerReviews;
use Src\Catalog\Reviews\Infrastructure\Persistence\Queries\EloquentPerfumeReviews;
use Src\Catalog\Reviews\Infrastructure\Persistence\Queries\PostgresVisits;
use Src\Catalog\Reviews\Infrastructure\Persistence\Repositories\EloquentReviewRepository;
use Src\Catalog\Reviews\Infrastructure\Persistence\Repositories\EloquentReviewSummaryRepository;
use Src\Catalog\Reviews\Infrastructure\Queue\QueuedReviewSummaryRefresh;
use Src\Payments\Payments\Infrastructure\Persistence\PaymentTransactionRunner;
use Src\Recommendations\Recommender\Domain\Services\PersonalDataMask;
use Src\Recommendations\Recommender\Infrastructure\Ai\LaravelAiReviewSummarizer;
use Src\Shared\Domain\Contracts\TransactionRunner;

final class ReviewsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        ReviewRepository::class => EloquentReviewRepository::class,
        Visits::class => PostgresVisits::class,
        CustomerReviews::class => EloquentCustomerReviews::class,
        PerfumeReviews::class => EloquentPerfumeReviews::class,
        ReviewSummaryRepository::class => EloquentReviewSummaryRepository::class,
        ReviewSummaryRefresh::class => QueuedReviewSummaryRefresh::class,
    ];

    /** Bind the AI that sums up the reviews, with the same limit as the recommender (R50). */
    public function register(): void
    {
        // Its job runs without a transaction while the AI answers, so each one of its own is pinned to the store.
        $this->app->when(SummarizePerfumeReviews::class)->needs(TransactionRunner::class)->give(PaymentTransactionRunner::class);
        $this->app->bind(ReviewSummarizer::class, fn (Application $app): LaravelAiReviewSummarizer => new LaravelAiReviewSummarizer(
            $app->make(PersonalDataMask::class),
            (int) config('archivum.ai_timeout_seconds'),
        ));
    }
}
