<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Enums\Audience;
use App\Modules\Auth\Support\Phone;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class RequestOtpRequest extends ApiFormRequest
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
            'audience' => ['required', 'string', Rule::in(Audience::values())],
        ];
    }
}
