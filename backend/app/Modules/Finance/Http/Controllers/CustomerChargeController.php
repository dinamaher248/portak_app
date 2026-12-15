<?php

declare(strict_types=1);

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Services\ChargeService;
use App\Support\Api\ApiResponse;
use App\Support\Api\ResolvesActing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Charges of the customer's shipments: approve the FEE (no money), then pay it from the wallet (TrackingRepository.markPaid). */
class CustomerChargeController extends Controller
{
    use ResolvesActing;

    public function __construct(private readonly ChargeService $charges)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['shipment_id' => ['sometimes', 'uuid']]);

        return ApiResponse::success($this->charges->listForCustomer($this->ctx(), $d['shipment_id'] ?? null));
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        return ApiResponse::success($this->charges->approve($this->ctx(), $id, $request->ip(), $request->userAgent()));
    }

    public function pay(string $id): JsonResponse
    {
        return ApiResponse::success($this->charges->pay($this->ctx(), $id), null, 201);
    }
}
