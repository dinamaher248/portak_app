<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Enums\Audience;
use App\Modules\Auth\Support\LoginIdentifier;
use App\Modules\Auth\Support\Phone;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class VerifyOtpRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true; // public endpoint
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => LoginIdentifier::normaliseEmail((string) $this->input('email'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Exactly one identifier: phone (default) or email.
            'phone' => ['required_without:email', 'nullable', 'string', 'regex:'.Phone::PATTERN, 'prohibits:email'],
            'email' => ['required_without:phone', 'nullable', 'string', 'max:254', 'email:rfc', 'prohibits:phone'],
            'code' => ['required', 'string', 'digits:'.(int) config('portak_auth.otp.length', 6)],
            'audience' => ['required', 'string', Rule::in(Audience::values())],
            'device_name' => ['required', 'string', 'min:1', 'max:100'],
        ];
    }
}
