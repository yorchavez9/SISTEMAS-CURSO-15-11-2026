<?php

use App\Http\Controllers\Cash\CashController;
use App\Http\Controllers\Cash\CashRegisterController;
use App\Http\Controllers\Customers\CustomerSearchController;
use App\Http\Controllers\Sales\PosController;
use App\Http\Controllers\Sales\SaleController;
use Illuminate\Support\Facades\Route;

/*
| Ventas y caja (Fase 7). Ver ventas requiere sales.view; el POS, sales.create;
| la caja, cash.open o cash.view.all. Cada acción revalida su permiso.
*/

Route::middleware(['auth', 'verified', 'company'])->group(function () {
    Route::get('clientes/buscar', CustomerSearchController::class)
        ->middleware(['can:customers.view', 'throttle:120,1'])
        ->name('customers.search');

    Route::get('ventas/pos', [PosController::class, 'show'])->middleware('can:sales.create')->name('sales.pos');
    Route::post('ventas', [PosController::class, 'store'])->middleware('throttle:60,1')->name('sales.store');

    Route::middleware('can:sales.view')->group(function () {
        Route::get('ventas', [SaleController::class, 'index'])->name('sales.index');
        Route::get('ventas/{sale}', [SaleController::class, 'show'])->whereNumber('sale')->name('sales.show');
        Route::post('ventas/{sale}/anular', [SaleController::class, 'void'])->whereNumber('sale')->name('sales.void');
        Route::post('ventas/{sale}/cobros', [SaleController::class, 'collect'])->whereNumber('sale')->name('sales.collect');
    });

    // Acceso a la caja: cash.open, cash.view.all o cash.close.any (lo valida CashController).
    Route::prefix('caja')->name('cash.')->group(function () {
        Route::get('/', [CashController::class, 'index'])->name('index');
        Route::post('abrir', [CashController::class, 'open'])->name('open');
        Route::get('turnos/{session}', [CashController::class, 'show'])->whereNumber('session')->name('sessions.show');
        Route::post('turnos/{session}/movimientos', [CashController::class, 'movement'])->whereNumber('session')->name('sessions.movement');
        Route::post('turnos/{session}/cerrar', [CashController::class, 'close'])->whereNumber('session')->name('sessions.close');
    });

    Route::middleware('can:settings.company.manage')->prefix('caja/cajas')->name('cash.registers.')->group(function () {
        Route::get('/', [CashRegisterController::class, 'index'])->name('index');
        Route::post('/', [CashRegisterController::class, 'store'])->name('store');
        Route::put('{register}', [CashRegisterController::class, 'update'])->whereNumber('register')->name('update');
        Route::delete('{register}', [CashRegisterController::class, 'destroy'])->whereNumber('register')->name('destroy');
    });
});
