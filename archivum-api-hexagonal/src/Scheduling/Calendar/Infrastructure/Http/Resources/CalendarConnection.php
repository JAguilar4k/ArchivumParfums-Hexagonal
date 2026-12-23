<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Scheduling\Calendar\Application\DTOs\CalendarConnectionView;

/** @mixin CalendarConnectionView */
final class CalendarConnection extends JsonResource
{
    /** @return array{conectado: bool, conectado_en: string|null, requiere_reconexion: bool} */
    public function toArray(Request $request): array
    {
        return [
            'conectado' => $this->connected,
            'conectado_en' => $this->connectedAt?->format(DATE_ATOM),
            /** True when Google rejected the access, so the person has to connect the calendar again. */
            'requiere_reconexion' => $this->needsReconnection,
        ];
    }
}
