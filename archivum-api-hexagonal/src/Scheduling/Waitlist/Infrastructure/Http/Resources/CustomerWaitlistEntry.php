<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Scheduling\Appointments\Infrastructure\Http\Resources\CustomerAppointmentResource;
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
     *     tienda: array{id: string, nombre: string, slug: string},
     *     servicio: array{id: string, nombre: string},
     *     fecha: string,
     *     franja: 'manana'|'tarde'|'noche'|null,
     *     persona: array{id: string, nombre: string}|null,
     *     estado: 'en_espera'|'ofrecida'|'aceptada'|'vencida'|'cancelada',
     *     oferta_vence_en: string|null,
     *     cita: array{id: string, estado: string, inicia_en: string, termina_en: string, persona: array{id: string, nombre: string}}|null
     * }
     */
    public function toArray(Request $request): array
    {
        $appointment = $this->entry->appointment;

        return [
            'id' => $this->entry->id,
            'tienda' => [
                'id' => $this->entry->businessId,
                'nombre' => $this->entry->businessName,
                'slug' => $this->entry->businessSlug,
            ],
            'servicio' => ['id' => $this->entry->serviceId, 'nombre' => $this->entry->serviceName],
            'fecha' => $this->entry->date,
            'franja' => match ($this->entry->timeWindow) {
                'morning' => 'manana',
                'afternoon' => 'tarde',
                'night' => 'noche',
                default => null,
            },
            'persona' => $this->entry->memberId === null ? null : [
                'id' => $this->entry->memberId,
                'nombre' => (string) $this->entry->memberName,
            ],
            'estado' => match (WaitlistEntryStatus::from($this->entry->status)) {
                WaitlistEntryStatus::Waiting => 'en_espera',
                WaitlistEntryStatus::Offered => 'ofrecida',
                WaitlistEntryStatus::Accepted => 'aceptada',
                WaitlistEntryStatus::Expired => 'vencida',
                WaitlistEntryStatus::Cancelled => 'cancelada',
            },
            'oferta_vence_en' => $this->entry->offerExpiresAt,
            'cita' => $appointment === null ? null : [
                'id' => $appointment['id'],
                'estado' => CustomerAppointmentResource::STATUSES[$appointment['status']] ?? $appointment['status'],
                'inicia_en' => $appointment['startsAt'],
                'termina_en' => $appointment['endsAt'],
                'persona' => ['id' => $appointment['memberId'], 'nombre' => $appointment['memberName']],
            ],
        ];
    }
}
