<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;

class GrantMembershipRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null; // permission is enforced by the route middleware and MembershipService
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role_key' => ['required', 'string', 'max:50'],
        ];
    }
}
