<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Src\Accounts\Users\Application\DTOs\CorrectCustomerDataCommand;
use Src\Accounts\Users\Domain\ValueObjects\Email;
use Src\Accounts\Users\Domain\ValueObjects\UserName;

final class UpdateCustomerData extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'nombre' => ['sometimes', 'required', 'string', 'max:'.UserName::MAX_LENGTH],
            'correo' => ['sometimes', 'required', 'string', 'email:filter', 'max:'.Email::MAX_LENGTH],
            /** Required when the email changes. */
            'contrasena_actual' => ['sometimes', 'required', 'string'],
            'telefonos' => ['sometimes', 'array', 'list'],
            'telefonos.*' => ['array:tienda,telefono'],
            'telefonos.*.tienda' => ['required', 'uuid', 'distinct:ignore_case'],
            /** A null value clears the store phone. */
            'telefonos.*.telefono' => ['present', 'nullable', 'string', 'max:32', 'regex:/\A\+?[0-9][0-9 ()-]*[0-9]\z/'],
        ];
    }

    /** @return array<array-key, mixed> */
    public function validationData(): array
    {
        return $this->json()->all();
    }

    public function toCommand(): CorrectCustomerDataCommand
    {
        /** @var list<array{tienda: string, telefono: string|null}> $entries */
        $entries = $this->validated('telefonos', []);
        $phones = [];
        foreach ($entries as $entry) {
            $phones[strtolower($entry['tienda'])] = $entry['telefono'];
        }

        return new CorrectCustomerDataCommand(
            $this->json()->has('nombre') ? $this->json()->getString('nombre') : null,
            $this->json()->has('correo') ? $this->json()->getString('correo') : null,
            $this->json()->has('contrasena_actual') ? $this->json()->getString('contrasena_actual') : null,
            $phones,
        );
    }
}
