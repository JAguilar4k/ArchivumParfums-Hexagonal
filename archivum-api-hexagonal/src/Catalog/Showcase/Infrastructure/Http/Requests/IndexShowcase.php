<?php

declare(strict_types=1);

namespace Src\Catalog\Showcase\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Src\Catalog\Perfumes\Domain\ValueObjects\Brand;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeDetails;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeNote;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeTag;
use Src\Catalog\Perfumes\Infrastructure\Http\PerfumeVocabulary;
use Src\Catalog\Showcase\Application\DTOs\ShowcaseFilters;
use Stringable;

final class IndexShowcase extends FormRequest
{
    /**
     * Validation rules of the filters and the paging; a filter that cannot match anything is an error, not an empty list.
     *
     * @return array<string, list<Stringable|string>>
     */
    public function rules(): array
    {
        return [
            'texto' => ['sometimes', 'nullable', 'string', 'max:'.Brand::MAX_LENGTH],
            'familia' => ['sometimes', 'nullable', 'string', 'max:'.PerfumeDetails::MAX_FAMILY_LENGTH],
            'nota' => ['sometimes', 'nullable', 'string', 'max:'.PerfumeNote::MAX_LENGTH],
            'momento' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(PerfumeVocabulary::MOMENTS))],
            'clima' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(PerfumeVocabulary::CLIMATES))],
            'ocasion' => ['sometimes', 'nullable', 'string', 'max:'.PerfumeTag::MAX_OCCASION_LENGTH],
            'precio_minimo' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'precio_maximo' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'orden' => ['sometimes', 'nullable', 'string', Rule::in([ShowcaseFilters::PRICE_ASC, ShowcaseFilters::PRICE_DESC])],
            'con_decants' => ['sometimes', 'nullable', 'boolean'],
            'pagina' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'min:1', 'max:'.ShowcaseFilters::MAX_PER_PAGE],
        ];
    }

    /**
     * Accept con_decants also as the words true and false, which is how a query string writes a boolean, besides 1 and 0.
     */
    protected function prepareForValidation(): void
    {
        $withDecants = $this->query('con_decants');

        if ($withDecants === 'true' || $withDecants === 'false') {
            $this->merge(['con_decants' => $withDecants === 'true']);
        }
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['precio_minimo', 'precio_maximo'])) {
                return;
            }

            $data = $validator->getData();

            if (isset($data['precio_minimo'], $data['precio_maximo']) && (int) $data['precio_minimo'] > (int) $data['precio_maximo']) {
                $validator->errors()->add('precio_minimo', __('catalog.showcase_price_range_invalid'));
            }
        }];
    }

    /**
     * Messages in Spanish for the values that the rules of Laravel cannot name.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'momento.in' => __('catalog.time_of_day_invalid'),
            'clima.in' => __('catalog.climate_invalid'),
            'orden.in' => __('catalog.showcase_order_invalid'),
        ];
    }

    /**
     * Names of the fields in the messages of the errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'texto' => 'texto',
            'familia' => 'familia olfativa',
            'nota' => 'nota',
            'momento' => 'momento del día',
            'clima' => 'clima',
            'ocasion' => 'ocasión',
            'precio_minimo' => 'precio mínimo',
            'precio_maximo' => 'precio máximo',
            'orden' => 'orden',
            'con_decants' => 'solo con decants',
            'pagina' => 'página',
            'por_pagina' => 'resultados por página',
        ];
    }

    /** Map the validated query string to the use case input, with the words of the API changed to the stored values. */
    public function toFilters(): ShowcaseFilters
    {
        $validated = $this->validated();

        return new ShowcaseFilters(
            text: $this->text($validated, 'texto'),
            family: $this->text($validated, 'familia'),
            note: $this->text($validated, 'nota'),
            moment: isset($validated['momento']) ? PerfumeVocabulary::MOMENTS[$validated['momento']] : null,
            climate: isset($validated['clima']) ? PerfumeVocabulary::CLIMATES[$validated['clima']] : null,
            occasion: $this->text($validated, 'ocasion'),
            maxPrice: isset($validated['precio_maximo']) ? (int) $validated['precio_maximo'] : null,
            withDecants: $this->boolean('con_decants'),
            page: (int) ($validated['pagina'] ?? 1),
            perPage: (int) ($validated['por_pagina'] ?? ShowcaseFilters::DEFAULT_PER_PAGE),
            minPrice: isset($validated['precio_minimo']) ? (int) $validated['precio_minimo'] : null,
            order: $this->text($validated, 'orden'),
        );
    }

    /**
     * A filter of text, or null when it was not sent or is blank.
     *
     * @param  array<string, mixed>  $validated
     */
    private function text(array $validated, string $key): ?string
    {
        $text = isset($validated[$key]) ? trim((string) $validated[$key]) : '';

        return $text === '' ? null : $text;
    }
}
