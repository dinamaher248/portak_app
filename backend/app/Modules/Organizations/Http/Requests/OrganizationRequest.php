<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Http\Requests;

use App\Modules\Organizations\Enums\OrganizationType;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PATCH) share this request; authorisation is the route's permission middleware. */
class OrganizationRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'type' => $creating ? ['required', Rule::enum(OrganizationType::class)] : ['prohibited'],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:150'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'country_code' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha'],
            'is_platform_operated' => $creating ? ['sometimes', 'boolean'] : ['prohibited'],
        ];
    }
}
