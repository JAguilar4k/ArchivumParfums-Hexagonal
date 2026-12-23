<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class AuthorizeCalendar extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            /** The code Google added to the address of the return page. */
            'code' => ['required', 'string', 'max:2048'],
            /** The state Google sent back with the code. */
            'state' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Read only the JSON body, so the code never travels in an address that a log keeps.
     *
     * @return array<array-key, mixed>
     */
    public function validationData(): array
    {
        return $this->json()->all();
    }
}
