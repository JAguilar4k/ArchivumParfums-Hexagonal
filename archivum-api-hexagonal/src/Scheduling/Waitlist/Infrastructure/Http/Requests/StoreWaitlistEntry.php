<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Src\Scheduling\Waitlist\Application\DTOs\JoinWaitlistCommand;
use Src\Scheduling\Waitlist\Domain\ValueObjects\TimeWindow;

final class StoreWaitlistEntry extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'servicio_id' => ['required', 'uuid'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'franja' => ['sometimes', 'nullable', 'in:manana,tarde,noche'],
            'persona_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['servicio_id' => 'servicio', 'persona_id' => 'persona'];
    }

    public function toCommand(): JoinWaitlistCommand
    {
        $window = match ($this->validated('franja')) {
            'manana' => TimeWindow::Morning,
            'tarde' => TimeWindow::Afternoon,
            'noche' => TimeWindow::Night,
            default => null,
        };

        return new JoinWaitlistCommand(
            (string) $this->user()?->getAuthIdentifier(),
            $this->string('servicio_id')->toString(),
            $this->string('fecha')->toString(),
            $window?->value,
            $this->filled('persona_id') ? $this->string('persona_id')->toString() : null,
        );
    }
}
