<?php

declare(strict_types=1);

use App\Modules\Services\Http\Controllers\CustomerCatalogueController;
use App\Modules\Services\Http\Controllers\ServiceAdminController;
use Illuminate\Support\Facades\Route;

/* Step 05. Customer reads of the catalogue (customer_app) and staff management (staff_dashboard). */
Route::prefix('customer')->middleware(['auth:sanctum', 'token.audience:customer_app', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('services', [CustomerCatalogueController::class, 'services']);
    Route::get('import-paths', [CustomerCatalogueController::class, 'importPaths']);
    Route::get('services/{service}/form', [CustomerCatalogueController::class, 'form'])->where('service', '[a-z][a-z0-9_]{1,59}');
});

Route::prefix('admin')->middleware(['auth:sanctum', 'token.audience:staff_dashboard', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('services', [ServiceAdminController::class, 'index'])->middleware('permission:services.service.read');

    Route::middleware('second_factor.verified')->group(function (): void {
        Route::post('services', [ServiceAdminController::class, 'store'])->middleware('permission:services.service.manage');
        Route::patch('services/{service}', [ServiceAdminController::class, 'update'])->whereNumber('service')->middleware('permission:services.service.manage');
        Route::post('services/{service}/activate', [ServiceAdminController::class, 'activate'])->whereNumber('service')->middleware('permission:services.service.manage');
        Route::post('services/{service}/retire', [ServiceAdminController::class, 'retire'])->whereNumber('service')->middleware('permission:services.service.manage');
        Route::put('services/{service}/form', [ServiceAdminController::class, 'bindForm'])->whereNumber('service')->middleware('permission:services.service.manage');
        Route::put('services/{service}/paths/{path}', [ServiceAdminController::class, 'setPath'])->whereNumber('service')->middleware('permission:services.service.manage');
    });
});
