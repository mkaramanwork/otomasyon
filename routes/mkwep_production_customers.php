<?php
use App\Http\Controllers\ProductionCustomerController;
use Illuminate\Support\Facades\Route;
Route::middleware('auth')->group(function(){
 Route::get('production-customers/lookup',[ProductionCustomerController::class,'lookup'])->name('production-customers.lookup');
 Route::resource('production-customers',ProductionCustomerController::class)->except(['destroy']);
});
