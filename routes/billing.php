<?php

use App\Http\Controllers\Billing\BatchController;
use App\Http\Controllers\Billing\CorrectionController;
use App\Http\Controllers\Billing\ElectronicDocumentController;
use App\Http\Controllers\Billing\GuideController;
use App\Http\Controllers\Billing\NoteController;
use App\Http\Controllers\Billing\VerificationController;
use App\Http\Controllers\Billing\WebhookController;
use Illuminate\Support\Facades\Route;

/*
| Facturación electrónica (Fase 8). Ver requiere billing.view; emitir y
| enviar, billing.issue; liberar un resultado incierto, billing.retry.
*/

Route::middleware(['auth', 'verified', 'company', 'can:billing.view'])
    ->prefix('comprobantes')
    ->name('billing.')
    ->group(function () {
        Route::get('/', [ElectronicDocumentController::class, 'index'])->name('index');

        Route::get('verificar', [VerificationController::class, 'index'])->name('verify.index');
        Route::post('verificar', [VerificationController::class, 'external'])->middleware('throttle:20,1')->name('verify.external');
        Route::post('{document}/verificar', [VerificationController::class, 'own'])->whereNumber('document')->middleware('throttle:20,1')->name('verify.own');
        Route::post('{document}/recuperar-cdr', [VerificationController::class, 'cdr'])->whereNumber('document')->middleware('throttle:20,1')->name('cdr');

        Route::get('guias/crear', [GuideController::class, 'create'])->name('guides.create');
        Route::post('guias', [GuideController::class, 'store'])->middleware('throttle:30,1')->name('guides.store');

        Route::get('lotes', [BatchController::class, 'index'])->name('batches.index');
        Route::post('lotes/resumen', [BatchController::class, 'summary'])->middleware('throttle:10,1')->name('batches.summary');
        Route::get('lotes/{batch}', [BatchController::class, 'show'])->whereNumber('batch')->name('batches.show');
        Route::post('lotes/{batch}/emitir', [BatchController::class, 'issue'])->whereNumber('batch')->middleware('throttle:30,1')->name('batches.issue');
        Route::post('lotes/{batch}/consultar', [BatchController::class, 'refresh'])->whereNumber('batch')->middleware('throttle:30,1')->name('batches.refresh');
        Route::post('lotes/{batch}/enviar', [BatchController::class, 'send'])->whereNumber('batch')->middleware('throttle:30,1')->name('batches.send');
        Route::get('{document}/corregir', [CorrectionController::class, 'edit'])->whereNumber('document')->name('correct.edit');
        Route::put('{document}/corregir', [CorrectionController::class, 'update'])->whereNumber('document')->middleware('throttle:20,1')->name('correct.update');
        Route::delete('{document}', [CorrectionController::class, 'destroy'])->whereNumber('document')->middleware('throttle:20,1')->name('destroy');
        Route::post('{document}/anular', [BatchController::class, 'void'])->whereNumber('document')->middleware('throttle:20,1')->name('void');
        Route::get('{document}', [ElectronicDocumentController::class, 'show'])->whereNumber('document')->name('show');
        Route::post('{document}/emitir', [ElectronicDocumentController::class, 'issue'])->whereNumber('document')->middleware('throttle:30,1')->name('issue');
        Route::post('{document}/consultar', [ElectronicDocumentController::class, 'refresh'])->whereNumber('document')->middleware('throttle:30,1')->name('refresh');
        Route::post('{document}/enviar', [ElectronicDocumentController::class, 'send'])->whereNumber('document')->middleware('throttle:30,1')->name('send');
        Route::post('{document}/liberar', [ElectronicDocumentController::class, 'release'])->whereNumber('document')->name('release');
        Route::get('{document}/notas/{kind}', [NoteController::class, 'create'])->whereNumber('document')->whereIn('kind', ['credito', 'debito'])->name('notes.create');
        Route::post('{document}/notas/{kind}', [NoteController::class, 'store'])->whereNumber('document')->whereIn('kind', ['credito', 'debito'])->middleware('throttle:30,1')->name('notes.store');
        Route::post('{document}/devolucion', [NoteController::class, 'refund'])->whereNumber('document')->name('notes.refund');
        Route::get('{document}/estado', [ElectronicDocumentController::class, 'status'])->whereNumber('document')->middleware('throttle:60,1')->name('status');
        Route::get('{document}/archivos/{kind}', [ElectronicDocumentController::class, 'download'])->whereNumber('document')->middleware('throttle:60,1')->name('download');
    });

// Webhook de la API (público, autenticado por token; sin sesión ni CSRF).
Route::post('webhooks/sunat-api/{company}/{token}', WebhookController::class)
    ->where(['company' => '[0-9a-fA-F-]{36}', 'token' => '[A-Za-z0-9]{20,100}'])
    ->middleware('throttle:120,1')
    ->name('webhooks.sunat-api');
