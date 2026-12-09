<?php

declare(strict_types=1);

namespace App\Modules\Users\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Auth\Http\Resources\UserSummaryResource;
use App\Modules\Users\Http\Requests\CreateUserRequest;
use App\Modules\Users\Services\UserAdminService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Staff-side user administration. Responses never include OTP, token or password data. */
class UserController extends Controller
{
    public function __construct(private readonly UserAdminService $users)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $page = User::query()->orderBy('id')->paginate(min(max((int) $request->query('per_page', 25), 1), 100));

        return ApiResponse::success($page->getCollection()->map(fn (User $u) => $this->present($u, $request))->all(), null, 200, [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
        ]);
    }

    public function show(Request $request, User $user): JsonResponse
    {
        return ApiResponse::success($this->present($user, $request));
    }

    public function store(CreateUserRequest $request): JsonResponse
    {
        $user = $this->users->create(
            (string) $request->validated('phone'), (string) $request->validated('name'),
            $request->validated('locale'), $request->user()->getKey(), $request->validated('email'),
        );

        return ApiResponse::success($this->present($user, $request), __('api.authz.created'), 201);
    }

    public function suspend(Request $request, User $user): JsonResponse
    {
        return ApiResponse::success($this->present($this->users->suspend($user, $request->user()), $request), __('api.authz.updated'));
    }

    public function reactivate(Request $request, User $user): JsonResponse
    {
        return ApiResponse::success($this->present($this->users->reactivate($user, $request->user()), $request), __('api.authz.updated'));
    }

    /** @return array<string, mixed> */
    private function present(User $user, Request $request): array
    {
        return (new UserSummaryResource($user))->resolve($request) + [
            'email' => $user->email,
            'status' => $user->status,
            'phone_verified' => $user->phone_verified_at !== null,
            'email_verified' => $user->email_verified_at !== null,
        ];
    }
}
