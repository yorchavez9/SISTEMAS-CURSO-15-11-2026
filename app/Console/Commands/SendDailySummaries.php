<?php

namespace App\Console\Commands;

use App\Domain\Billing\Services\DailySummaryService;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Models\CompanySetting;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use Illuminate\Console\Command;
use Throwable;

/**
 * Resumen diario automático: para cada empresa con boletas por resumen y la
 * preferencia activa, a partir de la hora configurada crea el resumen de
 * cada fecha pendiente hasta hoy (también recupera días anteriores).
 */
class SendDailySummaries extends Command
{
    protected $signature = 'billing:daily-summary {--force : Ignora la hora configurada}';

    protected $description = 'Crea y envía los resúmenes diarios de boletas pendientes';

    public function handle(CompanyContext $context, DailySummaryService $summaries, Preferences $preferences): int
    {
        $companyIds = CompanySetting::withoutGlobalScope('company')->where('boleta_send_mode', 'resumen')->pluck('company_id');
        $created = 0;

        foreach (Company::query()->whereIn('id', $companyIds)->get() as $company) {
            $context->run($company, function () use ($summaries, $preferences, &$created): void {
                if (! $preferences->boolean('billing_summary_auto')) {
                    return;
                }

                $today = now()->toDateString();
                $timeReached = now()->format('H:i') >= $preferences->string('billing_summary_time');

                foreach ($summaries->pendingDates() as $date) {
                    if ($date > $today || ($date === $today && ! $timeReached && ! $this->option('force'))) {
                        continue;
                    }

                    try {
                        $summaries->create($date);
                        $created++;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });
        }

        $this->info("Resúmenes creados: {$created}");

        return self::SUCCESS;
    }
}
