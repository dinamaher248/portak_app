<?php

declare(strict_types=1);

use App\Modules\System\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('health', [HealthController::class, 'live'])->name('v1.health.live');
Route::get('health/ready', [HealthController::class, 'ready'])->name('v1.health.ready');
