<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CompanyController;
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
});
