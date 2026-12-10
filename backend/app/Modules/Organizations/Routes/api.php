<?php

declare(strict_types=1);

use App\Modules\Organizations\Http\Controllers\MembershipController;
use App\Modules\Organizations\Http\Controllers\OrganizationController;
use App\Modules\Organizations\Http\Controllers\OrgMemberController;
use App\Modules\Roles\Http\Controllers\RoleController;
use App\Modules\Users\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
| Staff administration (audience staff_dashboard, platform context). Chain order matters:
| token.audience -> account.active -> rls.session -> acting.organization -> [second_factor.verified] -> permission.
| Every mutation requires a VERIFIED second factor (D-06); in production this fails closed until O17 picks a method.
*/
Route::prefix('admin')->middleware(['auth:sanctum', 'token.audience:staff_dashboard', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    // Organisations
    Route::get('organizations', [OrganizationController::class, 'index'])->middleware('permission:organizations.organization.read');
    Route::get('organizations/{organization}', [OrganizationController::class, 'show'])->whereNumber('organization')->middleware('permission:organizations.organization.read');
    Route::get('organizations/{organization}/memberships', [MembershipController::class, 'index'])->whereNumber('organization')->middleware('permission:organizations.membership.read');

    Route::middleware('second_factor.verified')->group(function (): void {
        Route::post('organizations', [OrganizationController::class, 'store'])->middleware('permission:organizations.organization.create');
        Route::patch('organizations/{organization}', [OrganizationController::class, 'update'])->whereNumber('organization')->middleware('permission:organizations.organization.update');
        Route::post('organizations/{organization}/activate', [OrganizationController::class, 'activate'])->whereNumber('organization')->middleware('permission:organizations.organization.update');
        Route::post('organizations/{organization}/suspend', [OrganizationController::class, 'suspend'])->whereNumber('organization')->middleware('permission:organizations.organization.suspend');
        Route::post('organizations/{organization}/close', [OrganizationController::class, 'close'])->whereNumber('organization')->middleware('permission:organizations.organization.suspend');

        // Memberships: MembershipService enforces the exact permission by role scope (platform vs organisation/customer).
        Route::post('organizations/{organization}/memberships', [MembershipController::class, 'storeForOrganization'])->whereNumber('organization')->middleware('permission:organizations.membership.grant');
        Route::post('memberships', [MembershipController::class, 'store']);
        Route::post('memberships/{membership}/suspend', [MembershipController::class, 'suspend'])->whereNumber('membership');
        Route::post('memberships/{membership}/reactivate', [MembershipController::class, 'reactivate'])->whereNumber('membership');
        Route::delete('memberships/{membership}', [MembershipController::class, 'destroy'])->whereNumber('membership');

        // Users
        Route::post('users', [UserController::class, 'store'])->middleware('permission:users.user.create');
        Route::post('users/{user}/suspend', [UserController::class, 'suspend'])->whereNumber('user')->middleware('permission:users.user.suspend');
        Route::post('users/{user}/reactivate', [UserController::class, 'reactivate'])->whereNumber('user')->middleware('permission:users.user.suspend');
    });

    Route::get('users', [UserController::class, 'index'])->middleware('permission:users.user.read');
    Route::get('users/{user}', [UserController::class, 'show'])->whereNumber('user')->middleware('permission:users.user.read');

    // Roles (read-only)
    Route::get('roles', [RoleController::class, 'roles'])->middleware('permission:roles.role.read');
    Route::get('permissions', [RoleController::class, 'permissions'])->middleware('permission:roles.permission.read');
});

/*
| Organisation-side management of EXISTING members (Step 03, D3-06). Audience is derived from the acting organisation;
| the permission (org.member.*) is held only by the organisation owner role. No invitations here (O47/O38 open).
*/
Route::prefix('org')->middleware(['auth:sanctum', 'token.audience', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('members', [OrgMemberController::class, 'index'])->middleware('permission:org.member.read');
    Route::post('members/{membership}/suspend', [OrgMemberController::class, 'suspend'])->whereNumber('membership')->middleware('permission:org.member.manage');
    Route::post('members/{membership}/reactivate', [OrgMemberController::class, 'reactivate'])->whereNumber('membership')->middleware('permission:org.member.manage');
    Route::delete('members/{membership}', [OrgMemberController::class, 'destroy'])->whereNumber('membership')->middleware('permission:org.member.manage');
    Route::put('members/{membership}/role', [OrgMemberController::class, 'changeRole'])->whereNumber('membership')->middleware('permission:org.member.manage');
});
