<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ProductionFillingPlanController;

Route::middleware(['auth'])->prefix('production_orders/{productionOrder}/filling-plan')
    ->name('production_orders.filling-plan.')->group(function () {
        Route::get('/', [ProductionFillingPlanController::class, 'show'])->name('show');
        Route::post('/', [ProductionFillingPlanController::class, 'save'])->name('save');
        Route::post('/approve', [ProductionFillingPlanController::class, 'approve'])->name('approve');
    });
