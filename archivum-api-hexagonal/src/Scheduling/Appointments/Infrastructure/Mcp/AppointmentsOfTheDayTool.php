<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Src\Scheduling\Appointments\Application\DTOs\StaffAppointmentView;
use Src\Scheduling\Appointments\Application\UseCases\ListStaffAgenda;
use Src\Scheduling\Appointments\Infrastructure\Http\Resources\StaffAppointmentResource;

/** The agenda of the store on one day, without a single datum of the customers: they never agreed to share them with an AI. */
#[IsReadOnly]
final class AppointmentsOfTheDayTool extends Tool
{
    protected string $name = 'citas_del_dia';

    public function __construct(private readonly ListStaffAgenda $agenda) {}

    public function title(): string
    {
        return __('assistant.appointments.title');
    }

    public function description(): string
    {
        return __('assistant.appointments.description');
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return ['fecha' => $schema->string()->format('date')->description(__('assistant.appointments.date'))];
    }

    /** @throws ValidationException when the date is not valid */
    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate(['fecha' => ['sometimes', 'nullable', 'date_format:Y-m-d']]);
        $date = $validated['fecha'] ?? null;
        // The token belongs to the store, so it sees the agenda of every person, as the owner does.
        $appointments = $this->agenda->execute('', seesEveryPerson: true, from: is_string($date) ? $date : null);

        return Response::structured(['citas' => array_map($this->withoutCustomer(...), $appointments)]);
    }

    /**
     * Name each field to expose, so a new one of the agenda never reaches the assistant by accident.
     *
     * @return array<string, mixed>
     */
    private function withoutCustomer(StaffAppointmentView $appointment): array
    {
        return [
            'inicia_en' => $appointment->startsAt->format(DATE_ATOM),
            'termina_en' => $appointment->endsAt->format(DATE_ATOM),
            'servicio' => $appointment->serviceName,
            'persona' => $appointment->memberName,
            'estado' => StaffAppointmentResource::STATUSES[$appointment->status] ?? $appointment->status,
            'perfumes' => array_map(fn (array $perfume): string => "{$perfume['brand']} {$perfume['name']}", $appointment->perfumes),
        ];
    }
}
