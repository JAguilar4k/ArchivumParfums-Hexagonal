<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\Persistence\Repositories;

use Illuminate\Support\Facades\DB;
use Src\Payments\Payments\Domain\Contracts\DailyExchangeRates;
use Src\Payments\Payments\Domain\ValueObjects\DailyExchangeRate;
use Src\Payments\Payments\Domain\ValueObjects\ExchangeRate;

final class PostgresDailyExchangeRates implements DailyExchangeRates
{
    public function latest(string $from, string $through): ?DailyExchangeRate
    {
        $row = DB::table('daily_exchange_rates')
            ->whereBetween('date', [$from, $through])
            ->orderByDesc('date')
            ->first();

        return $row === null ? null : new DailyExchangeRate(
            (string) $row->date,
            new ExchangeRate((string) $row->sell),
            new ExchangeRate((string) $row->buy),
            (string) $row->source,
        );
    }

    public function save(DailyExchangeRate $rate): void
    {
        DB::table('daily_exchange_rates')->insertOrIgnore([
            'date' => $rate->date,
            'sell' => $rate->sell->value,
            'buy' => $rate->buy->value,
            'source' => $rate->source,
        ]);
    }
}
