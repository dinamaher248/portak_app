<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Roles\Authorization\ActingContextHolder;
use App\Modules\Roles\Support\AuthzException;
use App\Modules\Shipments\Services\ShipmentLifecycleService;
use App\Modules\Shipments\Support\Ownership;
use App\Support\Api\ApiDomainException;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Flutter TrackingRepository: `shipments` and `shipment`. Read-only for customers. */
class CustomerShipmentController extends Controller
{
    public function __construct(private readonly ShipmentLifecycleService $lifecycle, private readonly ActingContextHolder $holder)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'string', 'max:24'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $ctx = $this->holder->get() ?? throw new AuthzException('permission_denied', 403);
        $rows = DB::table('shipments')->where('customer_id', $ctx->user->getKey())->when($d['status'] ?? null, fn ($q, $v) => $q->where('status', (string) $v))
            ->orderByDesc('created_at')->limit((int) ($d['limit'] ?? 50))->pluck('id');

        return ApiResponse::success($this->lifecycle->showMany($rows->map(fn ($id): string => (string) $id)->all()));
    }

    public function show(string $id): JsonResponse
    {
        $ctx = $this->holder->get() ?? throw new AuthzException('permission_denied', 403);
        $row = Str::isUuid($id) ? DB::table('shipments')->where('id', $id)->first() : null;
        if ($row === null || ! Ownership::allows($row, $ctx)) {
            throw new ApiDomainException('shipment_not_found', 404, __('api.shipments.shipment_not_found'));
        }

        return ApiResponse::success($this->lifecycle->show($id));
    }
}
