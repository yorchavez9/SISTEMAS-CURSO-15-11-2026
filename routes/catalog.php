<?php

use App\Http\Controllers\Catalog\CategoryController;
use App\Http\Controllers\Catalog\PriceListController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Catalog\SunatProductCodeController;
use App\Http\Controllers\Customers\CustomerController;
use App\Http\Controllers\Customers\DocumentLookupController;
use Illuminate\Support\Facades\Route;

/*
| Maestros: productos, categorías, listas de precios y clientes (Fase 5).
| Ver requiere *.view; escribir, *.manage (en Form Requests o controladores).
*/

Route::middleware(['auth', 'verified', 'company'])->group(function () {
    Route::middleware('can:products.view')->group(function () {
        Route::get('productos', [ProductController::class, 'index'])->name('products.index');
        Route::get('productos/crear', [ProductController::class, 'create'])->middleware('can:products.manage')->name('products.create');
        Route::post('productos', [ProductController::class, 'store'])->name('products.store');
        Route::get('productos/{product}/editar', [ProductController::class, 'edit'])->middleware('can:products.manage')->whereNumber('product')->name('products.edit');
        Route::put('productos/{product}', [ProductController::class, 'update'])->whereNumber('product')->name('products.update');
        Route::post('productos/{product}/estado', [ProductController::class, 'toggle'])->whereNumber('product')->name('products.toggle');
        Route::delete('productos/{product}', [ProductController::class, 'destroy'])->whereNumber('product')->name('products.destroy');
        Route::post('productos/{product}/imagenes', [ProductController::class, 'storeImage'])->whereNumber('product')->middleware('throttle:30,1')->name('products.images.store');
        Route::delete('productos/{product}/imagenes/{image}', [ProductController::class, 'destroyImage'])->whereNumber(['product', 'image'])->name('products.images.destroy');
        Route::post('productos/{product}/imagenes/{image}/principal', [ProductController::class, 'primaryImage'])->whereNumber(['product', 'image'])->name('products.images.primary');

        Route::get('catalogo/codigos-sunat', SunatProductCodeController::class)->middleware('throttle:60,1')->name('catalog.sunat-codes');

        Route::get('categorias', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('categorias', [CategoryController::class, 'store'])->name('categories.store');
        Route::put('categorias/{category}', [CategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
        Route::delete('categorias/{category}', [CategoryController::class, 'destroy'])->whereNumber('category')->name('categories.destroy');

        Route::get('listas-de-precios', [PriceListController::class, 'index'])->name('price-lists.index');
        Route::post('listas-de-precios', [PriceListController::class, 'store'])->name('price-lists.store');
        Route::put('listas-de-precios/{priceList}', [PriceListController::class, 'update'])->whereNumber('priceList')->name('price-lists.update');
        Route::delete('listas-de-precios/{priceList}', [PriceListController::class, 'destroy'])->whereNumber('priceList')->name('price-lists.destroy');
    });

    Route::middleware('can:customers.view')->group(function () {
        Route::get('clientes', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('clientes/crear', [CustomerController::class, 'create'])->middleware('can:customers.manage')->name('customers.create');
        Route::post('clientes', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('clientes/{customer}/editar', [CustomerController::class, 'edit'])->middleware('can:customers.manage')->whereNumber('customer')->name('customers.edit');
        Route::put('clientes/{customer}', [CustomerController::class, 'update'])->whereNumber('customer')->name('customers.update');
        Route::post('clientes/{customer}/estado', [CustomerController::class, 'toggle'])->whereNumber('customer')->name('customers.toggle');
        Route::delete('clientes/{customer}', [CustomerController::class, 'destroy'])->whereNumber('customer')->name('customers.destroy');
        Route::post('clientes/consultar-documento', DocumentLookupController::class)->middleware('throttle:20,1')->name('customers.lookup');
    });
});
