<?php

use App\Http\Controllers\Admin\LeakDashboardController;
use App\Http\Controllers\Admin\LeakTicketStatusController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LeakPageController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/leaks', [LeakPageController::class, 'index'])->name('leaks.index');
Route::get('/leaks/report', [LeakPageController::class, 'create'])->name('leaks.create');
Route::get('/leaks/{leakTicket}', [LeakPageController::class, 'show'])->name('leaks.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/leaks', [LeakDashboardController::class, 'index'])->name('leaks.index');
    Route::patch('/leaks/{leakTicket}/status', [LeakTicketStatusController::class, 'update'])->name('leaks.status.update');
});
