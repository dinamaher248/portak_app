<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;

class ResendSecondFactorRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'auth_challenge_id' => ['required', 'string', 'size:43'],
        ];
    }
}
