<?php

declare(strict_types=1);

namespace Src\Catalog\Showcase\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ShowcaseOccasions extends JsonResource
{
    /** @var string|null */
    public static $wrap = null;

    /** @param list<string> $occasions */
    public function __construct(private readonly array $occasions)
    {
        parent::__construct($occasions);
    }

    /** @return array{data: list<string>} */
    public function toArray(Request $request): array
    {
        return ['data' => $this->occasions];
    }
}
