<?php

use App\Http\Controllers\AiSettingsController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AssistantExportController;
use App\Http\Controllers\CashSessionController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CreditNoteController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PosProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SeriesController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BarcodeController;
use App\Http\Controllers\SystemResetController;
use App\Http\Controllers\PrinterSettingsController;

// Las rutas de login las aporta Laravel Breeze (routes/auth.php).
Route::redirect('/', '/dashboard');

// Mantiene viva la sesión mientras la pantalla está en uso (la llama layouts/app)
Route::get('session/keep', fn () => response()->json(['token' => csrf_token()])->header('Cache-Control', 'no-store'))->middleware('auth')->name('session.keep');

// Perfil (de Breeze): el menú enlaza a estas rutas
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // ---- Todos los roles ----
    Route::resource('customers', CustomerController::class)->except(['show', 'destroy']);

    Route::get('cash', [CashSessionController::class, 'index'])->name('cash.index');
    Route::post('cash/open', [CashSessionController::class, 'open'])->name('cash.open');
    Route::post('cash/movement', [CashSessionController::class, 'movement'])->name('cash.movement');
    Route::post('cash/close', [CashSessionController::class, 'close'])->name('cash.close');

    Route::get('pos', [PosController::class, 'index'])->name('pos.index');
    Route::get('pos/products', [PosController::class, 'products'])->name('pos.products');
    Route::get('pos/customers', [PosController::class, 'customers'])->name('pos.customers');
    // Consulta del escáner: la usan todos los roles (el cajero ve el aviso si el producto no está listo)
    Route::get('pos/products/lookup', [PosProductController::class, 'lookup'])
        ->name('pos.products.lookup')
        ->middleware('throttle:120,1');

    Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
    Route::post('sales', [SaleController::class, 'store'])->name('sales.store')->middleware('throttle:60,1');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
    Route::get('sales/{sale}/pdf', [SaleController::class, 'pdf'])->name('sales.pdf');
    // Imprime el comprobante directo en la ticketera (ESC/POS)
    Route::post('sales/{sale}/print', [SaleController::class, 'print'])->name('sales.print')->middleware('throttle:30,1');

    // ---- Cotizaciones y pedidos (solo si ORDERS_ENABLED o PRODUCTION_ENABLED están en true) ----
    Route::middleware(\App\Http\Middleware\EnsureFeature::class.':orders_enabled')->prefix('orders')->name('orders.')
        ->controller(\App\Http\Controllers\OrderController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('to-make', 'toMake')->name('to-make');
            Route::get('workshop', 'workshop')->name('workshop');
            Route::get('workshop/pdf', 'workshopPdf')->name('workshop.pdf');
            Route::get('create', 'create')->name('create');
            Route::post('draft', 'draft')->name('draft')->middleware('throttle:20,1');
            Route::post('/', 'store')->name('store')->middleware('throttle:30,1');
            Route::get('{order}', 'show')->name('show');
            Route::get('{order}/pdf', 'pdf')->name('pdf');
            Route::get('{order}/shipping', 'shipping')->name('shipping');
            Route::post('{order}/confirm', 'confirm')->name('confirm');
            Route::post('{order}/status', 'status')->name('status');
            Route::post('{order}/urgent', 'urgent')->name('urgent');
            Route::post('{order}/bike', 'bikeArrived')->name('bike');
            Route::post('{order}/shipping-data', 'shippingData')->name('shipping-data');
            Route::post('{order}/payments', 'pay')->name('pay')->middleware('throttle:30,1');
            Route::post('{order}/deliver', 'deliver')->name('deliver')->middleware('throttle:30,1');

            Route::middleware('role:admin,manager')->group(function () {
                Route::get('{order}/edit', 'edit')->name('edit');
                Route::put('{order}', 'update')->name('update');
                Route::post('{order}/cancel', 'cancel')->name('cancel');
                Route::post('{order}/payments/{payment}/void', 'voidPayment')->name('payments.void');
            });
        });

    // ---- Motos y piezas que dejan los clientes: ingreso, hoja para el taller y revisión de salida ----
    Route::middleware(\App\Http\Middleware\EnsureFeature::class.':orders_enabled')->prefix('intakes')->name('intakes.')
        ->controller(\App\Http\Controllers\WorkshopIntakeController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store')->middleware('throttle:30,1');
            Route::get('{intake}', 'show')->name('show');
            Route::get('{intake}/pdf', 'pdf')->name('pdf');
            Route::get('{intake}/photos/{n}', 'photo')->name('photo')->whereNumber('n');
            Route::post('{intake}/photos', 'addPhotos')->name('photos')->middleware('throttle:30,1');
            Route::post('{intake}/items', 'addItem')->name('items')->middleware('throttle:60,1');
            Route::post('{intake}/review', 'review')->name('review');
            Route::post('{intake}/link', 'link')->name('link');
            Route::post('{intake}/void', 'void')->name('void')->middleware('role:admin,manager');
        });

    // ---- Solo administrador y encargado ----
    Route::middleware('role:admin,manager')->group(function () {
        Route::post('sales/{sale}/credit-notes', [CreditNoteController::class, 'store'])->name('credit-notes.store')->middleware('throttle:20,1');
        Route::post('credit-notes/{creditNote}/resend', [CreditNoteController::class, 'resend'])->name('credit-notes.resend');
        Route::get('credit-notes/{creditNote}/pdf', [CreditNoteController::class, 'pdf'])->name('credit-notes.pdf');
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
        Route::post('sales/{sale}/void', [SaleController::class, 'void'])->name('sales.void');
        Route::post('sales/{sale}/resend', [SaleController::class, 'resend'])->name('sales.resend');
        Route::get('products/next-barcode', [BarcodeController::class, 'next'])
    ->name('products.next-barcode')
    ->middleware('throttle:60,1');
        // Un modelo con varios colores de una sola vez (solo si PARTS_CATALOG o PRODUCTION_ENABLED están en true)
        Route::get('products/model', [\App\Http\Controllers\ProductModelController::class, 'create'])->name('products.model.create');
        Route::post('products/model', [\App\Http\Controllers\ProductModelController::class, 'store'])->name('products.model.store');
        Route::post('products/barcodes/missing', [\App\Http\Controllers\ProductModelController::class, 'missingBarcodes'])->name('products.barcodes.missing')->middleware('throttle:10,1');
        // Subir muchos productos desde Excel: plantilla → revisar → guardar
        Route::middleware(\App\Http\Middleware\EnsureFeature::class.':parts_catalog')->prefix('products/import')
            ->controller(\App\Http\Controllers\ProductImportController::class)->group(function () {
                Route::get('/', 'create')->name('products.import');
                Route::get('template', 'template')->name('products.import.template');
                Route::post('/', 'upload')->name('products.import.upload')->middleware('throttle:20,1');
                Route::get('{token}', 'show')->name('products.import.show')->whereUuid('token');
                Route::post('{token}', 'store')->name('products.import.store')->whereUuid('token')->middleware('throttle:20,1');
            });
        Route::resource('products', ProductController::class)->except('show');
        // Registro rápido desde la caja: crea o completa un producto (precio, unidad, IGV)
        Route::post('pos/products/quick-save', [PosProductController::class, 'quickSave'])
            ->name('pos.products.quick-save')
            ->middleware('throttle:60,1');

        Route::resource('categories', CategoryController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('suppliers', SupplierController::class)->except('show');

        Route::get('purchases/products', [PurchaseController::class, 'products'])->name('purchases.products');
        Route::resource('purchases', PurchaseController::class)->only(['index', 'create', 'store', 'show']);
        Route::post('purchases/{purchase}/void', [PurchaseController::class, 'void'])->name('purchases.void');

        // Cuentas por día, semana y mes (modo simple)
        Route::get('accounts', \App\Http\Controllers\AccountsController::class)->name('accounts.index')->middleware(\App\Http\Middleware\EnsureFeature::class.':simple_mode');

        // Entrada de productos terminados (solo si PRODUCTION_ENABLED=true)
        Route::get('production', [\App\Http\Controllers\ProductionController::class, 'index'])->name('production.index');
        Route::post('production', [\App\Http\Controllers\ProductionController::class, 'store'])->name('production.store')->middleware('throttle:30,1');

        Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('inventory/adjust', [InventoryController::class, 'adjustForm'])->name('inventory.adjust.form');
        Route::post('inventory/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');
        Route::get('inventory/{product}/kardex', [InventoryController::class, 'kardex'])->name('inventory.kardex');

        // Etiquetas de código de barras (rollo o A4)
        Route::get('labels', [LabelController::class, 'index'])->name('labels.index');
        Route::get('labels/search', [LabelController::class, 'search'])->name('labels.search');
        Route::post('labels/pdf', [LabelController::class, 'pdf'])->name('labels.pdf')->middleware('throttle:30,1');
Route::post('labels/print', [LabelController::class, 'print'])->name('labels.print')->middleware('throttle:30,1');

        Route::get('reports/sales', [ReportController::class, 'sales'])->name('reports.sales');
        Route::get('reports/sales.csv', [ReportController::class, 'salesCsv'])->name('reports.sales.csv');

        Route::get('reports/assistant', [AssistantController::class, 'index'])->name('assistant.index');
        Route::post('reports/assistant', [AssistantController::class, 'ask'])->name('assistant.ask')->middleware('throttle:20,1');
        // Descarga de los informes que genera el asistente: enlace firmado, con vencimiento y solo para quien lo pidió
        Route::get('reports/assistant/export/{file}', [AssistantExportController::class, 'download'])
            ->name('assistant.export')
            ->middleware('signed');
    });

    // ---- Solo administrador ----
    Route::middleware('role:admin')->group(function () {
        Route::post('credit-notes/{creditNote}/confirm', [CreditNoteController::class, 'confirm'])->name('credit-notes.confirm');
        Route::post('sales/{sale}/confirm-sunat', [SaleController::class, 'confirmSunat'])->name('sales.confirm-sunat');
        Route::get('settings/company', [CompanyController::class, 'edit'])->name('company.edit');
        Route::put('settings/company', [CompanyController::class, 'update'])->name('company.update');
        // Cuentas para cobrar y mensajes de WhatsApp de los pedidos
        Route::middleware(\App\Http\Middleware\EnsureFeature::class.':orders_enabled')->prefix('settings/billing')->name('billing.')
            ->controller(\App\Http\Controllers\BillingSettingsController::class)->group(function () {
                Route::get('/', 'edit')->name('edit');
                Route::put('messages', 'messages')->name('messages');
                Route::post('accounts', 'store')->name('accounts.store')->middleware('throttle:30,1');
                Route::put('accounts/{account}', 'update')->name('accounts.update')->middleware('throttle:30,1');
                Route::delete('accounts/{account}', 'destroy')->name('accounts.destroy');
            });
        // Logo, colores e imágenes del pedido y de la etiqueta de envío
        Route::middleware(\App\Http\Middleware\EnsureFeature::class.':orders_enabled')->prefix('settings/design')
            ->controller(\App\Http\Controllers\OrderDesignController::class)->group(function () {
                Route::get('/', 'edit')->name('design.edit');
                Route::post('/', 'update')->name('design.update')->middleware('throttle:30,1');
                Route::get('sample/{type}', 'sample')->name('design.sample')->whereIn('type', ['order', 'label']);
            });
        Route::get('settings/reset', [SystemResetController::class, 'edit'])->name('system.reset.edit');
Route::post('settings/reset', [SystemResetController::class, 'reset'])->name('system.reset')->middleware('throttle:5,1');
Route::get('settings/printer', [PrinterSettingsController::class, 'edit'])->name('printer.edit');
Route::post('settings/printer', [PrinterSettingsController::class, 'update'])->name('printer.update');
Route::post('settings/printer/test', [PrinterSettingsController::class, 'test'])->name('printer.test')->middleware('throttle:10,1');
Route::post('settings/printer/calibrate', [PrinterSettingsController::class, 'calibrate'])->name('printer.calibrate')->middleware('throttle:10,1');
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