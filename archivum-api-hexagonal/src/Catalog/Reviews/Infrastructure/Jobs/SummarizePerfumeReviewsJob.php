<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Src\Catalog\Reviews\Application\UseCases\SummarizePerfumeReviews;
use Src\Shared\Infrastructure\Queue\IdempotentJob;
use Src\Shared\Infrastructure\Queue\ScopeJobToBusiness;

/** Unique only until it starts, so a review that arrives while it runs asks for another summary. */
final class SummarizePerfumeReviewsJob extends IdempotentJob implements ShouldBeUniqueUntilProcessing
{
    public function __construct(
        public readonly string $perfumeId,
        public readonly string $businessId,
    ) {}

    public function uniqueId(): string
    {
        return $this->perfumeId;
    }

    /** @return list<ScopeJobToBusiness> */
    public function middleware(): array
    {
        return [new ScopeJobToBusiness($this->businessId, ScopeJobToBusiness::CONTEXT)];
    }

    public function handle(SummarizePerfumeReviews $summarize): void
    {
        $summarize->execute($this->perfumeId, now()->toDateTimeImmutable());
    }
}
