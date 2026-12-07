<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Application\DTOs;

final readonly class NoticePage
{
    /** @param list<NoticeView> $items */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $perPage,
    ) {}
}
