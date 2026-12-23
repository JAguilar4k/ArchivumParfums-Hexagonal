<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure\Http\Controllers;

use Src\Catalog\Reviews\Application\UseCases\GetPerfumeReviewSummary;
use Src\Catalog\Reviews\Infrastructure\Http\Resources\PanelReviewSummary;

final readonly class PanelReviewSummaryController
{
    /** Read the last summary of the reviews of a perfume of the store. */
    public function show(string $perfume, GetPerfumeReviewSummary $getSummary): PanelReviewSummary
    {
        return new PanelReviewSummary($getSummary->execute($perfume), strtolower($perfume));
    }
}
