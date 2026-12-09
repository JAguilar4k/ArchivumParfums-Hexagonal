<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\GatewaySelection;

use Src\Businesses\Profile\Domain\Contracts\BusinessRepository;
use Src\Businesses\Profile\Domain\Entities\Business;
use Src\Payments\Payments\Domain\Contracts\DailyExchangeRates;
use Src\Payments\Payments\Domain\Contracts\ExchangeRates;
use Src\Payments\Payments\Domain\ValueObjects\DailyExchangeRate;
use Src\Payments\Payments\Domain\ValueObjects\ExchangeRate;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Exceptions\InvalidValueException;

final readonly class BusinessExchangeRates implements ExchangeRates
{
    public function __construct(
        private BusinessRepository $businesses,
        private BusinessContext $business,
        private DailyExchangeRates $rates,
    ) {}

    public function current(): ?ExchangeRate
    {
        return $this->effective()['rate'] ?? null;
    }

    /** @return array{rate: ExchangeRate, date: string|null, source: string}|null */
    public function effective(?Business $business = null): ?array
    {
        $today = now(DailyExchangeRate::TIMEZONE)->toImmutable();
        $official = $this->rates->latest($today->subDays(2)->toDateString(), $today->toDateString());
        if ($official !== null) {
            return ['rate' => $official->sell, 'date' => $official->date, 'source' => $official->source];
        }

        $business ??= $this->businesses->find($this->business->current());
        $manual = $business?->settings->usdExchangeRate;
        if ($manual === null) {
            return null;
        }

        try {
            return ['rate' => new ExchangeRate(number_format($manual, 6, '.', '')), 'date' => null, 'source' => 'manual'];
        } catch (InvalidValueException) {
            return null;
        }
    }
}
