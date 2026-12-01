<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CostCenterController;
use App\Http\Controllers\EconomicCodeController;
use App\Http\Controllers\FinancialYearController;
use App\Http\Controllers\QuarterController;
use Illuminate\Support\Facades\Route;

// Public
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

// Any logged-in user
Route::middleware('auth:api')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Setup tables: everyone can read
    Route::apiResource('cost-centers', CostCenterController::class)->only(['index', 'show']);
    Route::apiResource('economic-codes', EconomicCodeController::class)->only(['index', 'show']);
    Route::apiResource('financial-years', FinancialYearController::class)->only(['index', 'show']);
    Route::apiResource('quarters', QuarterController::class)->only(['index', 'show']);
});

// Admin only: create / update / deactivate setup data
Route::middleware(['auth:api', 'role:admin'])->group(function () {
    Route::apiResource('cost-centers', CostCenterController::class)->except(['index', 'show']);
    Route::apiResource('economic-codes', EconomicCodeController::class)->except(['index', 'show']);
    Route::apiResource('financial-years', FinancialYearController::class)->except(['index', 'show']);
    Route::apiResource('quarters', QuarterController::class)->except(['index', 'show']);
});
