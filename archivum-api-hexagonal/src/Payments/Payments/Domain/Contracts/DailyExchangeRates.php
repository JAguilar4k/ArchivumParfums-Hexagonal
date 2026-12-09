<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Domain\Contracts;

use Src\Payments\Payments\Domain\ValueObjects\DailyExchangeRate;

interface DailyExchangeRates
{
    public function latest(string $from, string $through): ?DailyExchangeRate;

    public function save(DailyExchangeRate $rate): void;
}
