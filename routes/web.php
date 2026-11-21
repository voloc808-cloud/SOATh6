<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ReportController;

Route::get('/', [ReportController::class, 'index'])->name('reports.index');
Route::post('/token', [ReportController::class, 'saveToken'])->name('reports.token');
Route::delete('/token', [ReportController::class, 'clearToken'])->name('reports.token.clear');
Route::post('/reports/orders', [ReportController::class, 'storeOrder'])->name('reports.orders.store');
Route::delete('/reports/orders/{id}', [ReportController::class, 'deleteOrder'])->name('reports.orders.delete');
Route::post('/reports/products', [ReportController::class, 'storeProduct'])->name('reports.products.store');
Route::delete('/reports/products/{id}', [ReportController::class, 'deleteProduct'])->name('reports.products.delete');
