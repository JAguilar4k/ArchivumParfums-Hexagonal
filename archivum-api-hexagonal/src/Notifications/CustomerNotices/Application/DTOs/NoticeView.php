<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Application\DTOs;

final readonly class NoticeView
{
    public function __construct(
        public string $id,
        public string $type,
        public string $title,
        public string $body,
        public string $businessId,
        public string $businessName,
        public string $businessSlug,
        public string $createdAt,
        public ?string $readAt,
    ) {}
}
