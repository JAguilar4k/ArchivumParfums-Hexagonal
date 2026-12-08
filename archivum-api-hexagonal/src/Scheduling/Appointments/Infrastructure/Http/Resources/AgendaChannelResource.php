<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signature Echo expects to join a private channel of the agenda. Echo reads `auth` at the root, so it has no `data`.
 */
final class AgendaChannelResource extends JsonResource
{
    /** @var string|null */
    public static $wrap = null;

    /** Wrap the signature of the channel. */
    public function __construct(private readonly string $auth)
    {
        parent::__construct(['auth' => $auth]);
    }

    /**
     * Expose only the signature.
     *
     * @return array{auth: string}
     */
    public function toArray(Request $request): array
    {
        return [
            /** @var string */
            'auth' => $this->auth,
        ];
    }
}
