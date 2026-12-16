<?php

declare(strict_types=1);

namespace App\Modules\Wallet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Wallet\Services\DeductionService;
use App\Modules\Wallet\Services\WalletService;
use App\Support\Api\ApiDomainException;
use App\Support\Api\ApiResponse;
use App\Support\Api\ResolvesActing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Flutter WalletRepository: balance, transactions, and the two-step deduction (request -> explicit customer approval). */
class CustomerWalletController extends Controller
{
    use ResolvesActing;

    public function __construct(private readonly WalletService $wallets, private readonly DeductionService $deductions)
    {
    }

    public function show(): JsonResponse
    {
        return ApiResponse::success($this->wallets->summary($this->uid()));
    }

    public function ledger(Request $request): JsonResponse
    {
        $d = $request->validate(['currency' => ['sometimes', 'string', 'size:3'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100'], 'before_id' => ['sometimes', 'integer', 'min:1']]);
        $currency = strtoupper((string) ($d['currency'] ?? ($this->wallets->currencies()[0] ?? 'SDG')));

        return ApiResponse::success($this->wallets->ledger($this->uid(), $currency, (int) ($d['limit'] ?? 30), isset($d['before_id']) ? (int) $d['before_id'] : null));
    }

    public function requests(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'string', 'in:pending,rejected,expired,cancelled,executed']]);

        return ApiResponse::success($this->deductions->listFor($this->uid(), $d['status'] ?? null));
    }

    public function request(string $id): JsonResponse
    {
        return ApiResponse::success($this->deductions->show($this->uid(), $id));
    }

    public function otp(Request $request, string $id): JsonResponse
    {
        return ApiResponse::success($this->deductions->requestOtp($this->uid(), $id, $request->ip()), null, 202);
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key', '');
        if (preg_match('/^[A-Za-z0-9._:\-]{8,60}$/', $key) !== 1) {
            throw new ApiDomainException('idempotency_key_required', 422, __('api.wallet.idempotency_key_required'));
        }
        $d = $request->validate([
            'auth' => ['required', 'array'], 'auth.method' => ['required', 'in:otp'], 'auth.code' => ['required', 'string', 'max:12'],
            'payload_hash' => ['required', 'string', 'size:64'],
        ]);

        return ApiResponse::success($this->deductions->approve($this->uid(), $id, (string) $d['auth']['code'], strtolower((string) $d['payload_hash']), $key, $request->ip(), $request->userAgent()));
    }

    public function reject(string $id): JsonResponse
    {
        return ApiResponse::success($this->deductions->reject($this->uid(), $id));
    }
}
