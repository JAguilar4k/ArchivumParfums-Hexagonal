<?php

declare(strict_types=1);

namespace Tests\Support\Recommendations;

use Src\Scheduling\Appointments\Domain\Contracts\TestablePerfumes;

/** The perfumes a store can give to smell, fixed by the test. */
final readonly class FakeTestablePerfumes implements TestablePerfumes
{
    /** @param  list<string>  $testable */
    public function __construct(private array $testable) {}

    public function among(array $perfumeIds): array
    {
        return array_values(array_intersect($perfumeIds, $this->testable));
    }
}
