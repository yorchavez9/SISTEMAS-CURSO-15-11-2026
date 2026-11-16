<?php

use App\Http\Controllers\Catalog\ProductSearchController;
use App\Http\Controllers\Inventory\AdjustmentController;
use App\Http\Controllers\Inventory\KardexController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\Inventory\TransferController;
use App\Http\Controllers\Inventory\WarehouseController;
use Illuminate\Support\Facades\Route;

/*
| Inventario (Fase 6). Ver requiere inventory.view; cada acción exige su
| permiso: adjust, approve, transfer o warehouses.
*/

Route::middleware(['auth', 'verified', 'company'])->group(function () {
    Route::get('catalogo/productos/buscar', ProductSearchController::class)
        ->middleware(['throttle:120,1'])
        ->name('catalog.products.search');

    Route::middleware('can:inventory.view')->prefix('inventario')->name('inventory.')->group(function () {
        Route::get('stock', [StockController::class, 'index'])->name('stock.index');
        Route::put('stock/{stock}/minimo', [StockController::class, 'updateMin'])->whereNumber('stock')->name('stock.min');

        Route::get('kardex', KardexController::class)->name('kardex');

        Route::get('ajustes', [AdjustmentController::class, 'index'])->name('adjustments.index');
        Route::get('ajustes/crear', [AdjustmentController::class, 'create'])->middleware('can:inventory.adjust')->name('adjustments.create');
        Route::post('ajustes', [AdjustmentController::class, 'store'])->name('adjustments.store');
        Route::get('ajustes/{adjustment}', [AdjustmentController::class, 'show'])->whereNumber('adjustment')->name('adjustments.show');
        Route::post('ajustes/{adjustment}/aprobar', [AdjustmentController::class, 'approve'])->whereNumber('adjustment')->name('adjustments.approve');
        Route::post('ajustes/{adjustment}/anular', [AdjustmentController::class, 'cancel'])->whereNumber('adjustment')->name('adjustments.cancel');

        Route::get('transferencias', [TransferController::class, 'index'])->name('transfers.index');
        Route::get('transferencias/crear', [TransferController::class, 'create'])->middleware('can:inventory.transfer')->name('transfers.create');
        Route::post('transferencias', [TransferController::class, 'store'])->name('transfers.store');
        Route::get('transferencias/{transfer}', [TransferController::class, 'show'])->whereNumber('transfer')->name('transfers.show');
        Route::post('transferencias/{transfer}/enviar', [TransferController::class, 'send'])->whereNumber('transfer')->name('transfers.send');
        Route::post('transferencias/{transfer}/recibir', [TransferController::class, 'receive'])->whereNumber('transfer')->name('transfers.receive');
        Route::post('transferencias/{transfer}/anular', [TransferController::class, 'cancel'])->whereNumber('transfer')->name('transfers.cancel');

        Route::get('almacenes', [WarehouseController::class, 'index'])->name('warehouses.index');
        Route::post('almacenes', [WarehouseController::class, 'store'])->name('warehouses.store');
        Route::put('almacenes/{warehouse}', [WarehouseController::class, 'update'])->whereNumber('warehouse')->name('warehouses.update');
        Route::post('almacenes/{warehouse}/predeterminado', [WarehouseController::class, 'makeDefault'])->whereNumber('warehouse')->name('warehouses.default');
        Route::delete('almacenes/{warehouse}', [WarehouseController::class, 'destroy'])->whereNumber('warehouse')->name('warehouses.destroy');
    });
});
