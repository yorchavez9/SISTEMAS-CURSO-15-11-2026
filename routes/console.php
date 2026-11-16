<?php

use App\Http\Controllers\HealthController;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Facturación electrónica: estado de comprobantes pendientes en SUNAT.
Schedule::command('billing:track')->everyMinute()->withoutOverlapping();

// Latido del programador: /salud avisa si deja de correr.
Schedule::call(fn () => Cache::put(HealthController::HEARTBEAT_KEY, now()->timestamp, 600))->everyMinute()->name('latido');

// Respaldo diario y prueba de restauración semanal.
Schedule::command('backup:run')->dailyAt('01:30')->withoutOverlapping();
Schedule::command('backup:verify')->weeklyOn(0, '04:00')->withoutOverlapping();

// Resumen diario de boletas: la hora de cada empresa es una preferencia.
Schedule::command('billing:daily-summary')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('reports:prune')->dailyAt('03:00');

// Fase 10: archivos fiscales faltantes o alterados se recuperan solos; el
// inventario se verifica contra el kardex (solo informa).
Schedule::command('billing:recover-files')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('inventory:verify')->dailyAt('02:45');
