<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property string $resource */
final class CalendarAuthorizationUrl extends JsonResource
{
    /** @return array{url: string} */
    public function toArray(Request $request): array
    {
        return [
            /** Address of Google where the person allows the access; the browser goes there. */
            'url' => $this->resource,
        ];
    }
}
