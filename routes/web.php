<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Company\CompanyOnboardingController;
use App\Http\Controllers\Company\CompanySwitchController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

// Monitoreo externo (token en HEALTH_TOKEN; sin token, 404).
Route::get('salud', HealthController::class)->middleware('throttle:30,1')->name('health');

// Sin empresa activa: alta de la primera empresa o aviso de acceso revocado.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('empresas/crear', [CompanyOnboardingController::class, 'create'])->name('companies.create');
    Route::post('empresas', [CompanyOnboardingController::class, 'store'])->name('companies.store');
    Route::get('empresas/sin-acceso', [CompanyOnboardingController::class, 'noAccess'])->name('companies.no-access');
});

Route::middleware(['auth', 'verified', 'company'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::post('empresas/cambiar', CompanySwitchController::class)->name('companies.switch');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('can:users.manage')->group(function () {
            Route::get('usuarios', [UserController::class, 'index'])->name('users.index');
            Route::post('usuarios', [UserController::class, 'store'])->name('users.store');
            Route::put('usuarios/{user}', [UserController::class, 'update'])->whereNumber('user')->name('users.update');
        });

        Route::middleware('can:roles.manage')->group(function () {
            Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
            Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
            Route::put('roles/{role}', [RoleController::class, 'update'])->whereNumber('role')->name('roles.update');
            Route::delete('roles/{role}', [RoleController::class, 'destroy'])->whereNumber('role')->name('roles.destroy');
        });

        Route::get('actividad', [ActivityLogController::class, 'index'])
            ->middleware('can:activity.view')
            ->name('activity.index');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/configuration.php';
require __DIR__.'/catalog.php';
require __DIR__.'/inventory.php';
require __DIR__.'/sales.php';
require __DIR__.'/billing.php';
require __DIR__.'/reports.php';
