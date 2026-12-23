<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\ValueObjects;

/** Who wrote a summary: the AI, or the rules that only count ratings. */
enum SummaryOrigin: string
{
    case Ai = 'ai';
    case Rules = 'rules';
}
