<?php

declare(strict_types=1);

use App\Modules\Shipments\Http\Controllers\AdminShipmentController;
use App\Modules\Shipments\Http\Controllers\BillOfLadingController;
use App\Modules\Shipments\Http\Controllers\TrackingController;
use App\Modules\Shipments\Http\Controllers\CustomerShipmentController;
use App\Modules\Shipments\Http\Controllers\CustomerShipmentRequestController;
use Illuminate\Support\Facades\Route;

/* Step 06. Customer requests and shipments (customer_app); staff review and lifecycle (staff_dashboard, mutations need a verified second factor). */
Route::prefix('customer')->middleware(['auth:sanctum', 'token.audience:customer_app', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('shipment-requests', [CustomerShipmentRequestController::class, 'index']);
    Route::post('shipment-requests', [CustomerShipmentRequestController::class, 'store']);
    Route::get('shipment-requests/{id}', [CustomerShipmentRequestController::class, 'show']);
    Route::put('shipment-requests/{id}/services', [CustomerShipmentRequestController::class, 'services']);
    Route::put('shipment-requests/{id}/forms', [CustomerShipmentRequestController::class, 'attachForm']);
    Route::post('shipment-requests/{id}/submit', [CustomerShipmentRequestController::class, 'submit']);
    Route::post('shipment-requests/{id}/cancel', [CustomerShipmentRequestController::class, 'cancel']);
    Route::get('shipment-requests/{id}/quotes', [CustomerShipmentRequestController::class, 'quotes']);

    Route::get('shipment-requests/{id}/bill-of-lading', [BillOfLadingController::class, 'customerIndex']);
    Route::get('shipments/{id}/tracking', [TrackingController::class, 'customer']);

    Route::get('shipments', [CustomerShipmentController::class, 'index']);
    Route::get('shipments/{id}', [CustomerShipmentController::class, 'show']);
});

Route::prefix('admin')->middleware(['auth:sanctum', 'token.audience:staff_dashboard', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('shipment-requests', [AdminShipmentController::class, 'requests'])->middleware('permission:shipments.request.read');
    Route::get('shipment-requests/{id}', [AdminShipmentController::class, 'showRequest'])->middleware('permission:shipments.request.read');
    Route::get('shipments', [AdminShipmentController::class, 'shipments'])->middleware('permission:shipments.shipment.read');
    Route::get('shipments/{id}', [AdminShipmentController::class, 'showShipment'])->middleware('permission:shipments.shipment.read');

    Route::get('bills-of-lading', [BillOfLadingController::class, 'index'])->middleware('permission:bl.admin.read');
    Route::get('bills-of-lading/{id}', [BillOfLadingController::class, 'show'])->middleware('permission:bl.admin.read');
    Route::get('shipments/{id}/tracking', [TrackingController::class, 'staff'])->middleware('permission:shipments.shipment.read');

    Route::middleware('second_factor.verified')->group(function (): void {
        Route::post('bills-of-lading/{id}/start-review', [BillOfLadingController::class, 'startReview'])->middleware('permission:bl.admin.review');
        Route::post('bills-of-lading/{id}/verify', [BillOfLadingController::class, 'verify'])->middleware('permission:bl.admin.review');
        Route::post('bills-of-lading/{id}/reject', [BillOfLadingController::class, 'reject'])->middleware('permission:bl.admin.review');
        Route::post('shipments/{id}/tracking-events', [TrackingController::class, 'record'])->middleware('permission:shipments.tracking.record');
        Route::post('shipment-requests/{id}/request-info', [AdminShipmentController::class, 'requestInfo'])->middleware('permission:shipments.request.review');
        Route::post('shipment-requests/{id}/reject', [AdminShipmentController::class, 'rejectRequest'])->middleware('permission:shipments.request.review');
        Route::post('shipments/{id}/advance', [AdminShipmentController::class, 'advance'])->middleware('permission:shipments.shipment.advance');
        Route::post('shipments/{id}/cancel', [AdminShipmentController::class, 'cancel'])->middleware('permission:shipments.shipment.cancel');
    });
});
