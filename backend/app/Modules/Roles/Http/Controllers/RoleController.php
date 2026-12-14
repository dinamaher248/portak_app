<?php

declare(strict_types=1);

namespace App\Modules\Roles\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Roles\Models\Permission;
use App\Modules\Roles\Models\Role;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Read-only. System roles and permissions are changed only by migrations/seeders. */
class RoleController extends Controller
{
    public function roles(): JsonResponse
    {
        return ApiResponse::success(Role::query()->with('permissions:id,key')->orderBy('id')->get()->map(fn (Role $r) => [
            'key' => $r->key, 'scope' => $r->scope, 'organization_type' => $r->organization_type,
            'permissions' => $r->permissions->pluck('key')->sort()->values()->all(),
        ])->all());
    }

    public function permissions(): JsonResponse
    {
        return ApiResponse::success(Permission::query()->orderBy('key')->get(['key', 'is_protected'])->map(fn (Permission $p) => [
            'key' => $p->key, 'is_protected' => (bool) $p->is_protected,
        ])->all());
    }
}
