<?php

declare(strict_types=1);

namespace App\Modules\Drivers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Transport\Services\TripService;
use App\Support\Api\ApiResponse;
use App\Support\Api\ResolvesActing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Flutter TripRepository + TransportRepository.driverRespond: the signed-in driver's own trips only. */
class DriverTripController extends Controller
{
    use ResolvesActing;

    public function __construct(private readonly TripService $trips)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'string', 'max:24']]);

        return ApiResponse::success($this->trips->driverTrips($this->uid(), $d['status'] ?? null));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->trips->driverTrip($this->uid(), $id));
    }

    public function accept(string $id): JsonResponse
    {
        return ApiResponse::success($this->trips->respond($this->uid(), $id, true, null));
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:300']]);

        return ApiResponse::success($this->trips->respond($this->uid(), $id, false, $d['reason'] ?? null));
    }

    public function start(string $id): JsonResponse
    {
        return ApiResponse::success($this->trips->start($this->uid(), $id));
    }

    public function deliver(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['recipient_name' => ['required', 'string', 'min:2', 'max:120'], 'note' => ['sometimes', 'nullable', 'string', 'max:500'], 'proof_file_id' => ['sometimes', 'nullable', 'uuid']]);

        return ApiResponse::success($this->trips->deliver($this->uid(), $id, $d['recipient_name'], $d['note'] ?? null, $d['proof_file_id'] ?? null));
    }
}
