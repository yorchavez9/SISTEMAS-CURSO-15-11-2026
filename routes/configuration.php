<?php

use App\Http\Controllers\Configuration\CertificateController;
use App\Http\Controllers\Configuration\CompanyProfileController;
use App\Http\Controllers\Configuration\DocumentSeriesController;
use App\Http\Controllers\Configuration\EstablishmentController;
use App\Http\Controllers\Configuration\IntegrationController;
use App\Http\Controllers\Configuration\OverviewController;
use App\Http\Controllers\Configuration\PaymentMethodController;
use App\Http\Controllers\Configuration\PreferencesController;
use App\Http\Controllers\Configuration\SyncController;
use App\Http\Controllers\Configuration\WebhookSettingsController;
use Illuminate\Support\Facades\Route;

/*
| Configuración de la empresa e integración con la API SUNAT
| (docs/analisis/05). Ver requiere `settings.view`; cada acción de escritura
| exige además su permiso (Form Request o controlador).
*/

Route::middleware(['auth', 'verified', 'company', 'can:settings.view'])
    ->prefix('configuracion')
    ->name('configuration.')
    ->group(function () {
        Route::get('/', OverviewController::class)->name('index');

        Route::get('preferencias', [PreferencesController::class, 'edit'])->name('preferences.edit');
        Route::put('preferencias', [PreferencesController::class, 'update'])->name('preferences.update');

        Route::get('medios-de-pago', [PaymentMethodController::class, 'index'])->name('payment-methods.index');
        Route::post('medios-de-pago', [PaymentMethodController::class, 'store'])->name('payment-methods.store');
        Route::put('medios-de-pago/{method}', [PaymentMethodController::class, 'update'])->whereNumber('method')->name('payment-methods.update');
        Route::delete('medios-de-pago/{method}', [PaymentMethodController::class, 'destroy'])->whereNumber('method')->name('payment-methods.destroy');

        Route::get('integracion', [IntegrationController::class, 'edit'])->name('integration.edit');
        Route::put('integracion', [IntegrationController::class, 'update'])->middleware('throttle:10,1')->name('integration.update');
        Route::post('integracion/probar', [IntegrationController::class, 'test'])->middleware('throttle:10,1')->name('integration.test');
        Route::post('integracion/regenerar', [IntegrationController::class, 'regenerate'])->middleware('throttle:3,10')->name('integration.regenerate');

        Route::post('integracion/webhook', [WebhookSettingsController::class, 'store'])->middleware('throttle:5,1')->name('webhook.store');
        Route::delete('integracion/webhook', [WebhookSettingsController::class, 'destroy'])->name('webhook.destroy');

        Route::get('empresa', [CompanyProfileController::class, 'edit'])->name('company.edit');
        Route::put('empresa', [CompanyProfileController::class, 'update'])->name('company.update');

        Route::get('sucursales', [EstablishmentController::class, 'index'])->name('establishments.index');
        Route::post('sucursales', [EstablishmentController::class, 'store'])->name('establishments.store');
        Route::put('sucursales/{establishment}', [EstablishmentController::class, 'update'])->whereNumber('establishment')->name('establishments.update');
        Route::delete('sucursales/{establishment}', [EstablishmentController::class, 'destroy'])->whereNumber('establishment')->name('establishments.destroy');
        Route::post('sucursales/{establishment}/predeterminada', [EstablishmentController::class, 'makeDefault'])->whereNumber('establishment')->name('establishments.default');

        Route::get('series', [DocumentSeriesController::class, 'index'])->name('series.index');
        Route::post('series', [DocumentSeriesController::class, 'store'])->name('series.store');
        Route::post('series/{series}/estado', [DocumentSeriesController::class, 'toggle'])->whereNumber('series')->name('series.toggle');
        Route::post('series/{series}/predeterminada', [DocumentSeriesController::class, 'makeDefault'])->whereNumber('series')->name('series.default');
        Route::delete('series/{series}', [DocumentSeriesController::class, 'destroy'])->whereNumber('series')->name('series.destroy');

        Route::get('certificados', [CertificateController::class, 'index'])->name('certificates.index');
        Route::post('certificados', [CertificateController::class, 'store'])->middleware('throttle:5,1')->name('certificates.store');

        Route::get('sincronizacion', [SyncController::class, 'index'])->name('sync.index');
        Route::post('sincronizacion', [SyncController::class, 'preview'])->middleware('throttle:10,1')->name('sync.preview');
        Route::post('sincronizacion/{log}/aplicar', [SyncController::class, 'apply'])->whereNumber('log')->name('sync.apply');
        Route::post('sincronizacion/{log}/descartar', [SyncController::class, 'discard'])->whereNumber('log')->name('sync.discard');
    });
