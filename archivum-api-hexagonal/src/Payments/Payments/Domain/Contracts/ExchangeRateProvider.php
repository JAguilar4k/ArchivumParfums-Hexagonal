<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Domain\Contracts;

use Src\Payments\Payments\Domain\ValueObjects\DailyExchangeRate;

interface ExchangeRateProvider
{
    public function fetch(): ?DailyExchangeRate;
}
