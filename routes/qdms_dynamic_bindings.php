<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Qdms\DynamicListController;

// Installed once from routes/qdms.php; no changes to web.php or existing QDMS routes.
Route::middleware(['auth'])->prefix('qdms')->name('qdms.')->group(function () {
    Route::get('/systems/{system}/dynamic-lists/table-columns', [DynamicListController::class, 'tableColumns'])
        ->name('dynamic_lists.table_columns');
    Route::post('/systems/{system}/dynamic-lists/join-sources', [DynamicListController::class, 'joinStore'])
        ->name('dynamic_lists.join.store');
    Route::get('/systems/{system}/dynamic-lists', [DynamicListController::class, 'create'])
        ->name('dynamic_lists.create');
    Route::post('/systems/{system}/dynamic-lists/preview', [DynamicListController::class, 'preview'])
        ->name('dynamic_lists.preview');
    Route::post('/systems/{system}/dynamic-lists', [DynamicListController::class, 'store'])
        ->name('dynamic_lists.store');
    Route::post('/systems/{system}/dynamic-lists/{register}/refresh', [DynamicListController::class, 'refresh'])
        ->name('dynamic_lists.refresh');
});
