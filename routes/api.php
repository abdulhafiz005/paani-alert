<?php

use App\Http\Controllers\Api\AreaController;
use App\Http\Controllers\Api\LeakReportController;
use App\Http\Controllers\Api\LeakTicketController;
use App\Http\Controllers\Api\SupplyReportController;
use App\Http\Controllers\Api\SupplyReportInterpretationController;
use Illuminate\Support\Facades\Route;

Route::get('/areas', [AreaController::class, 'index'])->name('api.areas.index');
Route::get('/areas/{area}', [AreaController::class, 'show'])->name('api.areas.show');

Route::post('/supply-reports', [SupplyReportController::class, 'store'])
    ->middleware('throttle:supply-reports')
    ->name('api.supply-reports.store');

Route::post('/supply-reports/interpret', [SupplyReportInterpretationController::class, 'store'])
    ->middleware('throttle:supply-interpret')
    ->name('api.supply-reports.interpret');

Route::get('/leak-tickets', [LeakTicketController::class, 'index'])->name('api.leak-tickets.index');
Route::get('/leak-tickets/{leakTicket}', [LeakTicketController::class, 'show'])->name('api.leak-tickets.show');

Route::post('/leak-reports', [LeakReportController::class, 'store'])
    ->middleware('throttle:leak-reports')
    ->name('api.leak-reports.store');
