<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organizations\Http\Requests\OrganizationRequest;
use App\Modules\Organizations\Http\Resources\OrganizationResource;
use App\Modules\Organizations\Models\Organization;
use App\Modules\Organizations\Services\OrganizationService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Staff administration of organisations (platform context; every route declares its permission). */
class OrganizationController extends Controller
{
    public function __construct(private readonly OrganizationService $organizations)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $page = Organization::query()
            ->when($request->query('type'), fn ($q, $v) => $q->where('type', (string) $v))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', (string) $v))
            ->orderBy('id')->paginate(min(max((int) $request->query('per_page', 25), 1), 100));

        return ApiResponse::success(OrganizationResource::collection($page->items())->resolve($request), null, 200, [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
        ]);
    }

    public function show(Request $request, Organization $organization): JsonResponse
    {
        return ApiResponse::success((new OrganizationResource($organization))->resolve($request));
    }

    public function store(OrganizationRequest $request): JsonResponse
    {
        $organization = $this->organizations->create($request->validated(), $request->user()->getKey());

        return ApiResponse::success((new OrganizationResource($organization))->resolve($request), __('api.authz.created'), 201);
    }

    public function update(OrganizationRequest $request, Organization $organization): JsonResponse
    {
        $organization = $this->organizations->update($organization, $request->validated(), $request->user()->getKey());

        return ApiResponse::success((new OrganizationResource($organization))->resolve($request), __('api.authz.updated'));
    }

    public function activate(Request $request, Organization $organization): JsonResponse
    {
        return $this->transition($request, $organization, 'active');
    }

    public function suspend(Request $request, Organization $organization): JsonResponse
    {
        return $this->transition($request, $organization, 'suspended');
    }

    public function close(Request $request, Organization $organization): JsonResponse
    {
        return $this->transition($request, $organization, 'closed');
    }

    private function transition(Request $request, Organization $organization, string $to): JsonResponse
    {
        $organization = $this->organizations->transition($organization, $to, $request->user()->getKey());

        return ApiResponse::success((new OrganizationResource($organization))->resolve($request), __('api.authz.updated'));
    }
}
