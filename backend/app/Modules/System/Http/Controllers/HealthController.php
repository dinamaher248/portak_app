<?php

declare(strict_types=1);

namespace App\Modules\System\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\System\Http\Resources\HealthResource;
use App\Modules\System\Services\HealthCheckService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function __construct(private readonly HealthCheckService $health)
    {
    }

    /** Liveness: the process is up. Does not touch the database. */
    public function live(): JsonResponse
    {
        return ApiResponse::success(
            HealthResource::make($this->health->liveness()),
            __('api.health.live'),
        );
    }

    /** Readiness: dependencies (PostgreSQL) are reachable. 503 when not. */
    public function ready(): JsonResponse
    {
        $report = $this->health->readiness();
        $resource = HealthResource::make($report);

        if ($report['status'] !== 'ok') {
            return ApiResponse::error(__('api.health.not_ready'), 503, null, 'service_unavailable', $resource);
        }

        return ApiResponse::success($resource, __('api.health.ready'));
    }
}
