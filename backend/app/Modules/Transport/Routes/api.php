<?php

declare(strict_types=1);

use App\Modules\Transport\Http\Controllers\AdminTransportController;
use App\Modules\Transport\Http\Controllers\TransportPortalController;
use Illuminate\Support\Facades\Route;

/* Step 07. Staff queue + offers (staff_dashboard); the transport company portal (transport_portal). */
Route::prefix('admin/transport')->middleware(['auth:sanctum', 'token.audience:staff_dashboard', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('jobs', [AdminTransportController::class, 'index'])->middleware('permission:transport.admin.read');
    Route::get('jobs/{id}', [AdminTransportController::class, 'show'])->middleware('permission:transport.admin.read');
    Route::get('settings', [AdminTransportController::class, 'settings'])->middleware('permission:transport.admin.read');

    Route::middleware('second_factor.verified')->group(function (): void {
        Route::post('jobs/{id}/offer', [AdminTransportController::class, 'offer'])->middleware('permission:transport.admin.offer');
        Route::post('jobs/{id}/withdraw-offer', [AdminTransportController::class, 'withdraw'])->middleware('permission:transport.admin.offer');
        Route::put('settings', [AdminTransportController::class, 'updateSettings'])->middleware('permission:transport.admin.settings');
    });
});

Route::prefix('transport')->middleware(['auth:sanctum', 'token.audience:transport_portal', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('vehicles', [TransportPortalController::class, 'vehicles'])->middleware('permission:transport.fleet.read');
    Route::post('vehicles', [TransportPortalController::class, 'createVehicle'])->middleware('permission:transport.fleet.manage');
    Route::put('vehicles/{id}', [TransportPortalController::class, 'updateVehicle'])->whereNumber('id')->middleware('permission:transport.fleet.manage');
    Route::get('drivers', [TransportPortalController::class, 'drivers'])->middleware('permission:transport.fleet.read');
    Route::post('drivers', [TransportPortalController::class, 'registerDriver'])->middleware('permission:transport.fleet.manage');
    Route::put('drivers/{id}', [TransportPortalController::class, 'updateDriver'])->whereNumber('id')->middleware('permission:transport.fleet.manage');

    Route::get('jobs', [TransportPortalController::class, 'jobs'])->middleware('permission:transport.job.read');
    Route::get('jobs/{id}', [TransportPortalController::class, 'job'])->middleware('permission:transport.job.read');
    Route::post('jobs/{id}/accept', [TransportPortalController::class, 'accept'])->middleware('permission:transport.job.respond');
    Route::post('jobs/{id}/decline', [TransportPortalController::class, 'decline'])->middleware('permission:transport.job.respond');
    Route::post('jobs/{id}/assign', [TransportPortalController::class, 'assign'])->middleware('permission:transport.trip.assign');
    Route::get('trips', [TransportPortalController::class, 'trips'])->middleware('permission:transport.job.read');
});
