<?php

declare(strict_types=1);

namespace Src\Businesses\PublicProfile\Infrastructure\Http\Controllers;

use Src\Businesses\PublicProfile\Application\UseCases\GetPublicBusiness;
use Src\Businesses\PublicProfile\Infrastructure\Http\Resources\PublicBusiness;
use Src\Payments\Payments\Domain\Contracts\ExchangeRates;

final readonly class PublicBusinessController
{
    /** Show the public profile of the business that the slug of the address names. */
    public function show(GetPublicBusiness $getBusiness, ExchangeRates $exchangeRates): PublicBusiness
    {
        $business = $getBusiness->execute();
        $rate = $exchangeRates->current();

        return new PublicBusiness($business, $rate === null ? null : (float) $rate->value);
    }
}
