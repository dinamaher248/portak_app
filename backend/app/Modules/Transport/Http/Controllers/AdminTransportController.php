<?php

declare(strict_types=1);

namespace App\Modules\Transport\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Transport\Services\TransportJobService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Staff: the transport queue, targeted offers and the assignment-deadline setting. */
class AdminTransportController extends Controller
{
    public function __construct(private readonly TransportJobService $jobs)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'string', 'max:28'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->jobs->staffList($d['status'] ?? null, (int) ($d['limit'] ?? 50)));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->jobs->staffShow($id));
    }

    public function offer(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['organization_id' => ['required', 'integer', 'min:1']]);

        return ApiResponse::success($this->jobs->offer((int) $request->user()->getKey(), $id, (int) $d['organization_id']));
    }

    public function withdraw(Request $request, string $id): JsonResponse
    {
        return ApiResponse::success($this->jobs->withdraw((int) $request->user()->getKey(), $id));
    }

    public function settings(): JsonResponse
    {
        return ApiResponse::success($this->jobs->settings());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $d = $request->validate(['driver_assignment_minutes' => ['required', 'integer', 'min:1', 'max:10080']]);

        return ApiResponse::success($this->jobs->updateSettings((int) $request->user()->getKey(), (int) $d['driver_assignment_minutes']));
    }
}
