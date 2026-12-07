<?php

declare(strict_types=1);

namespace Src\Catalog\Showcase\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ShowcaseNotes extends JsonResource
{
    /** @var string|null */
    public static $wrap = null;

    /** @param list<string> $notes */
    public function __construct(private readonly array $notes)
    {
        parent::__construct($notes);
    }

    /** @return array{data: list<string>} */
    public function toArray(Request $request): array
    {
        return ['data' => $this->notes];
    }
}
