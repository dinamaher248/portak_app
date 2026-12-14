<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Auth\Support\Phone;
use App\Modules\Organizations\Http\Resources\MembershipResource;
use App\Modules\Organizations\Models\OrganizationMembership;
use App\Modules\Organizations\Services\MembershipService;
use App\Modules\Roles\Authorization\ActingContext;
use App\Modules\Roles\Authorization\ActingContextHolder;
use App\Modules\Roles\Support\AuthzException;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Organisation-side management of EXISTING members (D3-06). Every lookup is scoped to the acting organisation, so a
 * foreign id is a 404 (and RLS refuses it independently). Nobody is invited or created here (O47/O38 are open).
 */
class OrgMemberController extends Controller
{
    public function __construct(
        private readonly MembershipService $memberships,
        private readonly ActingContextHolder $holder,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $context = $this->context();
        $page = OrganizationMembership::query()->with('role')
            ->where('organization_id', $context->organization->getKey())->orderBy('id')
            ->paginate(min(max((int) $request->query('per_page', 25), 1), 100));

        $users = User::query()->whereIn('id', collect($page->items())->pluck('user_id'))->get()->keyBy('id');

        $rows = collect($page->items())->map(fn (OrganizationMembership $m): array => [
            'id' => $m->id,
            'user_id' => $m->user_id,
            'name' => $users[$m->user_id]->name ?? null,
            'phone' => isset($users[$m->user_id]->phone) ? Phone::mask((string) $users[$m->user_id]->phone) : null,
            'role' => $m->role->key ?? null,
            'status' => $m->status,
            'created_at' => $m->created_at?->toIso8601String(),
        ])->values()->all();

        return ApiResponse::success($rows, null, 200, [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
        ]);
    }

    public function suspend(Request $request, int $membership): JsonResponse
    {
        return $this->respond($request, $this->memberships->suspend($this->find($membership), $this->context()));
    }

    public function reactivate(Request $request, int $membership): JsonResponse
    {
        return $this->respond($request, $this->memberships->reactivate($this->find($membership), $this->context()));
    }

    public function destroy(Request $request, int $membership): JsonResponse
    {
        return $this->respond($request, $this->memberships->revoke($this->find($membership), $this->context(), $request->input('reason')));
    }

    public function changeRole(Request $request, int $membership): JsonResponse
    {
        $data = $request->validate(['role_key' => ['required', 'string', 'max:64']]);

        return $this->respond($request, $this->memberships->changeRole($this->find($membership), $data['role_key'], $this->context()));
    }

    private function find(int $id): OrganizationMembership
    {
        return OrganizationMembership::query()
            ->where('organization_id', $this->context()->organization->getKey())->whereKey($id)->first()
            ?? throw new AuthzException('membership_not_found', 404);
    }

    private function respond(Request $request, OrganizationMembership $membership): JsonResponse
    {
        return ApiResponse::success((new MembershipResource($membership->load('role')))->resolve($request), __('api.authz.updated'));
    }

    private function context(): ActingContext
    {
        $context = $this->holder->get();

        return ($context !== null && $context->organization !== null) ? $context : throw new AuthzException('organization_context_required', 403);
    }
}
