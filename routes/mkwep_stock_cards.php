<?php

use App\Http\Controllers\MkwepStockCardController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('stok-kartlari')->name('stock-cards.')->group(function () {
    Route::get('/', [MkwepStockCardController::class, 'index'])->name('index');
    Route::get('/yeni', [MkwepStockCardController::class, 'create'])->name('create');
    Route::get('/arama', [MkwepStockCardController::class, 'lookup'])->name('lookup');
    Route::get('/recete-onizleme', [MkwepStockCardController::class, 'preview'])->name('preview');
    Route::get('/kod-kontrol', [MkwepStockCardController::class, 'checkCode'])->name('check');
    Route::post('/', [MkwepStockCardController::class, 'store'])->name('store');
    Route::get('/{stockCard}/detay', [MkwepStockCardController::class, 'show'])->name('show');
    Route::get('/{stockCard}/duzenle', [MkwepStockCardController::class, 'edit'])->name('edit');
    Route::put('/{stockCard}', [MkwepStockCardController::class, 'update'])->name('update');
});
