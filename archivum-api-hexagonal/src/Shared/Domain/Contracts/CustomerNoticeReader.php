<?php

declare(strict_types=1);

namespace Src\Shared\Domain\Contracts;

/**
 * @phpstan-type NoticeView array{id: string, type: string, reference: string, title: string, body: string, readAt: string|null, createdAt: string}
 */
interface CustomerNoticeReader
{
    /** @return list<NoticeView> Saved notices of the customer in the current business. */
    public function of(string $customerId): array;
}
