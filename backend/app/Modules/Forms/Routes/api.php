<?php

declare(strict_types=1);

use App\Modules\Forms\Http\Controllers\CustomerSubmissionController;
use App\Modules\Forms\Http\Controllers\FormAdminController;
use Illuminate\Support\Facades\Route;

/* Step 05. Customer submissions (customer_app) and staff authoring (staff_dashboard; mutations need a verified second factor). */
Route::prefix('customer')->middleware(['auth:sanctum', 'token.audience:customer_app', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::post('services/{service}/submissions', [CustomerSubmissionController::class, 'store'])->where('service', '[a-z][a-z0-9_]{1,59}');
    Route::get('submissions', [CustomerSubmissionController::class, 'index']);
    Route::get('submissions/{submission}', [CustomerSubmissionController::class, 'show']);
    Route::put('submissions/{submission}', [CustomerSubmissionController::class, 'update']);
    Route::post('submissions/{submission}/submit', [CustomerSubmissionController::class, 'submit']);
    Route::delete('submissions/{submission}', [CustomerSubmissionController::class, 'destroy']);
});

Route::prefix('admin')->middleware(['auth:sanctum', 'token.audience:staff_dashboard', 'account.active', 'rls.session', 'acting.organization'])->group(function (): void {
    Route::get('forms', [FormAdminController::class, 'index'])->middleware('permission:forms.definition.read');
    Route::get('form-versions/{version}', [FormAdminController::class, 'showVersion'])->whereNumber('version')->middleware('permission:forms.definition.read');
    Route::post('form-versions/{version}/preview', [FormAdminController::class, 'preview'])->whereNumber('version')->middleware('permission:forms.definition.read');
    Route::get('form-submissions/{submission}', [FormAdminController::class, 'submission'])->middleware('permission:forms.submission.read');

    Route::middleware('second_factor.verified')->group(function (): void {
        Route::post('forms', [FormAdminController::class, 'store'])->middleware('permission:forms.definition.manage');
        Route::post('forms/{definition}/drafts', [FormAdminController::class, 'newDraft'])->whereNumber('definition')->middleware('permission:forms.definition.manage');
        Route::put('form-versions/{version}', [FormAdminController::class, 'replaceDraft'])->whereNumber('version')->middleware('permission:forms.definition.manage');
        Route::delete('form-versions/{version}', [FormAdminController::class, 'discardDraft'])->whereNumber('version')->middleware('permission:forms.definition.manage');
        Route::post('form-versions/{version}/publish', [FormAdminController::class, 'publish'])->whereNumber('version')->middleware('permission:forms.version.publish');
        Route::post('form-versions/{version}/archive', [FormAdminController::class, 'archive'])->whereNumber('version')->middleware('permission:forms.version.publish');
    });
});
