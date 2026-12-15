<?php

declare(strict_types=1);

use App\Modules\Finance\Http\Controllers\AdminFinanceController;
use App\Modules\Finance\Http\Controllers\CustomerChargeController;
use App\Modules\Finance\Http\Controllers\TransportSettlementController;
use Illuminate\Support\Facades\Route;

/* Step 08. Charges (customer), deposits/refunds/settlements/summary (finance staff), own settlements (transport portal). */
Route::prefix('customer')->middleware(['auth:sanctum', 'token.audience:customer_app', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('charges', [CustomerChargeController::class, 'index']);
    Route::post('charges/{id}/approve', [CustomerChargeController::class, 'approve']);
    Route::post('charges/{id}/pay', [CustomerChargeController::class, 'pay']);
});

Route::prefix('admin')->middleware(['auth:sanctum', 'token.audience:staff_dashboard', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('wallets', [AdminFinanceController::class, 'wallets'])->middleware('permission:wallet.account.read');
    Route::get('wallets/{accountId}/ledger', [AdminFinanceController::class, 'walletLedger'])->whereNumber('accountId')->middleware('permission:wallet.account.read');

    Route::prefix('finance')->group(function (): void {
        Route::get('charges', [AdminFinanceController::class, 'charges'])->middleware('permission:finance.charge.read');
        Route::get('deposits', [AdminFinanceController::class, 'deposits'])->middleware('permission:wallet.account.read');
        Route::get('refund-requests', [AdminFinanceController::class, 'refunds'])->middleware('permission:finance.charge.read');
        Route::get('settlements', [AdminFinanceController::class, 'settlements'])->middleware('permission:finance.report.read');
        Route::get('settlements/{id}', [AdminFinanceController::class, 'settlement'])->middleware('permission:finance.report.read');
        Route::get('summary', [AdminFinanceController::class, 'summary'])->middleware('permission:finance.report.read');

        Route::middleware('second_factor.verified')->group(function (): void {
            Route::post('deposits', [AdminFinanceController::class, 'createDeposit'])->middleware('permission:wallet.deposit.create');
            Route::post('deposits/{id}/approve', [AdminFinanceController::class, 'approveDeposit'])->middleware('permission:wallet.deposit.approve');
            Route::post('deposits/{id}/reject', [AdminFinanceController::class, 'rejectDeposit'])->middleware('permission:wallet.deposit.approve');

            Route::post('refund-requests', [AdminFinanceController::class, 'createRefund'])->middleware('permission:finance.refund.create');
            Route::post('refund-requests/{id}/approve', [AdminFinanceController::class, 'approveRefund'])->middleware('permission:finance.refund.approve');
            Route::post('refund-requests/{id}/reject', [AdminFinanceController::class, 'rejectRefund'])->middleware('permission:finance.refund.approve');

            Route::post('settlements', [AdminFinanceController::class, 'createSettlement'])->middleware('permission:finance.settlement.manage');
            Route::post('settlements/{id}/lines', [AdminFinanceController::class, 'addLine'])->middleware('permission:finance.settlement.manage');
            Route::delete('settlements/{id}/lines/{lineId}', [AdminFinanceController::class, 'removeLine'])->whereNumber('lineId')->middleware('permission:finance.settlement.manage');
            Route::post('settlements/{id}/submit', [AdminFinanceController::class, 'submitSettlement'])->middleware('permission:finance.settlement.manage');
            Route::post('settlements/{id}/approve', [AdminFinanceController::class, 'approveSettlement'])->middleware('permission:finance.settlement.approve');
            Route::post('settlements/{id}/reject', [AdminFinanceController::class, 'rejectSettlement'])->middleware('permission:finance.settlement.approve');
            Route::post('settlements/{id}/pay', [AdminFinanceController::class, 'paySettlement'])->middleware('permission:finance.settlement.approve');
        });
    });
});

Route::prefix('transport')->middleware(['auth:sanctum', 'token.audience:transport_portal', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('settlements', [TransportSettlementController::class, 'index'])->middleware('permission:settlements.read');
    Route::get('settlements/{id}', [TransportSettlementController::class, 'show'])->middleware('permission:settlements.read');
});
