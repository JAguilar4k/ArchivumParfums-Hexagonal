<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Application\DTOs;

use Src\Catalog\Reviews\Domain\ValueObjects\VisitKind;

final readonly class LeaveReviewCommand
{
    public function __construct(
        public VisitKind $visitKind,
        public string $visitId,
        public string $perfumeId,
        public int $rating,
        public string $text,
    ) {}
}
