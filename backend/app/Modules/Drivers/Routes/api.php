<?php

declare(strict_types=1);

use App\Modules\Drivers\Http\Controllers\DriverTripController;
use Illuminate\Support\Facades\Route;

/* Step 07. The driver app (driver_app): a driver sees and answers only their own trips. */
Route::prefix('driver')->middleware(['auth:sanctum', 'token.audience:driver_app', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('trips', [DriverTripController::class, 'index'])->middleware('permission:driver.trip.read');
    Route::get('trips/{id}', [DriverTripController::class, 'show'])->middleware('permission:driver.trip.read');
    Route::post('trips/{id}/accept', [DriverTripController::class, 'accept'])->middleware('permission:driver.trip.respond');
    Route::post('trips/{id}/reject', [DriverTripController::class, 'reject'])->middleware('permission:driver.trip.respond');
    Route::post('trips/{id}/start', [DriverTripController::class, 'start'])->middleware('permission:driver.trip.execute');
    Route::post('trips/{id}/deliver', [DriverTripController::class, 'deliver'])->middleware('permission:driver.trip.execute');
});
