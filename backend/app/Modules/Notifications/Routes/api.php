<?php

declare(strict_types=1);

use App\Modules\Notifications\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

/* Step 04: the caller's own in-app notifications (any audience). */
Route::prefix('notifications')->middleware(['auth:sanctum', 'token.audience', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('/', [NotificationController::class, 'index']);
    Route::get('unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('read-all', [NotificationController::class, 'markAllRead']);
    Route::post('{notification}/read', [NotificationController::class, 'markRead']);
});
