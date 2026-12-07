<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Src\Businesses\Profile\Domain\ValueObjects\BusinessSettings;

final class StorePayment extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'medio' => ['sometimes', 'required', 'string', Rule::in(['tarjeta', 'sinpe_movil'])],
            'pasarela' => ['sometimes', 'required', 'string', Rule::in(BusinessSettings::GATEWAYS)],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('pasarela') === 'paypal' && $this->input('medio') === 'sinpe_movil') {
                $validator->errors()->add('pasarela', __('payments.unsupported_method'));
            }
        }];
    }
}
