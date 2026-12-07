<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\DTO\TokenClaims;
use App\Modules\Auth\Http\Requests\SwitchActingOrganizationRequest;
use App\Modules\Auth\Services\ContextService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Acting-organisation selection for the current token. Behind auth:sanctum + token.audience + account.active. */
class ContextController extends Controller
{
    public function __construct(private readonly ContextService $contexts)
    {
    }

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success($this->describe($request));
    }

    public function switch(SwitchActingOrganizationRequest $request): JsonResponse
    {
        $user = $request->user();
        $this->contexts->switchTo($user, $user->currentAccessToken(), $this->claims($request)->audience, (int) $request->validated('organization_id'));

        return ApiResponse::success($this->describe($request), __('api.authz.acting_organization_switched'));
    }

    public function clear(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->contexts->clear($user, $user->currentAccessToken());

        return ApiResponse::success($this->describe($request), __('api.authz.acting_organization_cleared'));
    }

    /** @return array<string, mixed> */
    private function describe(Request $request): array
    {
        $user = $request->user();
        $token = $user->currentAccessToken()->fresh() ?? $user->currentAccessToken();

        return $this->contexts->describe($user, $token, $this->claims($request)->audience);
    }

    private function claims(Request $request): TokenClaims
    {
        return $request->attributes->get('token_claims');
    }
}
