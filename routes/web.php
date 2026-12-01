<?php

use App\Http\Controllers\AiSettingsController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\CashSessionController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SeriesController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Las rutas de login las aporta Laravel Breeze (routes/auth.php).
Route::redirect('/', '/dashboard');

// Perfil (de Breeze): el menú enlaza a estas rutas
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // ---- Todos los roles ----
    Route::resource('customers', CustomerController::class)->except('show');

    Route::get('cash', [CashSessionController::class, 'index'])->name('cash.index');
    Route::post('cash/open', [CashSessionController::class, 'open'])->name('cash.open');
    Route::post('cash/movement', [CashSessionController::class, 'movement'])->name('cash.movement');
    Route::post('cash/close', [CashSessionController::class, 'close'])->name('cash.close');

    Route::get('pos', [PosController::class, 'index'])->name('pos.index');
    Route::get('pos/products', [PosController::class, 'products'])->name('pos.products');
    Route::get('pos/customers', [PosController::class, 'customers'])->name('pos.customers');

    Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
    Route::post('sales', [SaleController::class, 'store'])->name('sales.store')->middleware('throttle:60,1');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
    Route::get('sales/{sale}/pdf', [SaleController::class, 'pdf'])->name('sales.pdf');

    // ---- Solo administrador y encargado ----
    Route::middleware('role:admin,manager')->group(function () {
        Route::post('sales/{sale}/void', [SaleController::class, 'void'])->name('sales.void');
        Route::post('sales/{sale}/resend', [SaleController::class, 'resend'])->name('sales.resend');

        Route::resource('products', ProductController::class)->except('show');
        Route::resource('categories', CategoryController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('suppliers', SupplierController::class)->except('show');

        Route::resource('purchases', PurchaseController::class)->only(['index', 'create', 'store', 'show']);
        Route::post('purchases/{purchase}/void', [PurchaseController::class, 'void'])->name('purchases.void');

        Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('inventory/adjust', [InventoryController::class, 'adjustForm'])->name('inventory.adjust.form');
        Route::post('inventory/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');
        Route::get('inventory/{product}/kardex', [InventoryController::class, 'kardex'])->name('inventory.kardex');

        Route::get('reports/sales', [ReportController::class, 'sales'])->name('reports.sales');
        Route::get('reports/sales.csv', [ReportController::class, 'salesCsv'])->name('reports.sales.csv');

        Route::get('reports/assistant', [AssistantController::class, 'index'])->name('assistant.index');
        Route::post('reports/assistant', [AssistantController::class, 'ask'])->name('assistant.ask')->middleware('throttle:20,1');
    });

    // ---- Solo administrador ----
    Route::middleware('role:admin')->group(function () {
        Route::get('settings/company', [CompanyController::class, 'edit'])->name('company.edit');
        Route::put('settings/company', [CompanyController::class, 'update'])->name('company.update');

        Route::get('settings/assistant', [AiSettingsController::class, 'edit'])->name('assistant.settings.edit');
        Route::put('settings/assistant', [AiSettingsController::class, 'update'])->name('assistant.settings.update');
        Route::post('settings/assistant/test', [AiSettingsController::class, 'test'])->name('assistant.settings.test')->middleware('throttle:10,1');

        Route::get('settings/series', [SeriesController::class, 'index'])->name('series.index');
        Route::post('settings/series', [SeriesController::class, 'store'])->name('series.store');
        Route::post('settings/series/{series}/activate', [SeriesController::class, 'activate'])->name('series.activate');

        Route::resource('users', UserController::class)->except(['show', 'destroy']);
    });
});

require __DIR__.'/auth.php';
