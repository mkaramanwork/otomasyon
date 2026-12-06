<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\OrderController;

// Must load BEFORE Route::resource('orders', ...) in web.php.
Route::middleware('auth')->get('/orders/stock-lookup', [OrderController::class, 'stockLookup'])
    ->name('orders.stock-lookup');
