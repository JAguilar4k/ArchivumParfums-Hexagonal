<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Application\DTOs;

use DateTimeImmutable;

final readonly class ReviewView
{
    public function __construct(
        public string $id,
        public string $perfumeId,
        public int $rating,
        public string $text,
        public DateTimeImmutable $createdAt,
    ) {}
}
