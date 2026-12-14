<?php

declare(strict_types=1);

namespace App\Modules\Brokers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Brokers\Services\ClearanceService;
use App\Modules\Shipments\Support\Ownership;
use App\Support\Api\ApiDomainException;
use App\Support\Api\ApiResponse;
use App\Support\Api\ResolvesActing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The customer's side of clearance: follow the case and attach documents (files are uploaded via /files, purpose clearance_document). */
class CustomerClearanceController extends Controller
{
    use ResolvesActing;

    public function __construct(private readonly ClearanceService $clearance)
    {
    }

    public function show(string $id): JsonResponse
    {
        $this->own($id);

        return ApiResponse::success($this->clearance->forShipment($id) ?? throw new ApiDomainException('case_not_found', 404, __('api.clearance.case_not_found')));
    }

    public function upload(Request $request, string $id): JsonResponse
    {
        $this->own($id);
        $d = $request->validate(['kind' => ['required', 'string', 'in:'.implode(',', (array) config('portak_clearance.document_kinds'))], 'file_id' => ['required', 'uuid']]);

        return ApiResponse::success($this->clearance->uploadDocument($this->uid(), $id, $d['kind'], $d['file_id']), null, 201);
    }

    private function own(string $shipmentId): void
    {
        $row = Str::isUuid($shipmentId) ? DB::table('shipments')->where('id', $shipmentId)->first() : null;
        if ($row === null || ! Ownership::allows($row, $this->ctx())) {
            throw new ApiDomainException('shipment_not_found', 404, __('api.shipments.shipment_not_found'));
        }
    }
}
