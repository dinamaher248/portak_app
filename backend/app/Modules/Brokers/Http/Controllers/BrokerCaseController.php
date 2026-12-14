<?php

declare(strict_types=1);

namespace App\Modules\Brokers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Brokers\Services\ClearanceService;
use App\Support\Api\ApiResponse;
use App\Support\Api\ResolvesActing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Flutter ClearanceRepository: cases, reviewDocument, assessDuties, markCleared (customs office, broker_app). */
class BrokerCaseController extends Controller
{
    use ResolvesActing;

    public function __construct(private readonly ClearanceService $clearance)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'string', 'max:20'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->clearance->officeList($this->orgId(), $d['status'] ?? null, (int) ($d['limit'] ?? 50)));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->clearance->officeShow($this->orgId(), $id));
    }

    public function review(Request $request, string $id, int $documentId): JsonResponse
    {
        $d = $request->validate(['decision' => ['required', 'in:accept,reject'], 'reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:300']]);

        return ApiResponse::success($this->clearance->reviewDocument($this->uid(), $this->orgId(), $id, $documentId, $d['decision'] === 'accept', $d['reason'] ?? null));
    }

    public function duties(Request $request, string $id): JsonResponse
    {
        $max = (int) config('portak_clearance.max_duty_lines');
        $d = $request->validate([
            'currency' => ['required', 'string', 'size:3'], 'lines' => ['required', 'array', 'min:1', 'max:'.$max],
            'lines.*.label' => ['required', 'string', 'max:120'], 'lines.*.amount_minor' => ['required', 'integer', 'min:0', 'max:1000000000000'],
        ]);

        return ApiResponse::success($this->clearance->assessDuties($this->uid(), $this->orgId(), $id, strtoupper($d['currency']), $d['lines']));
    }

    public function hold(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']]);

        return ApiResponse::success($this->clearance->hold($this->uid(), $this->orgId(), $id, $d['reason']));
    }

    public function resume(string $id): JsonResponse
    {
        return ApiResponse::success($this->clearance->resume($this->uid(), $this->orgId(), $id));
    }

    public function clear(string $id): JsonResponse
    {
        return ApiResponse::success($this->clearance->clear($this->uid(), $this->orgId(), $id));
    }
}
