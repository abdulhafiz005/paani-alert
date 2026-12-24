<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\LeakPageController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/leaks', [LeakPageController::class, 'index'])->name('leaks.index');
Route::get('/leaks/report', [LeakPageController::class, 'create'])->name('leaks.create');
Route::get('/leaks/{leakTicket}', [LeakPageController::class, 'show'])->name('leaks.show');
