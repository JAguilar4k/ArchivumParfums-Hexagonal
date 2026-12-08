<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Http\Controllers;

use Illuminate\Contracts\Broadcasting\Factory as Broadcasting;
use Src\Scheduling\Appointments\Infrastructure\Http\Requests\AuthorizeAgendaChannel;
use Src\Scheduling\Appointments\Infrastructure\Http\Resources\AgendaChannelResource;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class AgendaChannelController
{
    /**
     * Authorize one private channel of the agenda with the classes of routes/channels.php.
     */
    public function authorize(AuthorizeAgendaChannel $request, Broadcasting $broadcasting): AgendaChannelResource
    {
        // Laravel answers 403 to a name that no channel matches; a channel that does not exist is a 404, like a foreign one.
        if (preg_match('/\Aprivate-(business|member)\.[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}\.agenda\z/i', $request->string('channel_name')->value()) !== 1) {
            throw new NotFoundHttpException;
        }

        $signature = $broadcasting->connection()->auth($request);

        return new AgendaChannelResource(is_array($signature) && is_string($signature['auth'] ?? null) ? $signature['auth'] : '');
    }
}
