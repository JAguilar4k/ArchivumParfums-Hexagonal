<?php

declare(strict_types=1);

namespace Src\Scheduling\Availability\Infrastructure\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Src\Scheduling\Availability\Application\UseCases\GetAvailability;
use Src\Scheduling\Availability\Infrastructure\Http\Requests\IndexAvailability;
use Src\Scheduling\Availability\Infrastructure\Http\Resources\AvailableSlotResource;
use Src\Scheduling\Services\Application\DTOs\BookableService;
use Src\Scheduling\Services\Application\UseCases\ListBookableServices;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Infrastructure\Mcp\ToolArguments;

/** The free slots of a service on one day, the same ones of GET /tiendas/{tienda}/disponibilidad. */
#[IsReadOnly]
final class CheckAvailabilityTool extends Tool
{
    protected string $name = 'consultar_disponibilidad';

    public function __construct(
        private readonly ToolArguments $arguments,
        private readonly GetAvailability $availability,
        private readonly ListBookableServices $services,
    ) {}

    public function title(): string
    {
        return __('assistant.availability.title');
    }

    public function description(): string
    {
        return __('assistant.availability.description');
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'servicio' => $schema->string()->description(__('assistant.availability.service'))->required(),
            'fecha' => $schema->string()->format('date')->description(__('assistant.availability.date'))->required(),
            'persona' => $schema->string()->format('uuid')->description(__('assistant.availability.person')),
        ];
    }

    /** @throws ValidationException when an argument is not valid in this store */
    public function handle(Request $request): ResponseFactory
    {
        $service = $request->get('servicio');
        $input = $this->arguments->validate(IndexAvailability::class, [
            ...$request->all(),
            'servicio' => is_string($service) && trim($service) !== '' ? $this->serviceId(trim($service)) : $service,
        ]);

        try {
            $slots = $this->availability->execute(
                $input->string('servicio')->toString(),
                $input->string('fecha')->toString(),
                $input->filled('persona') ? $input->string('persona')->toString() : null,
            );
        } catch (InvalidValueException $exception) {
            throw ValidationException::withMessages(['servicio' => [__($exception->translationKey(), $exception->parameters())]]);
        }

        return Response::structured(['franjas' => AvailableSlotResource::collection($slots)->resolve(new HttpRequest)]);
    }

    /** The service by its id or its name: an assistant hears names, and no tool gives it the ids. */
    private function serviceId(string $service): string
    {
        $services = $this->services->execute();
        $found = array_find($services, fn (BookableService $candidate): bool => $candidate->id === $service
            || mb_strtolower($candidate->name) === mb_strtolower($service));

        return $found->id ?? throw ValidationException::withMessages(['servicio' => [__('assistant.availability.service_unknown', [
            'services' => implode(', ', array_map(fn (BookableService $candidate): string => $candidate->name, $services)),
        ])]]);
    }
}
