<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Infrastructure\Http\Requests;

use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Foundation\Http\FormRequest;
use Src\Purchasing\Suppliers\Application\DTOs\RegisterSupplierCommand;
use Src\Purchasing\Suppliers\Domain\Entities\Supplier;

#[BodyParameter('dias_de_entrega', default: Supplier::DEFAULT_LEAD_TIME_DAYS)]
final class StoreSupplier extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return SupplierFields::rules(partial: false);
    }

    public function toCommand(): RegisterSupplierCommand
    {
        $input = $this->validated();

        return new RegisterSupplierCommand(
            name: (string) $input['nombre'],
            contactName: isset($input['contacto']) ? (string) $input['contacto'] : null,
            phone: isset($input['telefono']) ? (string) $input['telefono'] : null,
            email: isset($input['correo']) ? (string) $input['correo'] : null,
            leadTimeDays: isset($input['dias_de_entrega']) ? (int) $input['dias_de_entrega'] : null,
            notes: isset($input['notas']) ? (string) $input['notas'] : null,
        );
    }
}
