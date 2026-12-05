<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Http\Requests\ResendSecondFactorRequest;
use App\Modules\Auth\Http\Requests\VerifySecondFactorRequest;
use App\Modules\Auth\Http\Resources\AuthenticatedResource;
use App\Modules\Auth\Services\SecondFactorService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class SecondFactorController extends Controller
{
    public function __construct(private readonly SecondFactorService $secondFactor)
    {
    }

    public function verify(VerifySecondFactorRequest $request): JsonResponse
    {
        $data = $request->validated(); // only auth_challenge_id and proof

        $result = $this->secondFactor->complete($data['auth_challenge_id'], $data['proof']);

        return ApiResponse::success(AuthenticatedResource::make($result), __('api.auth.authenticated'));
    }

    public function resend(ResendSecondFactorRequest $request): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success(
            ['auth_challenge' => $this->secondFactor->resend($data['auth_challenge_id'])],
            __('api.auth.second_factor_resent'),
        );
    }
}
