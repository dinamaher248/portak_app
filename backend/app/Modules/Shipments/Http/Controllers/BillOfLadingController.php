<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Roles\Authorization\ActingContextHolder;
use App\Modules\Roles\Support\AuthzException;
use App\Modules\Shipments\Services\BillOfLadingService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Path 2 Bill of Lading: the customer reads its versions; operations review them. */
class BillOfLadingController extends Controller
{
    public function __construct(private readonly BillOfLadingService $bl)
    {
    }

    public function customerIndex(string $id): JsonResponse
    {
        $ctx = app(ActingContextHolder::class)->get() ?? throw new AuthzException('permission_denied', 403);

        return ApiResponse::success($this->bl->listForCustomer($ctx, $id));
    }

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'in:uploaded,under_review,verified,rejected,superseded'], 'request_id' => ['sometimes', 'uuid'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->bl->staffList($d['status'] ?? null, $d['request_id'] ?? null, (int) ($d['limit'] ?? 50)));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->bl->staffShow($id));
    }

    public function startReview(Request $request, string $id): JsonResponse
    {
        return ApiResponse::success($this->bl->startReview((int) $request->user()->getKey(), $id));
    }

    public function verify(Request $request, string $id): JsonResponse
    {
        $max = (int) config('portak_sourcing.bl.max_containers');
        $d = $request->validate([
            'carrier' => ['required', 'string', 'min:2', 'max:100'], 'vessel' => ['sometimes', 'nullable', 'string', 'max:100'], 'voyage' => ['sometimes', 'nullable', 'string', 'max:60'],
            'port_of_loading' => ['sometimes', 'nullable', 'string', 'max:100'], 'port_of_discharge' => ['sometimes', 'nullable', 'string', 'max:100'],
            'etd' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'eta' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'consignee' => ['sometimes', 'nullable', 'string', 'max:150'],
            'containers' => ['sometimes', 'array', 'max:'.$max], 'containers.*.number' => ['required', 'string', 'regex:/^[A-Za-z]{4}[0-9]{7}$/'],
            'containers.*.type' => ['sometimes', 'nullable', 'string', 'max:20'], 'containers.*.seal' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);

        return ApiResponse::success($this->bl->verify((int) $request->user()->getKey(), $id, $d));
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);

        return ApiResponse::success($this->bl->reject((int) $request->user()->getKey(), $id, $d['reason']));
    }
}
