<?php

declare(strict_types=1);

namespace Src\Catalog\Showcase\Application\UseCases;

use Src\Catalog\Showcase\Application\Contracts\ShowcaseReader;

final readonly class GetShowcaseNotes
{
    public function __construct(private ShowcaseReader $reader) {}

    /** @return list<string> */
    public function execute(): array
    {
        return $this->reader->notes();
    }
}
