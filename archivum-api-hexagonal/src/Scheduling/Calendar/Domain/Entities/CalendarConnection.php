<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Domain\Entities;

use DateTimeImmutable;
use Src\Scheduling\Calendar\Domain\ValueObjects\CalendarTokens;
use Src\Shared\Domain\ValueObjects\MemberId;

/** The calendar of one person who attends appointments; each person has at most one. */
final class CalendarConnection
{
    /** Seconds before its expiry when an access token is no longer used, so it does not expire on the way. */
    private const int EXPIRY_MARGIN_SECONDS = 60;

    private function __construct(
        public readonly MemberId $memberId,
        private CalendarTokens $tokens,
        public readonly DateTimeImmutable $connectedAt,
        private ?DateTimeImmutable $reconnectRequiredAt,
    ) {}

    /** Connect a calendar, or connect it again with new credentials. */
    public static function create(MemberId $memberId, CalendarTokens $tokens, DateTimeImmutable $now): self
    {
        return new self($memberId, $tokens, $now, null);
    }

    public static function reconstitute(
        MemberId $memberId,
        CalendarTokens $tokens,
        DateTimeImmutable $connectedAt,
        ?DateTimeImmutable $reconnectRequiredAt,
    ): self {
        return new self($memberId, $tokens, $connectedAt, $reconnectRequiredAt);
    }

    public function tokens(): CalendarTokens
    {
        return $this->tokens;
    }

    public function reconnectRequiredAt(): ?DateTimeImmutable
    {
        return $this->reconnectRequiredAt;
    }

    public function needsReconnection(): bool
    {
        return $this->reconnectRequiredAt !== null;
    }

    public function needsRenewal(DateTimeImmutable $now): bool
    {
        return $this->tokens->expiresAt <= $now->modify('+'.self::EXPIRY_MARGIN_SECONDS.' seconds');
    }

    public function renew(CalendarTokens $tokens): void
    {
        $this->tokens = $tokens;
        $this->reconnectRequiredAt = null;
    }

    /** The provider rejected the refresh token: nothing else works until the person connects again. */
    public function requireReconnection(DateTimeImmutable $now): void
    {
        $this->reconnectRequiredAt ??= $now;
    }
}
