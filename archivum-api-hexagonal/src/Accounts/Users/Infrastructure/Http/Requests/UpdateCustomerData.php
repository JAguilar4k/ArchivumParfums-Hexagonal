<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Infrastructure\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Src\Accounts\Users\Application\DTOs\CorrectCustomerDataCommand;
use Src\Accounts\Users\Domain\ValueObjects\Email;
use Src\Accounts\Users\Domain\ValueObjects\UserName;

final class UpdateCustomerData extends FormRequest
{
    private const string E164 = '/\A\+[1-9][0-9]{1,14}\z/';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'nombre' => ['sometimes', 'required', 'string', 'max:'.UserName::MAX_LENGTH],
            'correo' => ['sometimes', 'required', 'string', 'email:filter', 'max:'.Email::MAX_LENGTH],
            /** Required when the email changes. */
            'contrasena_actual' => ['sometimes', 'required', 'string'],
            'telefonos' => ['sometimes', 'array', 'list'],
            'telefonos.*' => ['array:tienda,telefono,acepta_whatsapp'],
            'telefonos.*.tienda' => ['required', 'uuid', 'distinct:ignore_case'],
            /** A null value clears the store phone. */
            'telefonos.*.telefono' => ['present', 'nullable', 'string', 'max:32', 'regex:/\A\+?[0-9][0-9 ()-]*[0-9]\z/'],
            /** True accepts the notices of the store by WhatsApp in that phone, false withdraws it. Omitted, the consent stays only if the phone does not change. */
            'telefonos.*.acepta_whatsapp' => ['sometimes', 'required', 'boolean:strict'],
        ];
    }

    /**
     * WhatsApp only reaches numbers in E.164, so accepting it with another format would never deliver a notice.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->phoneEntries() as $index => $entry) {
                if (($entry['acepta_whatsapp'] ?? false) && preg_match(self::E164, self::withoutSeparators($entry['telefono'] ?? '')) !== 1) {
                    $validator->errors()->add("telefonos.{$index}.telefono", (string) __('accounts.whatsapp_needs_an_international_phone'));
                }
            }
        }];
    }

    /** @return array<array-key, mixed> */
    public function validationData(): array
    {
        return $this->json()->all();
    }

    public function toCommand(): CorrectCustomerDataCommand
    {
        $phones = [];
        foreach ($this->phoneEntries() as $entry) {
            $accepts = $entry['acepta_whatsapp'] ?? null;
            $phones[strtolower($entry['tienda'])] = [
                'phone' => $accepts === true ? self::withoutSeparators($entry['telefono'] ?? '') : $entry['telefono'],
                'acceptsWhatsApp' => $accepts,
            ];
        }

        return new CorrectCustomerDataCommand(
            $this->json()->has('nombre') ? $this->json()->getString('nombre') : null,
            $this->json()->has('correo') ? $this->json()->getString('correo') : null,
            $this->json()->has('contrasena_actual') ? $this->json()->getString('contrasena_actual') : null,
            $phones,
        );
    }

    /** @return list<array{tienda: string, telefono: string|null, acepta_whatsapp?: bool}> */
    private function phoneEntries(): array
    {
        /** @var list<array{tienda: string, telefono: string|null, acepta_whatsapp?: bool}> */
        return $this->json('telefonos') ?? [];
    }

    private static function withoutSeparators(string $phone): string
    {
        return (string) preg_replace('/[ ()-]/', '', $phone);
    }
}
