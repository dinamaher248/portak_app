<?php

declare(strict_types=1);

use App\Modules\System\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('health', [HealthController::class, 'live'])->name('v1.health.live');
Route::get('health/ready', [HealthController::class, 'ready'])->name('v1.health.ready');

// Step 04: public reference data (countries, currencies).
Route::get('reference/countries', [\App\Modules\System\Http\Controllers\ReferenceDataController::class, 'countries'])->name('v1.reference.countries');
Route::get('reference/currencies', [\App\Modules\System\Http\Controllers\ReferenceDataController::class, 'currencies'])->name('v1.reference.currencies');
