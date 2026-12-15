<?php

declare(strict_types=1);

use App\Modules\Wallet\Http\Controllers\CustomerWalletController;
use Illuminate\Support\Facades\Route;

/*
| Step 08. The customer's wallet. There is deliberately NO staff route that approves a deduction or edits the ledger
| (docs/13). Staff-side money (deposits, refunds, settlements) lives in the Finance module.
*/
Route::prefix('customer')->middleware(['auth:sanctum', 'token.audience:customer_app', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('wallet', [CustomerWalletController::class, 'show']);
    Route::get('wallet/ledger', [CustomerWalletController::class, 'ledger']);
    Route::get('wallet/deduction-requests', [CustomerWalletController::class, 'requests']);
    Route::get('wallet/deduction-requests/{id}', [CustomerWalletController::class, 'request']);
    Route::post('wallet/deduction-requests/{id}/otp', [CustomerWalletController::class, 'otp'])->middleware('throttle:5,1');
    Route::post('wallet/deduction-requests/{id}/approve', [CustomerWalletController::class, 'approve'])->middleware('throttle:10,1');
    Route::post('wallet/deduction-requests/{id}/reject', [CustomerWalletController::class, 'reject']);
});
