<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BarcodeController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImageController;
use App\Http\Controllers\TaxonomyController;
use App\Http\Controllers\VariantController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::middleware('guest')->group(function (): void {
    Route::view('/login', 'auth.login')->name('login');
    Route::view('/register', 'auth.register')->name('register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::middleware(['auth', 'tenant'])->group(function (): void {
    Route::view('/workspace', 'workspace')->name('workspace');
    Route::view('/dashboard', 'dashboard')->middleware('permission:view_dashboard')->name('dashboard');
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
});
