<?php

declare(strict_types=1);

use App\Modules\Brokers\Http\Controllers\AdminClearanceController;
use App\Modules\Brokers\Http\Controllers\BrokerCaseController;
use App\Modules\Brokers\Http\Controllers\CustomerClearanceController;
use Illuminate\Support\Facades\Route;

/* Step 07. Customs clearance: staff (assignment, licences), the customs office (broker_app) and the customer (customer_app). */
Route::prefix('admin')->middleware(['auth:sanctum', 'token.audience:staff_dashboard', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('clearance-cases', [AdminClearanceController::class, 'index'])->middleware('permission:clearance.admin.read');
    Route::get('clearance-cases/{id}', [AdminClearanceController::class, 'show'])->middleware('permission:clearance.admin.read');
    Route::get('customs/licences', [AdminClearanceController::class, 'licences'])->middleware('permission:clearance.admin.read');

    Route::middleware('second_factor.verified')->group(function (): void {
        Route::post('clearance-cases/{id}/assign', [AdminClearanceController::class, 'assign'])->middleware('permission:clearance.admin.assign');
        Route::post('customs/licences', [AdminClearanceController::class, 'createLicence'])->middleware('permission:clearance.admin.licence');
        Route::put('customs/licences/{id}/status', [AdminClearanceController::class, 'licenceStatus'])->whereNumber('id')->middleware('permission:clearance.admin.licence');
    });
});

Route::prefix('broker')->middleware(['auth:sanctum', 'token.audience:broker_app', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('cases', [BrokerCaseController::class, 'index'])->middleware('permission:clearance.case.read');
    Route::get('cases/{id}', [BrokerCaseController::class, 'show'])->middleware('permission:clearance.case.read');
    Route::get('cases/{id}/tracking', [\App\Modules\Shipments\Http\Controllers\TrackingController::class, 'office'])->middleware('permission:clearance.case.read');
    Route::post('cases/{id}/documents/{documentId}/review', [BrokerCaseController::class, 'review'])->whereNumber('documentId')->middleware('permission:clearance.case.review');
    Route::post('cases/{id}/duties', [BrokerCaseController::class, 'duties'])->middleware('permission:clearance.case.clear');
    Route::post('cases/{id}/hold', [BrokerCaseController::class, 'hold'])->middleware('permission:clearance.case.clear');
    Route::post('cases/{id}/resume', [BrokerCaseController::class, 'resume'])->middleware('permission:clearance.case.clear');
    Route::post('cases/{id}/clear', [BrokerCaseController::class, 'clear'])->middleware('permission:clearance.case.clear');
});

Route::prefix('customer')->middleware(['auth:sanctum', 'token.audience:customer_app', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('shipments/{id}/clearance', [CustomerClearanceController::class, 'show']);
    Route::post('shipments/{id}/clearance/documents', [CustomerClearanceController::class, 'upload']);
});
