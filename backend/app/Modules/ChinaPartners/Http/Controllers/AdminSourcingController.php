<?php

declare(strict_types=1);

namespace App\Modules\ChinaPartners\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ChinaPartners\Services\SourcingService;
use App\Modules\Quotes\Services\FeeRuleService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Staff side of Path 1 sourcing: assign, ask, refresh the specification, adopt a partner quotation. */
class AdminSourcingController extends Controller
{
    public function __construct(private readonly SourcingService $sourcing)
    {
    }

    public function partners(): JsonResponse
    {
        return ApiResponse::success($this->sourcing->partners());
    }

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'in:offered,accepted,quoted'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->sourcing->staffList($d['status'] ?? null, (int) ($d['limit'] ?? 50)));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->sourcing->staffShow($id));
    }

    public function assign(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['partner_organization_id' => ['required', 'integer', 'min:1']]);

        return ApiResponse::success($this->sourcing->assign((int) $request->user()->getKey(), $id, (int) $d['partner_organization_id']), null, 201);
    }

    public function withdraw(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);

        return ApiResponse::success($this->sourcing->withdraw((int) $request->user()->getKey(), $id, $d['reason']));
    }

    public function refreshSpec(Request $request, string $id): JsonResponse
    {
        return ApiResponse::success($this->sourcing->refreshSpec((int) $request->user()->getKey(), $id));
    }

    public function ask(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['message' => ['required', 'string', 'min:2', 'max:'.config('portak_sourcing.clarification.max_length')]]);

        return ApiResponse::success($this->sourcing->askPartner((int) $request->user()->getKey(), $id, $d['message']));
    }

    public function adopt(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['quotation_id' => ['required', 'uuid'], 'customer_amount_minor' => ['required', 'integer', 'min:1', 'max:'.FeeRuleService::MAX_MINOR]]);

        return ApiResponse::success($this->sourcing->adopt((int) $request->user()->getKey(), $id, $d['quotation_id'], (int) $d['customer_amount_minor']));
    }

    public function unadopt(Request $request, string $id): JsonResponse
    {
        return ApiResponse::success($this->sourcing->unadopt((int) $request->user()->getKey(), $id));
    }
}
