<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure\Queue;

use Src\Catalog\Reviews\Application\Contracts\ReviewSummaryRefresh;
use Src\Catalog\Reviews\Domain\ValueObjects\PerfumeId;
use Src\Catalog\Reviews\Infrastructure\Jobs\SummarizePerfumeReviewsJob;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class QueuedReviewSummaryRefresh implements ReviewSummaryRefresh
{
    public function __construct(private BusinessContext $business) {}

    public function request(PerfumeId $perfumeId): void
    {
        SummarizePerfumeReviewsJob::dispatch($perfumeId->value, $this->business->current()->value)->afterCommit();
    }
}
