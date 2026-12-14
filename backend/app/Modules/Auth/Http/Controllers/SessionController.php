<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\DTO\TokenClaims;
use App\Modules\Auth\Http\Resources\UserSummaryResource;
use App\Modules\Auth\Services\TokenClaimsInspector;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Endpoints for the authenticated user's own session. Behind auth:sanctum + token.audience. */
class SessionController extends Controller
{
    public function __construct(private readonly TokenClaimsInspector $inspector)
    {
    }

    public function me(Request $request): JsonResponse
    {
        /** @var TokenClaims $claims */
        $claims = $request->attributes->get('token_claims');

        return ApiResponse::success([
            'user' => (new UserSummaryResource($request->user()))->resolve($request),
            'audience' => $claims->audience->value,
            'second_factor' => $claims->assurance->value,
            'acting_organization_id' => $request->user()->currentAccessToken()->acting_organization_id,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::success(null, __('api.auth.logged_out'));
    }

    public function devices(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentId = $user->currentAccessToken()->getKey();

        $devices = $user->tokens()->orderByDesc('created_at')->get()->map(function ($token) use ($currentId): array {
            $claims = $this->inspector->inspect($token);

            return [
                'id' => $token->getKey(),
                'name' => $token->name,
                'audience' => $claims?->audience->value,
                'second_factor' => $claims?->assurance->value,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
                'expires_at' => $token->expires_at?->toIso8601String(),
                'current' => $token->getKey() === $currentId,
            ];
        })->all();

        return ApiResponse::success($devices);
    }

    /** Revokes one of the caller's OWN tokens (the current one is allowed). Others' tokens are a plain 404. */
    public function revokeDevice(Request $request, int $device): JsonResponse
    {
        $deleted = $request->user()->tokens()->whereKey($device)->delete();

        abort_if($deleted === 0, 404);

        return ApiResponse::success(null, __('api.auth.device_revoked'));
    }
}
