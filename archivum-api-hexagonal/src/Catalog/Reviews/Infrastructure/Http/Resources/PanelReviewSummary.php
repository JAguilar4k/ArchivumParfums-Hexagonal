<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Catalog\Reviews\Domain\Entities\ReviewSummary;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewStats;
use Src\Catalog\Reviews\Domain\ValueObjects\SummaryOrigin;
use Src\Catalog\Reviews\Domain\ValueObjects\Tone;

/** @property-read ReviewSummary|null $resource */
final class PanelReviewSummary extends JsonResource
{
    /** @param  ReviewSummary|null  $summary  Null while the perfume has no reviews. */
    public function __construct(private readonly ?ReviewSummary $summary, private readonly string $perfumeId)
    {
        parent::__construct($summary);
    }

    /**
     * @return array{
     *     perfume_id: string,
     *     cantidad: int,
     *     promedio: float|null,
     *     distribucion: list<array{calificacion: int, cantidad: int}>,
     *     a_favor: list<string>,
     *     en_contra: list<string>,
     *     tono: 'positivo'|'mixto'|'negativo'|null,
     *     origen: 'ia'|'reglas'|null,
     *     generado_en: string|null
     * }
     */
    public function toArray(Request $request): array
    {
        $stats = $this->summary->stats ?? ReviewStats::fromCounts([]);
        $opinion = $this->summary?->opinion;

        return [
            'perfume_id' => $this->perfumeId,
            'cantidad' => $stats->count,
            'promedio' => $stats->count === 0 ? null : $stats->average,
            'distribucion' => array_map(
                fn (int $rating, int $reviews): array => ['calificacion' => $rating, 'cantidad' => $reviews],
                array_keys($stats->distribution),
                array_values($stats->distribution),
            ),
            'a_favor' => $opinion->pros ?? [],
            'en_contra' => $opinion->cons ?? [],
            'tono' => match ($opinion?->tone) {
                Tone::Positive => 'positivo',
                Tone::Mixed => 'mixto',
                Tone::Negative => 'negativo',
                null => null,
            },
            'origen' => match ($this->summary?->origin()) {
                SummaryOrigin::Ai => 'ia',
                SummaryOrigin::Rules => 'reglas',
                null => null,
            },
            'generado_en' => $this->summary?->generatedAt->format(DATE_ATOM),
        ];
    }
}
