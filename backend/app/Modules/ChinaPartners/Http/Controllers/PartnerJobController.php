<?php

declare(strict_types=1);

namespace App\Modules\ChinaPartners\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ChinaPartners\Services\SourcingService;
use App\Support\Api\ApiResponse;
use App\Support\Api\ResolvesActing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Flutter PartnerJobsRepository (China): jobs, advance (= accept), decline; plus clarifications and quotations. */
class PartnerJobController extends Controller
{
    use ResolvesActing;

    public function __construct(private readonly SourcingService $sourcing)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'in:offered,accepted,quoted,declined,withdrawn,closed'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->sourcing->jobs($this->orgId(), $d['status'] ?? null, (int) ($d['limit'] ?? 50)));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->sourcing->jobShow($this->orgId(), $id));
    }

    public function advance(string $id): JsonResponse
    {
        return ApiResponse::success($this->sourcing->accept($this->uid(), $this->orgId(), $id));
    }

    public function decline(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);

        return ApiResponse::success($this->sourcing->decline($this->uid(), $this->orgId(), $id, $d['reason']));
    }

    public function message(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['message' => ['required', 'string', 'min:2', 'max:'.config('portak_sourcing.clarification.max_length')]]);

        return ApiResponse::success($this->sourcing->partnerMessage($this->uid(), $this->orgId(), $id, $d['message']), null, 201);
    }

    public function quote(Request $request, string $id): JsonResponse
    {
        $q = (array) config('portak_sourcing.quotation');
        $d = $request->validate([
            'currency' => ['required', 'string', 'size:3'], 'valid_until' => ['required', 'date_format:Y-m-d'],
            'lead_time_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.$q['max_lead_time_days']], 'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:'.$q['max_items']], 'items.*.kind' => ['required', 'in:goods,delivery,other'],
            'items.*.description' => ['required', 'string', 'min:2', 'max:200'], 'items.*.amount_minor' => ['required', 'integer', 'min:0', 'max:1000000000000'],
        ]);

        return ApiResponse::success($this->sourcing->submitQuotation($this->uid(), $this->orgId(), $id, $d), null, 201);
    }
}
