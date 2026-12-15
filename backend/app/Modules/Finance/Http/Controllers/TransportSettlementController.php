<?php

declare(strict_types=1);

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Services\SettlementService;
use App\Support\Api\ApiResponse;
use App\Support\Api\ResolvesActing;
use Illuminate\Http\JsonResponse;

/** A transport company reads ITS OWN settlements that finance has submitted (never drafts, never another company's). */
class TransportSettlementController extends Controller
{
    use ResolvesActing;

    public function __construct(private readonly SettlementService $settlements)
    {
    }

    public function index(): JsonResponse
    {
        return ApiResponse::success($this->settlements->listForOrg($this->orgId()));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->settlements->showForOrg($this->orgId(), $id));
    }
}
