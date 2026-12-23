<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\Contracts;

use Src\Catalog\Reviews\Domain\Exceptions\SummarizerUnavailableException;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewExcerpt;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewOpinion;

/** The AI that reads the reviews of a perfume. */
interface ReviewSummarizer
{
    /**
     * @param  list<ReviewExcerpt>  $reviews
     *
     * @throws SummarizerUnavailableException
     */
    public function summarize(array $reviews): ReviewOpinion;
}
