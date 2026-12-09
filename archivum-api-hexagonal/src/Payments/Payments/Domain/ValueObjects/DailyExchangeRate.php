<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Domain\ValueObjects;

final readonly class DailyExchangeRate
{
    public const string TIMEZONE = 'America/Costa_Rica';

    public function __construct(
        public string $date,
        public ExchangeRate $sell,
        public ExchangeRate $buy,
        public string $source,
    ) {}
}
