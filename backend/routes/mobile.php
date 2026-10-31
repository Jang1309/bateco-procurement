<?php

use Illuminate\Support\Facades\Route;

Route::prefix('mobile/api')
    ->middleware('auth.proxy')
    ->name('mobile.')
    ->group(base_path('routes/supplier.php'));
