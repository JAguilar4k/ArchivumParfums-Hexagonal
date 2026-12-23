<?php

declare(strict_types=1);

namespace Src\Assistant\Mcp\Infrastructure\Tenancy;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Src\Businesses\Profile\Infrastructure\Persistence\Models\BusinessModel;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\BusinessId;

/** The store that owns the token of the request: nothing the assistant sends can name another one. */
final readonly class TokenBusinessContext implements BusinessContext
{
    /** Receive the request, already authenticated by the guard of the assistant. */
    public function __construct(private Request $request) {}

    /** Answer the store of the token; the token of a person has none. */
    public function current(): BusinessId
    {
        /** @var Authenticatable|null $business the guard of this route also accepts stores */
        $business = $this->request->user();

        return $business instanceof BusinessModel ? new BusinessId($business->id) : throw new AuthorizationException;
    }
}
