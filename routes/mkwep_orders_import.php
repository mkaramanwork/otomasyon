<?php

use App\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

// web.php içindeki Route::resource('orders', ...) satırından ÖNCE include edilmelidir.
Route::middleware('auth')->group(function () {
    Route::get('/orders/import', [OrderController::class, 'importForm'])->name('orders.import');
    Route::post('/orders/import/preview', [OrderController::class, 'importPreview'])->name('orders.import.preview');
    Route::post('/orders/import/commit', [OrderController::class, 'importCommit'])->name('orders.import.commit');
    Route::get('/orders/template', [OrderController::class, 'downloadTemplate'])->name('orders.template');
});
