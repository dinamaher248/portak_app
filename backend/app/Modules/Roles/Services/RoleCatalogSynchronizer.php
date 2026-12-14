<?php

declare(strict_types=1);

namespace App\Modules\Roles\Services;

use App\Modules\Roles\Models\Permission;
use App\Modules\Roles\Models\Role;
use Illuminate\Support\Facades\DB;

/** Idempotently makes the roles/permissions tables match config/portak_authorization.php. */
final class RoleCatalogSynchronizer
{
    public function sync(): void
    {
        DB::transaction(function (): void {
            $permissionIds = [];
            foreach ((array) config('portak_authorization.permissions') as $key => $protected) {
                $permission = Permission::query()->updateOrCreate(['key' => $key], ['is_protected' => (bool) $protected]);
                $permissionIds[$key] = $permission->getKey();
            }

            foreach ((array) config('portak_authorization.roles') as $key => [$scope, $type]) {
                $role = Role::query()->updateOrCreate(['key' => $key], ['scope' => $scope, 'organization_type' => $type, 'is_system' => true]);
                $wanted = array_map(
                    fn (string $p): int => $permissionIds[$p] ?? throw new \LogicException("Unknown permission $p for role $key"),
                    (array) (config('portak_authorization.role_permissions')[$key] ?? []),
                );
                $role->permissions()->sync($wanted);
            }
        });
    }
}
