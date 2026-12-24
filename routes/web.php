<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\PurchaseController;

Route::get('/', [ReportController::class, 'index'])->name('reports.index');
Route::get('/purchase', [PurchaseController::class, 'index'])->name('purchase.index');
Route::post('/purchase', [PurchaseController::class, 'checkout'])->name('purchase.checkout');
Route::post('/token', [ReportController::class, 'saveToken'])->name('reports.token');
Route::delete('/token', [ReportController::class, 'clearToken'])->name('reports.token.clear');
Route::post('/reports/orders', [ReportController::class, 'storeOrder'])->name('reports.orders.store');
Route::delete('/reports/orders/{id}', [ReportController::class, 'deleteOrder'])->name('reports.orders.delete');
Route::post('/reports/products', [ReportController::class, 'storeProduct'])->name('reports.products.store');
Route::delete('/reports/products/{id}', [ReportController::class, 'deleteProduct'])->name('reports.products.delete');
