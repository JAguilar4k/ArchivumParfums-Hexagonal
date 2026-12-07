<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Scheduling\Waitlist\Application\DTOs\WaitlistEntryView;
use Src\Scheduling\Waitlist\Domain\ValueObjects\WaitlistEntryStatus;

/** @property-read WaitlistEntryView $resource */
final class CustomerWaitlistEntry extends JsonResource
{
    public function __construct(private readonly WaitlistEntryView $entry)
    {
        parent::__construct($entry);
    }

    /**
     * @return array{
     *     id: string,
     *     tienda_id: string,
     *     servicio_id: string,
     *     fecha: string,
     *     franja: 'manana'|'tarde'|'noche'|null,
     *     persona_id: string|null,
     *     estado: 'en_espera'|'ofrecida'|'aceptada'|'vencida'|'cancelada',
     *     oferta_vence_en: string|null,
     *     cita_apartada: array{id: string, inicia_en: string, termina_en: string, persona_id: string}|null
     * }
     */
    public function toArray(Request $request): array
    {
        $appointment = $this->entry->heldAppointment;

        return [
            'id' => $this->entry->id,
            'tienda_id' => $this->entry->businessId,
            'servicio_id' => $this->entry->serviceId,
            'fecha' => $this->entry->date,
            'franja' => match ($this->entry->timeWindow) {
                'morning' => 'manana',
                'afternoon' => 'tarde',
                'night' => 'noche',
                default => null,
            },
            'persona_id' => $this->entry->memberId,
            'estado' => match (WaitlistEntryStatus::from($this->entry->status)) {
                WaitlistEntryStatus::Waiting => 'en_espera',
                WaitlistEntryStatus::Offered => 'ofrecida',
                WaitlistEntryStatus::Accepted => 'aceptada',
                WaitlistEntryStatus::Expired => 'vencida',
                WaitlistEntryStatus::Cancelled => 'cancelada',
            },
            'oferta_vence_en' => $this->entry->offerExpiresAt,
            'cita_apartada' => $appointment === null ? null : [
                'id' => $appointment['id'],
                'inicia_en' => $appointment['startsAt'],
                'termina_en' => $appointment['endsAt'],
                'persona_id' => $appointment['memberId'],
            ],
        ];
    }
}
