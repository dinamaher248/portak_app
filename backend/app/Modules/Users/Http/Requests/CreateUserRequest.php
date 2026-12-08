<?php

declare(strict_types=1);

namespace App\Modules\Users\Http\Requests;

use App\Modules\Auth\Support\Phone;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class CreateUserRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null; // permission middleware on the route
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'regex:'.Phone::PATTERN],
            'name' => ['required', 'string', 'max:150'],
            'locale' => ['sometimes', 'nullable', Rule::in(['en', 'ar'])],
        ];
    }
}
