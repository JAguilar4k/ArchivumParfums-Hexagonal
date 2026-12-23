<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\ValueObjects;

/** What the reviews of a perfume say as a whole. */
enum Tone: string
{
    case Positive = 'positive';
    case Mixed = 'mixed';
    case Negative = 'negative';
}
