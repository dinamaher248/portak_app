<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Organizations\Http\Requests\GrantMembershipRequest;
use App\Modules\Organizations\Http\Resources\MembershipResource;
use App\Modules\Organizations\Models\Organization;
use App\Modules\Organizations\Models\OrganizationMembership;
use App\Modules\Organizations\Services\MembershipService;
use App\Modules\Roles\Authorization\ActingContextHolder;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Staff administration of memberships. MembershipService re-checks the exact permission per role scope. */
class MembershipController extends Controller
{
    public function __construct(
        private readonly MembershipService $memberships,
        private readonly ActingContextHolder $holder,
    ) {
    }

    public function index(Request $request, Organization $organization): JsonResponse
    {
        $page = OrganizationMembership::query()->with('role')->where('organization_id', $organization->getKey())
            ->orderBy('id')->paginate(min(max((int) $request->query('per_page', 25), 1), 100));

        return ApiResponse::success(MembershipResource::collection($page->items())->resolve($request), null, 200, [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
        ]);
    }

    public function storeForOrganization(GrantMembershipRequest $request, Organization $organization): JsonResponse
    {
        return $this->grant($request, $organization);
    }

    /** Platform- and customer-scope grants (no organisation). */
    public function store(GrantMembershipRequest $request): JsonResponse
    {
        return $this->grant($request, null);
    }

    public function suspend(Request $request, OrganizationMembership $membership): JsonResponse
    {
        return $this->respond($request, $this->memberships->suspend($membership, $this->context()));
    }

    public function reactivate(Request $request, OrganizationMembership $membership): JsonResponse
    {
        return $this->respond($request, $this->memberships->reactivate($membership, $this->context()));
    }

    public function destroy(Request $request, OrganizationMembership $membership): JsonResponse
    {
        return $this->respond($request, $this->memberships->revoke($membership, $this->context(), $request->input('reason')));
    }

    private function grant(GrantMembershipRequest $request, ?Organization $organization): JsonResponse
    {
        $membership = $this->memberships->grant(
            User::query()->findOrFail($request->validated('user_id')),
            (string) $request->validated('role_key'),
            $organization,
            $this->context(),
        );

        return ApiResponse::success((new MembershipResource($membership->load('role')))->resolve($request), __('api.authz.created'), 201);
    }

    private function respond(Request $request, OrganizationMembership $membership): JsonResponse
    {
        return ApiResponse::success((new MembershipResource($membership->load('role')))->resolve($request), __('api.authz.updated'));
    }

    private function context(): \App\Modules\Roles\Authorization\ActingContext
    {
        return $this->holder->get() ?? abort(403);
    }
}
