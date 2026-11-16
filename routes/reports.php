<?php

use App\Http\Controllers\Reports\FiscalReportController;
use App\Http\Controllers\Reports\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'company', 'can:reports.view'])
    ->prefix('reportes')
    ->name('reports.')
    ->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('fiscales', [FiscalReportController::class, 'index'])->middleware('throttle:30,1')->name('fiscal.index');
        Route::post('fiscales/exportar', [FiscalReportController::class, 'export'])->middleware('throttle:10,1')->name('fiscal.export');
        Route::get('descargas/{export}', [ReportController::class, 'download'])->whereUuid('export')->name('download');
        Route::get('{report}', [ReportController::class, 'show'])->where('report', '[a-z-]+')->name('show');
        Route::post('{report}/exportar', [ReportController::class, 'export'])->where('report', '[a-z-]+')->middleware('throttle:10,1')->name('export');
    });
