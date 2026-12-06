<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\{PurchaseRequestController,PurchaseSettingsController};
Route::middleware('auth')->group(function(){
 Route::get('purchase-settings',[PurchaseSettingsController::class,'index'])->name('purchase-settings.index');
 Route::post('purchase-settings/users/{user}/permissions',[PurchaseSettingsController::class,'permissions'])->name('purchase-settings.permissions');
 Route::post('purchase-settings/assignments',[PurchaseSettingsController::class,'settings'])->name('purchase-settings.assignments');
 Route::get('purchase-requests',[PurchaseRequestController::class,'index'])->name('purchase-requests.index');
 Route::get('purchase-requests/create',[PurchaseRequestController::class,'create'])->name('purchase-requests.create');
 Route::post('purchase-requests/store',[PurchaseRequestController::class,'store'])->name('purchase-requests.store');
 Route::get('purchase-requests/{request}',[PurchaseRequestController::class,'show'])->name('purchase-requests.show');
 Route::get('purchase-requests/{request}/edit',[PurchaseRequestController::class,'edit'])->name('purchase-requests.edit');
 Route::post('purchase-requests/{request}/update',[PurchaseRequestController::class,'update'])->name('purchase-requests.update');
 Route::post('purchase-requests/{request}/approve/{step}',[PurchaseRequestController::class,'approve'])->name('purchase-requests.approve');
 Route::get('purchase-requests/{request}/form',[PurchaseRequestController::class,'form'])->name('purchase-requests.form');
 Route::post('purchase-requests/{request}/reassign',[PurchaseRequestController::class,'reassign'])->name('purchase-requests.reassign');
 Route::post('purchase-requests/{request}/mail',[PurchaseRequestController::class,'sendMail'])->name('purchase-requests.mail');
 Route::delete('purchase-requests/{request}',[PurchaseRequestController::class,'destroy'])->name('purchase-requests.destroy');
 Route::get('purchase-form-settings',[PurchaseRequestController::class,'formSettings'])->name('purchase-form-settings.index');
 Route::post('purchase-form-settings',[PurchaseRequestController::class,'formSettingsSave'])->name('purchase-form-settings.save');

});
