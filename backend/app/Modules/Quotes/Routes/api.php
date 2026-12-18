<?php

declare(strict_types=1);

use App\Modules\Quotes\Http\Controllers\AdminQuoteController;
use App\Modules\Quotes\Http\Controllers\CustomerQuoteController;
use Illuminate\Support\Facades\Route;

/* Step 06. The customer decides issued quotes; staff draft, issue and manage fee rules. */
Route::prefix('customer')->middleware(['auth:sanctum', 'token.audience:customer_app', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('quotes/{id}', [CustomerQuoteController::class, 'show']);
    Route::post('quotes/{id}/accept', [CustomerQuoteController::class, 'accept']);
    Route::post('quotes/{id}/reject', [CustomerQuoteController::class, 'reject']);
});

Route::prefix('admin')->middleware(['auth:sanctum', 'token.audience:staff_dashboard', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('quotes/{id}', [AdminQuoteController::class, 'show'])->middleware('permission:shipments.request.read');
    Route::get('fee-rules', [AdminQuoteController::class, 'rules'])->middleware('permission:quotes.fee_rule.read');

    Route::middleware('second_factor.verified')->group(function (): void {
        Route::post('shipment-requests/{requestId}/quotes', [AdminQuoteController::class, 'newVersion'])->middleware('permission:quotes.quote.manage');
        Route::put('quotes/{id}/lines', [AdminQuoteController::class, 'replaceLines'])->middleware('permission:quotes.quote.manage');
        Route::post('quotes/{id}/lines', [AdminQuoteController::class, 'appendLines'])->middleware('permission:quotes.quote.manage');
        Route::post('quotes/{id}/rebuild', [AdminQuoteController::class, 'rebuild'])->middleware('permission:quotes.quote.manage');
        Route::post('quotes/{id}/issue', [AdminQuoteController::class, 'issue'])->middleware('permission:quotes.quote.issue');
        Route::post('quotes/{id}/withdraw', [AdminQuoteController::class, 'withdraw'])->middleware('permission:quotes.quote.issue');

        Route::post('fee-rules', [AdminQuoteController::class, 'storeRule'])->middleware('permission:quotes.fee_rule.manage');
        Route::patch('fee-rules/{rule}', [AdminQuoteController::class, 'updateRule'])->whereNumber('rule')->middleware('permission:quotes.fee_rule.manage');
        Route::post('fee-rules/{rule}/status', [AdminQuoteController::class, 'ruleStatus'])->whereNumber('rule')->middleware('permission:quotes.fee_rule.manage');
    });
});
