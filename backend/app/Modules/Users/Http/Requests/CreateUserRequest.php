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

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => \App\Modules\Auth\Support\LoginIdentifier::normaliseEmail((string) $this->input('email'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'regex:'.Phone::PATTERN],
            // Optional alternative login identifier (email + OTP). Set only by staff, never by the account owner.
            'email' => ['sometimes', 'nullable', 'string', 'max:254', 'email:rfc'],
            'name' => ['required', 'string', 'max:150'],
            'locale' => ['sometimes', 'nullable', Rule::in(['en', 'ar'])],
        ];
    }
}
