<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Notifications\CustomerNotices\Application\DTOs\NoticeView;

/** @property-read NoticeView $resource */
final class CustomerNotice extends JsonResource
{
    public function __construct(private readonly NoticeView $notice)
    {
        parent::__construct($notice);
    }

    /**
     * @return array{
     *     id: string,
     *     tipo: string,
     *     titulo: string,
     *     mensaje: string,
     *     tienda: array{id: string, nombre: string, slug: string},
     *     creado_en: string,
     *     leido_en: string|null
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->notice->id,
            'tipo' => match ($this->notice->type) {
                'order_placed' => 'pedido_recibido',
                'appointment_booked' => 'cita_reservada',
                'appointment_reminder_first' => 'primer_recordatorio_cita',
                'appointment_reminder_second' => 'segundo_recordatorio_cita',
                'order_ready' => 'pedido_listo',
                'waitlist_offer' => 'oferta_lista_de_espera',
                'payment_succeeded' => 'pago_confirmado',
                default => $this->notice->type,
            },
            'titulo' => $this->notice->title,
            'mensaje' => $this->notice->body,
            'tienda' => [
                'id' => $this->notice->businessId,
                'nombre' => $this->notice->businessName,
                'slug' => $this->notice->businessSlug,
            ],
            'creado_en' => $this->notice->createdAt,
            'leido_en' => $this->notice->readAt,
        ];
    }
}
