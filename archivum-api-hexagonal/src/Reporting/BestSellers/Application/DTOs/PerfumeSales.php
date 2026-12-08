<?php

declare(strict_types=1);

namespace Src\Reporting\BestSellers\Application\DTOs;

final readonly class PerfumeSales
{
    /** What a store sold of a perfume in a period: its bottles, its decants and the ml of those decants. */
    public function __construct(
        public string $perfumeId,
        public string $brand,
        public string $name,
        public int $bottles,
        public int $decants,
        public int $decantMl,
    ) {}
}
