<?php

declare(strict_types=1);

namespace App\Modules\Brokers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Brokers\Services\ClearanceService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Staff: clearance queue, office assignment and customs licences. */
class AdminClearanceController extends Controller
{
    public function __construct(private readonly ClearanceService $clearance)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'string', 'max:20'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->clearance->staffList($d['status'] ?? null, (int) ($d['limit'] ?? 50)));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->clearance->staffShow($id));
    }

    public function assign(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['organization_id' => ['required', 'integer', 'min:1']]);

        return ApiResponse::success($this->clearance->assign((int) $request->user()->getKey(), $id, (int) $d['organization_id']));
    }

    public function licences(Request $request): JsonResponse
    {
        $d = $request->validate(['organization_id' => ['sometimes', 'integer', 'min:1']]);

        return ApiResponse::success($this->clearance->licences($d['organization_id'] ?? null));
    }

    public function createLicence(Request $request): JsonResponse
    {
        $d = $request->validate([
            'organization_id' => ['required', 'integer', 'min:1'], 'holder_user_id' => ['required', 'integer', 'exists:users,id'], 'licence_no' => ['required', 'string', 'max:60'],
            'issuing_authority' => ['required', 'string', 'max:120'], 'country_code' => ['required', 'string', 'size:2', 'exists:countries,code'],
            'valid_from' => ['required', 'date'], 'valid_to' => ['required', 'date', 'after_or_equal:valid_from'], 'source' => ['sometimes', 'in:own,rented,internal'],
        ]);

        return ApiResponse::success($this->clearance->createLicence((int) $request->user()->getKey(), $d), null, 201);
    }

    public function licenceStatus(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['status' => ['required', 'in:active,suspended,expired']]);

        return ApiResponse::success($this->clearance->setLicenceStatus((int) $request->user()->getKey(), $id, $d['status']));
    }
}
