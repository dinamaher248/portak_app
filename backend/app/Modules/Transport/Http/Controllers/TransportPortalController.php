<?php

declare(strict_types=1);

namespace App\Modules\Transport\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Transport\Services\FleetService;
use App\Modules\Transport\Services\TransportJobService;
use App\Modules\Transport\Services\TripService;
use App\Support\Api\ApiResponse;
use App\Support\Api\ResolvesActing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Flutter TransportRepository, company side: fleet, offered jobs, accept/decline, assign driver + vehicle. */
class TransportPortalController extends Controller
{
    use ResolvesActing;

    public function __construct(private readonly FleetService $fleet, private readonly TransportJobService $jobs, private readonly TripService $trips)
    {
    }

    public function vehicles(): JsonResponse
    {
        return ApiResponse::success($this->fleet->vehicles($this->orgId()));
    }

    public function createVehicle(Request $request): JsonResponse
    {
        $d = $request->validate(['plate_number' => ['required', 'string', 'max:20'], 'type' => ['required', 'string', 'max:30'], 'capacity_kg' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000']]);

        return ApiResponse::success($this->fleet->createVehicle($this->uid(), $this->orgId(), $d), null, 201);
    }

    public function updateVehicle(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['type' => ['sometimes', 'string', 'max:30'], 'capacity_kg' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'], 'status' => ['sometimes', 'in:active,inactive']]);

        return ApiResponse::success($this->fleet->updateVehicle($this->uid(), $this->orgId(), $id, $d));
    }

    public function drivers(): JsonResponse
    {
        return ApiResponse::success($this->fleet->drivers($this->orgId()));
    }

    public function registerDriver(Request $request): JsonResponse
    {
        $d = $request->validate(['user_id' => ['required', 'integer', 'min:1'], 'licence_no' => ['sometimes', 'nullable', 'string', 'max:40'], 'licence_expiry' => ['sometimes', 'nullable', 'date']]);

        return ApiResponse::success($this->fleet->registerDriver($this->uid(), $this->orgId(), $d), null, 201);
    }

    public function updateDriver(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['licence_no' => ['sometimes', 'nullable', 'string', 'max:40'], 'licence_expiry' => ['sometimes', 'nullable', 'date'], 'status' => ['sometimes', 'in:active,inactive']]);

        return ApiResponse::success($this->fleet->updateDriver($this->uid(), $this->orgId(), $id, $d));
    }

    public function jobs(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'string', 'max:28']]);

        return ApiResponse::success($this->jobs->companyList($this->orgId(), $d['status'] ?? null));
    }

    public function job(string $id): JsonResponse
    {
        return ApiResponse::success($this->jobs->companyShow($this->orgId(), $id));
    }

    public function accept(string $id): JsonResponse
    {
        return ApiResponse::success($this->jobs->respond($this->uid(), $this->orgId(), $id, true, null));
    }

    public function decline(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:300']]);

        return ApiResponse::success($this->jobs->respond($this->uid(), $this->orgId(), $id, false, $d['reason'] ?? null));
    }

    public function assign(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['driver_id' => ['required', 'integer', 'min:1'], 'vehicle_id' => ['required', 'integer', 'min:1']]);

        return ApiResponse::success($this->trips->assign($this->uid(), $this->orgId(), $id, (int) $d['driver_id'], (int) $d['vehicle_id']), null, 201);
    }

    public function trips(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'string', 'max:24']]);

        return ApiResponse::success($this->trips->companyTrips($this->orgId(), $d['status'] ?? null));
    }
}
