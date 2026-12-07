<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure;

use Src\Shared\Domain\ValueObjects\CustomerNotice;

/** The title and the body of a notice, from lang/es. */
final readonly class NoticeText
{
    private function __construct(public string $title, public string $body) {}

    /** @param array<string, string> $details */
    public static function of(CustomerNotice $notice, string $reference, array $details): self
    {
        $variables = $details + ['reference' => $reference];

        return new self(
            (string) __('notices.titles.'.$notice->value, $variables, 'es'),
            (string) __('notices.'.$notice->value, $variables, 'es'),
        );
    }
}
