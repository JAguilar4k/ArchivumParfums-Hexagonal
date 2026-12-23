<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Src\Scheduling\Calendar\Application\Contracts\AuthorizationStates;
use Src\Shared\Domain\ValueObjects\MemberId;

final readonly class CachedAuthorizationStates implements AuthorizationStates
{
    /** Time to sign in to Google and allow the access. */
    private const int MINUTES = 10;

    public function issue(MemberId $memberId): string
    {
        $state = Str::random(40);
        Cache::put($this->key($memberId, $state), true, now()->addMinutes(self::MINUTES));

        return $state;
    }

    /** The key holds the person, so the state of someone else is not found and stays valid for them. */
    public function consume(MemberId $memberId, string $state): bool
    {
        return Cache::pull($this->key($memberId, $state)) === true;
    }

    private function key(MemberId $memberId, string $state): string
    {
        return 'calendar-state:'.hash('sha256', $memberId->value.'|'.$state);
    }
}
