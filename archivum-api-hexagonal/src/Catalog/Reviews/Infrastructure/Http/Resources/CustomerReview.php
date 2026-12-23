<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Catalog\Reviews\Application\DTOs\ReviewView;

/** @property-read ReviewView $resource */
final class CustomerReview extends JsonResource
{
    public function __construct(private readonly ReviewView $review)
    {
        parent::__construct($review);
    }

    /** @return array{id: string, perfume_id: string, calificacion: int, texto: string, creada_en: string} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->review->id,
            'perfume_id' => $this->review->perfumeId,
            'calificacion' => $this->review->rating,
            'texto' => $this->review->text,
            'creada_en' => $this->review->createdAt->format(DATE_ATOM),
        ];
    }
}
