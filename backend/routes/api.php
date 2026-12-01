<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CostCenterController;
use App\Http\Controllers\EconomicCodeController;
use App\Http\Controllers\ExpenditureController;
use App\Http\Controllers\FinancialYearController;
use App\Http\Controllers\IncomeController;
use App\Http\Controllers\QuarterController;
use Illuminate\Support\Facades\Route;

// Public
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

// Any logged-in user: read-only
Route::middleware('auth:api')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Setup tables
    Route::apiResource('cost-centers', CostCenterController::class)->only(['index', 'show']);
    Route::apiResource('economic-codes', EconomicCodeController::class)->only(['index', 'show']);
    Route::apiResource('financial-years', FinancialYearController::class)->only(['index', 'show']);
    Route::apiResource('quarters', QuarterController::class)->only(['index', 'show']);

    // Transactions
    Route::apiResource('budgets', BudgetController::class)->only(['index', 'show']);
    Route::apiResource('incomes', IncomeController::class)->only(['index', 'show']);
    Route::apiResource('expenditures', ExpenditureController::class)->only(['index', 'show']);
});

// Admin only: setup data
Route::middleware(['auth:api', 'role:admin'])->group(function () {
    Route::apiResource('cost-centers', CostCenterController::class)->except(['index', 'show']);
    Route::apiResource('economic-codes', EconomicCodeController::class)->except(['index', 'show']);
    Route::apiResource('financial-years', FinancialYearController::class)->except(['index', 'show']);
    Route::apiResource('quarters', QuarterController::class)->except(['index', 'show']);

    // Approval
    foreach (['budgets' => BudgetController::class, 'incomes' => IncomeController::class, 'expenditures' => ExpenditureController::class] as $path => $ctrl) {
        Route::post("/$path/{id}/approve", [$ctrl, 'approve']);
        Route::post("/$path/{id}/reject", [$ctrl, 'reject']);
    }
});

// Admin or officer: enter data and submit it
Route::middleware(['auth:api', 'role:admin,officer'])->group(function () {
    Route::apiResource('budgets', BudgetController::class)->except(['index', 'show']);
    Route::apiResource('incomes', IncomeController::class)->except(['index', 'show']);
    Route::apiResource('expenditures', ExpenditureController::class)->except(['index', 'show']);

    foreach (['budgets' => BudgetController::class, 'incomes' => IncomeController::class, 'expenditures' => ExpenditureController::class] as $path => $ctrl) {
        Route::post("/$path/{id}/submit", [$ctrl, 'submit']);
    }
});
