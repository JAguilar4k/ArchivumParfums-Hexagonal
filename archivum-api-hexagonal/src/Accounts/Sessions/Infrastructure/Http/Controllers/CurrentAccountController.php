<?php

declare(strict_types=1);

namespace Src\Accounts\Sessions\Infrastructure\Http\Controllers;

use Illuminate\Http\Request;
use Src\Accounts\Sessions\Application\UseCases\GetCurrentAccount;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Sessions\Infrastructure\Http\Resources\SessionAccountResource;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;

final readonly class CurrentAccountController
{
    /** Answer the data and the role of the account that owns the token. */
    public function show(Request $request, GetCurrentAccount $getCurrentAccount): SessionAccountResource
    {
        /** @var UserModel $user */
        $user = $request->user();

        $claims = $user->currentAccessToken()->getAttribute('abilities');
        $abilities = is_array($claims)
            ? array_values(array_filter($claims, fn (mixed $key): bool => is_string($key) && Ability::tryFrom($key) !== null))
            : [];

        return new SessionAccountResource($getCurrentAccount->execute($user->id, $abilities));
    }
}
