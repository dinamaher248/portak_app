<?php

declare(strict_types=1);

use App\Modules\Auth\Http\Controllers\ContextController;
use App\Modules\Auth\Http\Controllers\OtpController;
use App\Modules\Auth\Http\Controllers\SecondFactorController;
use App\Modules\Auth\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    // Public: phone OTP (first factor) and the method-independent second-factor completion.
    Route::post('otp/request', [OtpController::class, 'request'])->middleware('throttle:auth-otp-request')->name('v1.auth.otp.request');
    Route::post('otp/verify', [OtpController::class, 'verify'])->middleware('throttle:auth-otp-verify')->name('v1.auth.otp.verify');
    Route::post('second-factor/verify', [SecondFactorController::class, 'verify'])->middleware('throttle:auth-second-factor')->name('v1.auth.second_factor.verify');
    Route::post('second-factor/resend', [SecondFactorController::class, 'resend'])->middleware('throttle:auth-second-factor')->name('v1.auth.second_factor.resend');

    // Authenticated session endpoints: exact token shape required (no wildcard tokens).
    Route::middleware(['auth:sanctum', 'token.audience', 'account.active', 'rls.session'])->group(function (): void {
        Route::get('me', [SessionController::class, 'me'])->name('v1.auth.me');
        Route::post('logout', [SessionController::class, 'logout'])->name('v1.auth.logout');
        Route::get('devices', [SessionController::class, 'devices'])->name('v1.auth.devices');
        Route::get('context', [ContextController::class, 'show'])->name('v1.auth.context');
        Route::put('acting-organization', [ContextController::class, 'switch'])->name('v1.auth.acting_organization.switch');
        Route::delete('acting-organization', [ContextController::class, 'clear'])->name('v1.auth.acting_organization.clear');
        Route::delete('devices/{device}', [SessionController::class, 'revokeDevice'])->whereNumber('device')->name('v1.auth.devices.revoke');
    });
});
