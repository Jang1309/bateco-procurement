<?php

use App\Http\Controllers\Api\AccessControlController;
use App\Http\Controllers\Api\SessionAccessController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth.proxy')->group(function () {
    Route::get('session/access', [SessionAccessController::class, 'me']);
});

Route::middleware('auth.proxy')->group(base_path('routes/supplier.php'));

Route::middleware(['auth.proxy', 'internal'])->prefix('system')->group(function () {
    Route::prefix('access-control')->group(function () {
        Route::middleware('internal.fn:ACCESS_CONTROL,VIEW')->get('catalog', [AccessControlController::class, 'catalog']);
        Route::middleware('internal.fn:ACCESS_CONTROL,VIEW')->get('job-position-modules', [AccessControlController::class, 'jobPositionModules']);
        Route::middleware('internal.fn:ACCESS_CONTROL,UPDATE')->put('job-position-modules', [AccessControlController::class, 'syncJobPositionModules']);
        Route::middleware('internal.fn:ACCESS_CONTROL,VIEW')->get('user-functions', [AccessControlController::class, 'userFunctions']);
        Route::middleware('internal.fn:ACCESS_CONTROL,UPDATE')->put('user-functions', [AccessControlController::class, 'syncUserFunctions']);
    });
});
