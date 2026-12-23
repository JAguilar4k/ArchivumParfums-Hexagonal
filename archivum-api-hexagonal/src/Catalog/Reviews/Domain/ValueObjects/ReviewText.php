<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\ValueObjects;

use Src\Shared\Domain\Exceptions\InvalidValueException;

/** What the customer wrote, kept as plain text: whoever shows it must escape it. */
final readonly class ReviewText
{
    public const int MAX_LENGTH = 1000;

    public string $value;

    /** Trim the text and reject empty or oversized values. */
    public function __construct(string $value)
    {
        $value = trim($value);

        if ($value === '' || mb_strlen($value) > self::MAX_LENGTH) {
            throw new InvalidValueException('catalog.review.text_invalid', ['max' => self::MAX_LENGTH]);
        }

        $this->value = $value;
    }
}
