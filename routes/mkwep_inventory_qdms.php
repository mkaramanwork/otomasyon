<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\InventoryQdmsSpecificationController;

Route::middleware('auth')->group(function () {
    Route::get('inventories/{inventory}/qdms-spec', [InventoryQdmsSpecificationController::class, 'edit'])
        ->whereNumber('inventory')->name('inventories.qdms-spec.edit');
    Route::put('inventories/{inventory}/qdms-spec', [InventoryQdmsSpecificationController::class, 'update'])
        ->whereNumber('inventory')->name('inventories.qdms-spec.update');
    Route::delete('inventories/{inventory}/qdms-spec', [InventoryQdmsSpecificationController::class, 'destroy'])
        ->whereNumber('inventory')->name('inventories.qdms-spec.destroy');
});
