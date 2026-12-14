<?php

declare(strict_types=1);

use App\Modules\Audit\Http\Controllers\AuditLogController;
use Illuminate\Support\Facades\Route;

/*
| Audit trail: read-only, platform staff only (staff_dashboard audience + `audit.read`, D4-03). Same chain as the other
| admin routes; reads need no second factor, and there is deliberately no write route.
*/
Route::prefix('admin')->middleware(['auth:sanctum', 'token.audience:staff_dashboard', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit.read');
});
