<?php

declare(strict_types=1);

use App\Modules\Storage\Http\Controllers\FileController;
use App\Modules\Storage\Http\Controllers\FileDownloadController;
use Illuminate\Support\Facades\Route;

/*
| Private files (Step 04). Authenticated routes use the standard chain (any audience; what a purpose accepts is decided
| by config/portak_files.php). The download route has NO bearer token on purpose (D4-04): it is protected by a signed,
| 2-minute URL issued by GET files/{file}/download-url after the caller's access was checked.
*/
Route::prefix('files')->group(function (): void {
    Route::middleware(['auth:sanctum', 'token.audience', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
        Route::post('/', [FileController::class, 'store'])->middleware('throttle:30,1');
        Route::get('{file}', [FileController::class, 'show'])->whereUuid('file');
        Route::delete('{file}', [FileController::class, 'destroy'])->whereUuid('file');
        Route::get('{file}/download-url', [FileController::class, 'downloadUrl'])->whereUuid('file');
    });

    Route::get('{file}/download', FileDownloadController::class)->whereUuid('file')->middleware(['signed', 'throttle:60,1'])->name('v1.files.download');
});
