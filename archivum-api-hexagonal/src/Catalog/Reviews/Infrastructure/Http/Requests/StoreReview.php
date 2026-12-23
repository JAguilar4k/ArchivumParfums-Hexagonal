<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Src\Catalog\Reviews\Application\DTOs\LeaveReviewCommand;
use Src\Catalog\Reviews\Domain\ValueObjects\Rating;
use Src\Catalog\Reviews\Domain\ValueObjects\ReviewText;
use Src\Catalog\Reviews\Domain\ValueObjects\VisitKind;

final class StoreReview extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'perfume_id' => ['required', 'uuid'],
            'calificacion' => ['required', 'integer', 'between:'.Rating::MIN.','.Rating::MAX],
            'texto' => ['required', 'string', 'max:'.ReviewText::MAX_LENGTH],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['perfume_id' => 'perfume', 'calificacion' => 'calificación'];
    }

    public function toCommand(VisitKind $kind, string $visitId): LeaveReviewCommand
    {
        return new LeaveReviewCommand(
            $kind,
            $visitId,
            $this->string('perfume_id')->lower()->toString(),
            $this->integer('calificacion'),
            $this->string('texto')->toString(),
        );
    }
}
