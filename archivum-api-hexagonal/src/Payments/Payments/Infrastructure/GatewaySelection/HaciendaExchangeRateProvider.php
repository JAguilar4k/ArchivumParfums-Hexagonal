<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\GatewaySelection;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Src\Payments\Payments\Domain\Contracts\ExchangeRateProvider;
use Src\Payments\Payments\Domain\ValueObjects\DailyExchangeRate;
use Src\Payments\Payments\Domain\ValueObjects\ExchangeRate;
use Src\Shared\Domain\Exceptions\InvalidValueException;

final class HaciendaExchangeRateProvider implements ExchangeRateProvider
{
    private const string URL = 'https://api.hacienda.go.cr/indicadores/tc/dolar';

    public function fetch(): ?DailyExchangeRate
    {
        try {
            $response = Http::acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(2)
                ->timeout(3)
                ->retry(2, 100, throw: false)
                ->get(self::URL);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $date = $response->json('venta.fecha');
        $sell = $response->json('venta.valor');
        $buy = $response->json('compra.valor');

        if (! is_string($date) || $date !== $response->json('compra.fecha') || ! is_numeric($sell) || ! is_numeric($buy)) {
            return null;
        }

        try {
            return new DailyExchangeRate($date, ExchangeRate::fromNumber((float) $sell), ExchangeRate::fromNumber((float) $buy), 'hacienda');
        } catch (InvalidValueException) {
            return null;
        }
    }
}
