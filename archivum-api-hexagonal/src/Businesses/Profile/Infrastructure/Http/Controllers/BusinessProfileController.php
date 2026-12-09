<?php

declare(strict_types=1);

namespace Src\Businesses\Profile\Infrastructure\Http\Controllers;

use Src\Businesses\Profile\Application\UseCases\GetBusinessProfile;
use Src\Businesses\Profile\Application\UseCases\UpdateBusinessProfile;
use Src\Businesses\Profile\Infrastructure\Http\Requests\UpdateBusinessProfileRequest;
use Src\Businesses\Profile\Infrastructure\Http\Resources\BusinessProfileResource;
use Src\Payments\Payments\Infrastructure\GatewaySelection\BusinessExchangeRates;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class BusinessProfileController
{
    public function __construct(private BusinessExchangeRates $exchangeRates) {}

    /** Show the profile and the settings of the business of the session. */
    public function show(BusinessContext $businessContext, GetBusinessProfile $getProfile): BusinessProfileResource
    {
        $business = $getProfile->execute($businessContext->current()->value);

        return new BusinessProfileResource($business, $this->exchangeRates->effective($business));
    }

    /** Change the profile fields and settings sent for the business of the session. */
    public function update(
        UpdateBusinessProfileRequest $request,
        BusinessContext $businessContext,
        UpdateBusinessProfile $updateProfile,
    ): BusinessProfileResource {
        $business = $updateProfile->execute($request->toCommand($businessContext));

        return new BusinessProfileResource($business, $this->exchangeRates->effective($business));
    }
}
