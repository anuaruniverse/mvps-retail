<?php

use App\Http\Controllers\AiController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BarcodeController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DataTransferController;
use App\Http\Controllers\DemoAdminController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryDocumentController;
use App\Http\Controllers\InventoryLocationController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\OnlineStoreController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImageController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\StorefrontController;
use App\Http\Controllers\TaxonomyController;
use App\Http\Controllers\VariantController;
use Illuminate\Support\Facades\Route;

Route::prefix('shop/{shop}')->middleware('shop')->name('shop.')->group(function (): void {
    Route::get('/', [StorefrontController::class, 'index'])->name('index');
    Route::get('/products/{product}', [StorefrontController::class, 'product'])->whereNumber('product')->name('product');
    Route::get('/images/{image}', [StorefrontController::class, 'image'])->whereNumber('image')->name('image');
    Route::get('/cart', [StorefrontController::class, 'cart'])->name('cart');
    Route::post('/cart', [StorefrontController::class, 'add'])->middleware('throttle:60,1')->name('cart.add');
    Route::patch('/cart/{variant}', [StorefrontController::class, 'update'])->whereNumber('variant')->middleware('throttle:60,1')->name('cart.update');
    Route::get('/checkout', [StorefrontController::class, 'checkout'])->name('checkout');
    Route::post('/checkout', [StorefrontController::class, 'place'])->middleware('throttle:10,1')->name('place');
    Route::get('/orders/{token}', [StorefrontController::class, 'order'])->where('token', '[A-Za-z0-9]{64}')->name('order');
});

Route::view('/', 'welcome')->name('home');
Route::get('/demo', [DemoController::class, 'index'])->name('demo.entry');
Route::post('/demo', [DemoController::class, 'enter'])->middleware('throttle:10,1')->name('demo.enter');
Route::get('/admin/demo', [DemoAdminController::class, 'index'])->middleware('auth')->name('admin.demo');
Route::post('/admin/demo/rebuild', [DemoAdminController::class, 'rebuild'])->middleware(['auth', 'throttle:2,1'])->name('admin.demo.rebuild');
Route::middleware('guest')->group(function (): void {
    Route::view('/login', 'auth.login')->name('login');
    Route::view('/register', 'auth.register')->name('register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::middleware(['auth', 'tenant'])->group(function (): void {
    Route::prefix('data-transfer')->name('transfer.')->group(function (): void {
        Route::get('/', [DataTransferController::class, 'index'])->name('index');
        Route::post('/imports', [DataTransferController::class, 'upload'])->middleware('throttle:transfer-upload')->name('upload');
        Route::get('/templates/{kind}.{format}', [DataTransferController::class, 'template'])->middleware('throttle:transfer-template')->name('template');
        Route::get('/export', [DataTransferController::class, 'export'])->middleware('throttle:transfer-export')->name('export');
        Route::get('/imports/{batch}', [DataTransferController::class, 'show'])->name('show');
        Route::post('/imports/{batch}/validate', [DataTransferController::class, 'validateFile'])->middleware('throttle:transfer-validate')->name('validate');
        Route::post('/imports/{batch}/confirm', [DataTransferController::class, 'confirm'])->middleware('throttle:transfer-confirm')->name('confirm');
    });
    Route::prefix('ai')->middleware('permission:view_dashboard')->name('ai.')->group(function (): void {
        Route::get('/', [AiController::class, 'index'])->middleware('throttle:ai-read')->name('index');
        Route::post('/', [AiController::class, 'index'])->middleware('throttle:ai-ask')->name('ask');
        Route::get('/settings', [AiController::class, 'settings'])->middleware('permission:manage_settings')->name('settings');
        Route::patch('/settings', [AiController::class, 'save'])->middleware('permission:manage_settings')->name('save');
    });
    Route::get('/demo/scenarios', [DemoController::class, 'scenarios'])->middleware('permission:view_dashboard')->name('demo.scenarios');
    Route::get('/recommendations', [RecommendationController::class, 'index'])->middleware('permission:view_dashboard')->name('recommendations.index');

    Route::prefix('online-store')->middleware('permission:manage_online_store')->name('online.')->group(function (): void {
        Route::get('/', [OnlineStoreController::class, 'index'])->name('index');
        Route::get('/settings', [OnlineStoreController::class, 'settings'])->name('settings');
        Route::patch('/settings', [OnlineStoreController::class, 'save'])->name('save');
        Route::get('/orders/{order}', [OnlineStoreController::class, 'show'])->name('show');
        Route::post('/orders/{order}/complete', [OnlineStoreController::class, 'complete'])->middleware('permission:manage_sales')->name('complete');
        Route::post('/orders/{order}/cancel', [OnlineStoreController::class, 'cancel'])->name('cancel');
    });

    Route::middleware('permission:manage_sales')->group(function (): void {
        Route::get('/pos', [SalesController::class, 'create'])->name('pos');
        Route::get('/pos/lookup', [SalesController::class, 'lookup'])->name('pos.lookup');
        Route::get('/pos/customers', [SalesController::class, 'customers'])->name('pos.customers');
        Route::get('/sales', [SalesController::class, 'index'])->name('sales.index');
        Route::post('/sales', [SalesController::class, 'store'])->name('sales.store');
        Route::get('/sales/{sale}', [SalesController::class, 'show'])->name('sales.show');
        Route::get('/sales/{sale}/returns/create', [SalesController::class, 'returnForm'])->name('sales.returns.create');
        Route::post('/sales/{sale}/returns', [SalesController::class, 'returnStore'])->name('sales.returns.store');
    });
    Route::middleware('permission:manage_marketing')->group(function (): void {
        Route::get('/marketing', [MarketingController::class, 'index'])->name('marketing.index');
        Route::post('/marketing/channels/defaults', [MarketingController::class, 'defaults'])->name('marketing.defaults');
        Route::get('/marketing/spends', [MarketingController::class, 'spends'])->name('marketing.spends');
        Route::post('/marketing/spends', [MarketingController::class, 'spendStore'])->name('marketing.spend.store');
        Route::post('/marketing/spends/import', [MarketingController::class, 'import'])->name('marketing.spend.import');
        Route::post('/marketing/attributions', [MarketingController::class, 'attributionStore'])->name('marketing.attribution.store');
        Route::get('/marketing/{kind}', [MarketingController::class, 'records'])->whereIn('kind', ['channels', 'campaigns'])->name('marketing.records');
        Route::post('/marketing/{kind}', [MarketingController::class, 'save'])->whereIn('kind', ['channels', 'campaigns'])->name('marketing.store');
        Route::get('/marketing/{kind}/{record}/edit', [MarketingController::class, 'edit'])->whereIn('kind', ['channels', 'campaigns'])->whereNumber('record')->name('marketing.edit');
        Route::patch('/marketing/{kind}/{record}', [MarketingController::class, 'save'])->whereIn('kind', ['channels', 'campaigns'])->whereNumber('record')->name('marketing.update');
    });
    Route::resource('customers', CustomerController::class)->except('destroy')->middleware('permission:manage_customers');
    Route::view('/workspace', 'workspace')->name('workspace');
    Route::middleware('permission:view_dashboard')->group(function (): void {
        Route::get('/dashboard', [AnalyticsController::class, 'dashboard'])->name('dashboard');
        Route::get('/analytics/products', [AnalyticsController::class, 'products'])->name('analytics.products');
        Route::get('/analytics/stores', [AnalyticsController::class, 'stores'])->name('analytics.stores');
        Route::get('/analytics/stores/{store}', [AnalyticsController::class, 'store'])->name('analytics.store');
        Route::get('/analytics/employees', [AnalyticsController::class, 'employees'])->name('analytics.employees');
        Route::get('/analytics/low-stock', [AnalyticsController::class, 'stock'])->name('analytics.low');
        Route::get('/analytics/dead-stock', [AnalyticsController::class, 'stock'])->name('analytics.dead');
        Route::get('/analytics/sizes', [AnalyticsController::class, 'dimensions'])->name('analytics.sizes');
        Route::get('/analytics/colors', [AnalyticsController::class, 'dimensions'])->name('analytics.colors');
        Route::get('/analytics/settings', [AnalyticsController::class, 'settings'])->middleware('permission:manage_settings')->name('analytics.settings');
        Route::patch('/analytics/settings', [AnalyticsController::class, 'updateSettings'])->middleware('permission:manage_settings')->name('analytics.settings.update');
    });
    Route::get('/companies/{company}/settings', [CompanyController::class, 'edit'])->name('company.edit');
    Route::patch('/companies/{company}', [CompanyController::class, 'update'])->name('company.update');
    Route::middleware('permission:manage_products')->scopeBindings()->group(function (): void {
        Route::get('/catalog/barcode', BarcodeController::class)->name('catalog.barcode');
        Route::post('/catalog/categories/defaults', [TaxonomyController::class, 'defaults'])->name('catalog.defaults');
        Route::get('/catalog/{kind}', [TaxonomyController::class, 'index'])->whereIn('kind', ['categories', 'brands'])->name('taxonomy.index');
        Route::post('/catalog/{kind}', [TaxonomyController::class, 'store'])->whereIn('kind', ['categories', 'brands'])->name('taxonomy.store');
        Route::get('/catalog/{kind}/{id}/edit', [TaxonomyController::class, 'edit'])->whereIn('kind', ['categories', 'brands'])->whereNumber('id')->name('taxonomy.edit');
        Route::patch('/catalog/{kind}/{id}', [TaxonomyController::class, 'update'])->whereIn('kind', ['categories', 'brands'])->whereNumber('id')->name('taxonomy.update');
        Route::resource('products', ProductController::class);
        Route::get('/products/{product}/variants/create', [VariantController::class, 'create'])->name('variants.create');
        Route::post('/products/{product}/variants', [VariantController::class, 'store'])->name('variants.store');
        Route::get('/products/{product}/variants/{variant}/edit', [VariantController::class, 'edit'])->name('variants.edit');
        Route::patch('/products/{product}/variants/{variant}', [VariantController::class, 'update'])->name('variants.update');
        Route::post('/products/{product}/images', [ProductImageController::class, 'store'])->name('images.store');
        Route::get('/products/{product}/images/{image}', [ProductImageController::class, 'show'])->name('images.show');
    });
    Route::middleware('permission:manage_inventory')->group(function (): void {
        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('/inventory/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
        Route::get('/inventory/lookup', [InventoryController::class, 'lookup'])->name('inventory.lookup');
        Route::resource('/inventory/locations', InventoryLocationController::class)->except(['show', 'destroy'])->parameters(['locations' => 'location']);
        Route::get('/inventory/documents', [InventoryDocumentController::class, 'index'])->name('stock-documents.index');
        Route::get('/inventory/documents/create', [InventoryDocumentController::class, 'create'])->name('stock-documents.create');
        Route::post('/inventory/documents', [InventoryDocumentController::class, 'store'])->name('stock-documents.store');
        Route::get('/inventory/documents/{document}', [InventoryDocumentController::class, 'show'])->name('stock-documents.show');
        Route::post('/inventory/documents/{document}/post', [InventoryDocumentController::class, 'post'])->name('stock-documents.post');
        Route::post('/inventory/documents/{document}/cancel', [InventoryDocumentController::class, 'cancel'])->name('stock-documents.cancel');
    });
});
