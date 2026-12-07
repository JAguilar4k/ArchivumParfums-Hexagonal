<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Src\Purchasing\Suppliers\Application\DTOs\UpdateSupplierCommand;

final class PatchSupplier extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [...SupplierFields::rules(partial: true), 'activo' => ['sometimes', 'boolean']];
    }

    public function toCommand(string $supplierId): UpdateSupplierCommand
    {
        $input = $this->validated();
        $changes = [];

        if (isset($input['nombre'])) {
            $changes['name'] = (string) $input['nombre'];
        }

        if (array_key_exists('contacto', $input)) {
            $changes['contact_name'] = $input['contacto'] === null ? null : (string) $input['contacto'];
        }

        if (array_key_exists('telefono', $input)) {
            $changes['phone'] = $input['telefono'] === null ? null : (string) $input['telefono'];
        }

        if (array_key_exists('correo', $input)) {
            $changes['email'] = $input['correo'] === null ? null : (string) $input['correo'];
        }

        if (isset($input['dias_de_entrega'])) {
            $changes['lead_time_days'] = (int) $input['dias_de_entrega'];
        }

        if (array_key_exists('notas', $input)) {
            $changes['notes'] = $input['notas'] === null ? null : (string) $input['notas'];
        }

        if (isset($input['activo'])) {
            $changes['is_active'] = (bool) $input['activo'];
        }

        return new UpdateSupplierCommand($supplierId, $changes);
    }
}
