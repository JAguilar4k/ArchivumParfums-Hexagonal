<?php

declare(strict_types=1);

namespace Src\Catalog\Showcase\Application\DTOs;

final readonly class ShowcasePage
{
    /**
     * One page with the total that matched the filters and the unfiltered price ceiling of the store.
     *
     * @param  list<ShowcaseItem>  $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $perPage,
        public int $priceCeiling,
    ) {}
}
