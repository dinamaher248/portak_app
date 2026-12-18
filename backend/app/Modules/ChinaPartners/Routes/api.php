<?php

declare(strict_types=1);

use App\Modules\ChinaPartners\Http\Controllers\AdminSourcingController;
use App\Modules\ChinaPartners\Http\Controllers\PartnerJobController;
use Illuminate\Support\Facades\Route;

/* Step 09. Path 1 sourcing: staff (assign, ask, adopt) and the China Partner portal (china_partner_portal). */
Route::prefix('admin')->middleware(['auth:sanctum', 'token.audience:staff_dashboard', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('china-partners', [AdminSourcingController::class, 'partners'])->middleware('permission:sourcing.admin.read');
    Route::get('sourcing', [AdminSourcingController::class, 'index'])->middleware('permission:sourcing.admin.read');
    Route::get('shipment-requests/{id}/sourcing', [AdminSourcingController::class, 'show'])->middleware('permission:sourcing.admin.read');

    Route::middleware('second_factor.verified')->group(function (): void {
        Route::post('shipment-requests/{id}/sourcing/assign', [AdminSourcingController::class, 'assign'])->middleware('permission:sourcing.admin.manage');
        Route::post('shipment-requests/{id}/sourcing/withdraw', [AdminSourcingController::class, 'withdraw'])->middleware('permission:sourcing.admin.manage');
        Route::post('shipment-requests/{id}/sourcing/refresh-spec', [AdminSourcingController::class, 'refreshSpec'])->middleware('permission:sourcing.admin.manage');
        Route::post('shipment-requests/{id}/sourcing/clarifications', [AdminSourcingController::class, 'ask'])->middleware('permission:sourcing.admin.manage');
        Route::post('shipment-requests/{id}/sourcing/adopt', [AdminSourcingController::class, 'adopt'])->middleware('permission:sourcing.admin.manage');
        Route::post('shipment-requests/{id}/sourcing/unadopt', [AdminSourcingController::class, 'unadopt'])->middleware('permission:sourcing.admin.manage');
    });
});

Route::prefix('china')->middleware(['auth:sanctum', 'token.audience:china_partner_portal', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('jobs', [PartnerJobController::class, 'index'])->middleware('permission:sourcing.job.read');
    Route::get('jobs/{id}', [PartnerJobController::class, 'show'])->middleware('permission:sourcing.job.read');
    Route::post('jobs/{id}/advance', [PartnerJobController::class, 'advance'])->middleware('permission:sourcing.job.respond');
    Route::post('jobs/{id}/decline', [PartnerJobController::class, 'decline'])->middleware('permission:sourcing.job.respond');
    Route::post('jobs/{id}/clarifications', [PartnerJobController::class, 'message'])->middleware('permission:sourcing.job.respond');
    Route::post('jobs/{id}/quotations', [PartnerJobController::class, 'quote'])->middleware('permission:sourcing.job.respond');
});
