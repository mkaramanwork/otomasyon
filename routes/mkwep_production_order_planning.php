<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ProductionOrderPlanningController;

Route::middleware(['auth'])->prefix('production_orders/planning')->name('production_orders.planning.')->group(function () {
    Route::get('/', [ProductionOrderPlanningController::class, 'index'])->name('index');
    Route::get('/items/{item}', [ProductionOrderPlanningController::class, 'create'])->name('create');
    Route::post('/items/{item}', [ProductionOrderPlanningController::class, 'store'])->name('store');
    Route::get('/jobs/{productionOrder}/edit', [ProductionOrderPlanningController::class, 'edit'])->name('edit');
    Route::put('/jobs/{productionOrder}', [ProductionOrderPlanningController::class, 'update'])->name('update');
});

Route::middleware(['auth'])->get('/production_orders/{productionOrder}/print', [\App\Http\Controllers\ProductionOrderController::class, 'print'])->name('production_orders.print');
