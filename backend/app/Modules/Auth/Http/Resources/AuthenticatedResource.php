<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Resources;

use App\Modules\Auth\DTO\AuthResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property AuthResult $resource */
class AuthenticatedResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $result = $this->resource;

        if ($result->token === null) {
            return [
                'status' => $result->status,
                'auth_challenge' => $result->challenge,
            ];
        }

        return [
            'status' => $result->status,
            'token' => $result->token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $result->token->accessToken->expires_at?->toIso8601String(),
            'abilities' => $result->token->accessToken->abilities,
            'user' => (new UserSummaryResource($result->user))->resolve($request),
        ];
    }
}
