<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;

/** Accepts ONLY the challenge id and the proof. Any other field (payload, state...) is ignored. */
class VerifySecondFactorRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true; // possession of a valid, unexpired auth challenge id plus the proof is the check
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'auth_challenge_id' => ['required', 'string', 'size:43'],
            'proof' => ['required', 'string', 'min:1', 'max:512'],
        ];
    }
}
