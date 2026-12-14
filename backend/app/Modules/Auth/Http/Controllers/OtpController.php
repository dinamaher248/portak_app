<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Auth\Http\Requests\RequestOtpRequest;
use App\Modules\Auth\Http\Requests\VerifyOtpRequest;
use App\Modules\Auth\Http\Resources\AuthenticatedResource;
use App\Modules\Auth\Services\AuthenticationService;
use App\Modules\Auth\Services\OtpService;
use App\Modules\Auth\Support\LoginIdentifier;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class OtpController extends Controller
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly AuthenticationService $auth,
    ) {
    }

    /** Always the same generic response: no user enumeration, no hint about eligibility or throttling. */
    public function request(RequestOtpRequest $request): JsonResponse
    {
        $data = $request->validated();

        $this->otp->request(LoginIdentifier::fromValidated($data), Audience::from($data['audience']), $request->ip());

        return ApiResponse::success(null, __('api.auth.otp_requested'));
    }

    public function verify(VerifyOtpRequest $request): JsonResponse
    {
        $data = $request->validated();

        $result = $this->auth->verifyOtp(
            LoginIdentifier::fromValidated($data),
            $data['code'],
            Audience::from($data['audience']),
            $data['device_name'],
            $request->ip(),
        );

        return ApiResponse::success(
            AuthenticatedResource::make($result),
            __($result->token === null ? 'api.auth.second_factor_required' : 'api.auth.authenticated'),
        );
    }
}
