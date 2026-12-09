<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\UseCases;

use DateTimeImmutable;
use DateTimeZone;
use Src\Payments\Payments\Domain\Contracts\DailyExchangeRates;
use Src\Payments\Payments\Domain\Contracts\ExchangeRateProvider;
use Src\Payments\Payments\Domain\ValueObjects\DailyExchangeRate;

final readonly class RefreshExchangeRate
{
    public function __construct(private DailyExchangeRates $rates, private ExchangeRateProvider $provider) {}

    public function execute(DateTimeImmutable $now): bool
    {
        $local = $now->setTimezone(new DateTimeZone(DailyExchangeRate::TIMEZONE));
        $today = $local->format('Y-m-d');

        if ($this->rates->latest($today, $today) !== null) {
            return true;
        }

        $rate = $this->provider->fetch();
        // Before Hacienda publishes today's rate it answers the last one, which a payment may use for three days.
        $usable = [$today, $local->modify('-1 day')->format('Y-m-d'), $local->modify('-2 days')->format('Y-m-d')];
        if ($rate === null || ! in_array($rate->date, $usable, true)) {
            return false;
        }

        $this->rates->save($rate);

        return true;
    }
}
