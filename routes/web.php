<?php

use App\Http\Controllers\Admin\LeakDashboardController;
use App\Http\Controllers\Admin\LeakTicketStatusController;
use App\Http\Controllers\Admin\TankerGroupController as AdminTankerGroupController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LeakPageController;
use App\Http\Controllers\TankerDriverController;
use App\Http\Controllers\TankerGroupController;
use App\Http\Controllers\TankerMemberController;
use App\Support\TankerToken;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/leaks', [LeakPageController::class, 'index'])->name('leaks.index');
Route::get('/leaks/report', [LeakPageController::class, 'create'])->name('leaks.create');
Route::get('/leaks/{leakTicket}', [LeakPageController::class, 'show'])->name('leaks.show');

Route::get('/areas/{area}/tanker', [TankerGroupController::class, 'index'])->name('tanker.area');
Route::post('/areas/{area}/tanker', [TankerGroupController::class, 'store'])->name('tanker.groups.store');
Route::post('/tanker/groups/{tankerGroup}/members', [TankerMemberController::class, 'store'])->name('tanker.members.store');

Route::middleware('private-token')->group(function () {
    Route::get('/tanker/m/{memberToken}', [TankerMemberController::class, 'show'])
        ->where('memberToken', TankerToken::ROUTE_PATTERN)
        ->name('tanker.members.show');

    Route::prefix('/tanker/d/{driverToken}')
        ->where(['driverToken' => TankerToken::ROUTE_PATTERN])
        ->name('tanker.driver.')
        ->group(function () {
            Route::get('/', [TankerDriverController::class, 'show'])->name('show');
            Route::post('/start', [TankerDriverController::class, 'start'])->name('start');
            Route::post('/location', [TankerDriverController::class, 'location'])
                ->middleware('throttle:tanker-location')
                ->name('location');
            Route::post('/stop', [TankerDriverController::class, 'stop'])->name('stop');
            Route::post('/delivered', [TankerDriverController::class, 'deliver'])->name('deliver');
        });
});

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
    Route::get('/tankers', [AdminTankerGroupController::class, 'index'])->name('tankers.index');
    Route::post('/tankers/{tankerGroup}/driver', [AdminTankerGroupController::class, 'assignDriver'])->name('tankers.driver.store');
});
