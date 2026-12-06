<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MkwepFillingCapacityController;
Route::middleware('auth')->get('/production_orders/filling-capacity',[MkwepFillingCapacityController::class,'show'])->name('production_orders.filling-capacity');
