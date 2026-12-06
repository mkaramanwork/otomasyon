<?php

use App\Http\Controllers\SupplierEvaluationQuestionController;
use Illuminate\Support\Facades\Route;

// Load before /suppliers/{supplier}, otherwise the path can be captured as a supplier ID.
Route::get('/suppliers/assessment-questions', [SupplierEvaluationQuestionController::class, 'index'])->name('suppliers.questions.index');
Route::post('/suppliers/assessment-questions', [SupplierEvaluationQuestionController::class, 'store'])->name('suppliers.questions.store');
Route::put('/suppliers/assessment-questions/{question}', [SupplierEvaluationQuestionController::class, 'update'])->name('suppliers.questions.update');
