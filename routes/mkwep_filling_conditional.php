<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FillingController;

Route::middleware('auth')->post('/production_orders/{productionOrder}/conditional-close',
    [FillingController::class, 'conditionalClose'])->name('production_orders.conditional-close');

Route::middleware('auth')->post('/production_orders/{productionOrder}/dispatch-remaining',
    [FillingController::class, 'dispatchRemaining'])->name('production_orders.dispatch-remaining');
