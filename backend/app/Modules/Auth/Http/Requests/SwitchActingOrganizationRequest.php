<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;

class SwitchActingOrganizationRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['organization_id' => ['required', 'integer', 'min:1']];
    }
}
