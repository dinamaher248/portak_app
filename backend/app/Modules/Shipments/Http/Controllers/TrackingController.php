<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Roles\Authorization\ActingContextHolder;
use App\Modules\Roles\Support\AuthzException;
use App\Modules\Shipments\Services\ShipmentLifecycleService;
use App\Modules\Shipments\Services\TrackingService;
use App\Support\Api\ApiResponse;
use App\Support\Api\ResolvesActing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Flutter TrackingRepository: international tracking of a shipment (customer read, staff record, customs office read). */
class TrackingController extends Controller
{
    use ResolvesActing;

    public function __construct(private readonly TrackingService $tracking)
    {
    }

    public function customer(string $id): JsonResponse
    {
        $ctx = app(ActingContextHolder::class)->get() ?? throw new AuthzException('permission_denied', 403);

        return ApiResponse::success($this->tracking->forCustomer($ctx, $id));
    }

    public function staff(string $id): JsonResponse
    {
        return ApiResponse::success($this->tracking->forStaff($id));
    }

    public function office(string $id): JsonResponse
    {
        return ApiResponse::success($this->tracking->forOffice($this->orgId(), $id));
    }

    public function record(Request $request, string $id): JsonResponse
    {
        $d = $request->validate([
            'type' => ['required', 'in:'.implode(',', (array) config('portak_sourcing.tracking.types'))], 'occurred_at' => ['required', 'date'],
            'location' => ['sometimes', 'nullable', 'string', 'max:150'], 'eta' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'note' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]);

        return ApiResponse::success($this->tracking->record((int) $request->user()->getKey(), $id, $d), null, 201);
    }
}
