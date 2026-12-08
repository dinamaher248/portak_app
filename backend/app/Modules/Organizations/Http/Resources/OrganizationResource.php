<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganizationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'name' => $this->name,
            'legal_name' => $this->legal_name,
            'country_code' => $this->country_code,
            'status' => $this->status,
            'is_platform_operated' => (bool) $this->is_platform_operated,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
