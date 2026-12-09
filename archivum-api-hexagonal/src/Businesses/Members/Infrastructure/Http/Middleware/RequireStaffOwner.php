<?php

declare(strict_types=1);

namespace Src\Businesses\Members\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Src\Businesses\Members\Application\UseCases\FindMemberByAccount;
use Src\Businesses\Members\Domain\ValueObjects\MemberRole;
use Src\Shared\Domain\Contracts\BusinessAccessLock;
use Src\Shared\Domain\Contracts\BusinessContext;
use Symfony\Component\HttpFoundation\Response;

final readonly class RequireStaffOwner
{
    public function __construct(
        private BusinessAccessLock $access,
        private FindMemberByAccount $members,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $businessId = app(BusinessContext::class)->current();
        $this->access->lock($businessId, shared: $request->isMethodSafe());
        $member = $this->members->execute((string) $request->user()?->getAuthIdentifier());

        if ($member?->role !== MemberRole::Owner || $member->businessId !== $businessId->value) {
            throw new AuthorizationException;
        }

        return $next($request);
    }
}
