<?php

declare(strict_types=1);

use Src\Payments\Payments\Application\UseCases\RefreshExchangeRate;
use Src\Payments\Payments\Domain\Contracts\DailyExchangeRates;
use Src\Payments\Payments\Domain\Contracts\ExchangeRateProvider;
use Src\Payments\Payments\Domain\ValueObjects\DailyExchangeRate;
use Src\Payments\Payments\Domain\ValueObjects\ExchangeRate;

final class StoredDailyExchangeRates implements DailyExchangeRates
{
    /** @var list<array{string, string}> */
    public array $lookups = [];

    public ?DailyExchangeRate $saved = null;

    public function __construct(private readonly ?DailyExchangeRate $stored = null) {}

    public function latest(string $from, string $through): ?DailyExchangeRate
    {
        $this->lookups[] = [$from, $through];

        return $this->stored;
    }

    public function save(DailyExchangeRate $rate): void
    {
        $this->saved = $rate;
    }
}

final class FixedExchangeRateProvider implements ExchangeRateProvider
{
    public int $calls = 0;

    public function __construct(private readonly ?DailyExchangeRate $quote) {}

    public function fetch(): ?DailyExchangeRate
    {
        $this->calls++;

        return $this->quote;
    }
}

it('fetches and saves the quote dated today in Costa Rica', function (): void {
    $quote = new DailyExchangeRate('2026-12-08', new ExchangeRate('445.79'), new ExchangeRate('440.36'), 'hacienda');
    $rates = new StoredDailyExchangeRates;
    $provider = new FixedExchangeRateProvider($quote);

    expect(new RefreshExchangeRate($rates, $provider)->execute(new DateTimeImmutable('2026-12-09T05:59:59Z')))->toBeTrue()
        ->and($rates->lookups)->toBe([['2026-12-08', '2026-12-08']])
        ->and($provider->calls)->toBe(1)
        ->and($rates->saved)->toBe($quote);
});

it('saves the quote of the day before while there is none for today', function (): void {
    $quote = new DailyExchangeRate('2026-12-07', new ExchangeRate('445.79'), new ExchangeRate('440.36'), 'hacienda');
    $rates = new StoredDailyExchangeRates;
    $provider = new FixedExchangeRateProvider($quote);

    expect(new RefreshExchangeRate($rates, $provider)->execute(new DateTimeImmutable('2026-12-08T06:00:00Z')))->toBeTrue()
        ->and($rates->saved)->toBe($quote);
});

it('skips the provider when a quote for today is already stored', function (): void {
    $quote = new DailyExchangeRate('2026-12-08', new ExchangeRate('445.79'), new ExchangeRate('440.36'), 'hacienda');
    $rates = new StoredDailyExchangeRates($quote);
    $provider = new FixedExchangeRateProvider(null);

    expect(new RefreshExchangeRate($rates, $provider)->execute(new DateTimeImmutable('2026-12-08T06:00:00Z')))->toBeTrue()
        ->and($provider->calls)->toBe(0)
        ->and($rates->saved)->toBeNull();
});

it('leaves stored quotes alone when the provider has no usable quote', function (?string $date): void {
    $rates = new StoredDailyExchangeRates;
    $quote = $date === null ? null : new DailyExchangeRate($date, new ExchangeRate('445.79'), new ExchangeRate('440.36'), 'hacienda');
    $provider = new FixedExchangeRateProvider($quote);

    expect(new RefreshExchangeRate($rates, $provider)->execute(new DateTimeImmutable('2026-12-08T06:00:00Z')))->toBeFalse()
        ->and($rates->saved)->toBeNull();
})->with(['unavailable' => [null], 'three days old' => ['2026-12-05'], 'not a date' => ['ayer'], 'future date' => ['2026-12-09']]);
