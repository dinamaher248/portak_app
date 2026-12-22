<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Shipments\Services\ShipmentLifecycleService;
use App\Modules\Shipments\Services\ShipmentRequestService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Staff view of requests and shipments (permissions are enforced by route middleware). */
class AdminShipmentController extends Controller
{
    public function __construct(private readonly ShipmentRequestService $requests, private readonly ShipmentLifecycleService $lifecycle)
    {
    }

    public function requests(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'string', 'max:20'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->requests->staffList($d['status'] ?? null, (int) ($d['limit'] ?? 50)));
    }

    public function showRequest(string $id): JsonResponse
    {
        return ApiResponse::success($this->requests->staffShow($id));
    }

    public function requestInfo(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['message' => ['required', 'string', 'max:500']]);

        return ApiResponse::success($this->requests->requestInfo($id, (int) $request->user()->getKey(), $d['message']));
    }

    public function rejectRequest(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:200']]);

        return ApiResponse::success($this->requests->staffReject($id, (int) $request->user()->getKey(), $d['reason']));
    }

    public function shipments(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'string', 'max:24'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $ids = DB::table('shipments')->when($d['status'] ?? null, fn ($q, $v) => $q->where('status', (string) $v))->orderByDesc('created_at')->limit((int) ($d['limit'] ?? 50))->pluck('id');

        return ApiResponse::success($this->lifecycle->showMany($ids->map(fn ($id): string => (string) $id)->all()));
    }

    public function showShipment(string $id): JsonResponse
    {
        return ApiResponse::success($this->lifecycle->show($id));
    }

    public function advance(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['to' => ['required', 'string', 'in:'.implode(',', array_merge(ShipmentLifecycleService::ORDER, ['customs_hold']))], 'reason' => ['sometimes', 'nullable', 'string', 'max:200']]);

        return ApiResponse::success($this->lifecycle->advance((int) $request->user()->getKey(), $id, $d['to'], $d['reason'] ?? null));
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:200']]);

        return ApiResponse::success($this->lifecycle->cancel((int) $request->user()->getKey(), $id, $d['reason']));
    }
}
