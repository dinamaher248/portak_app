<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Enums\Audience;
use App\Modules\Auth\Support\Phone;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class VerifyOtpRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true; // public endpoint
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'regex:'.Phone::PATTERN],
            'code' => ['required', 'string', 'digits:'.(int) config('portak_auth.otp.length', 6)],
            'audience' => ['required', 'string', Rule::in(Audience::values())],
            'device_name' => ['required', 'string', 'min:1', 'max:100'],
        ];
    }
}
