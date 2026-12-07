<?php

declare(strict_types=1);

namespace Src\Reporting\BestSellers\Application\UseCases;

use Src\Reporting\BestSellers\Application\Contracts\PerfumeSalesReader;
use Src\Reporting\BestSellers\Application\DTOs\PerfumeSales;

final readonly class GetBestSellers
{
    public const int DEFAULT_LIMIT = 10;

    public const int MAX_LIMIT = 50;

    /** Receive the reader, which only reaches the business of the session. */
    public function __construct(private PerfumeSalesReader $reader) {}

    /**
     * List the perfumes the business sold the most between two local days, by bottles or by decants.
     *
     * @return list<PerfumeSales>
     */
    public function execute(string $from, string $to, bool $byDecants = false, int $limit = self::DEFAULT_LIMIT): array
    {
        return $this->reader->between($from, $to, $byDecants, $limit);
    }
}
