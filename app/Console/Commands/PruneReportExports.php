<?php

namespace App\Console\Commands;

use App\Domain\Company\Settings\Preferences;
use App\Domain\Reports\Models\ReportExport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Borra las exportaciones vencidas (archivo y registro) según los días de
 * conservación de cada empresa.
 */
class PruneReportExports extends Command
{
    protected $signature = 'reports:prune';

    protected $description = 'Elimina las exportaciones de reportes vencidas';

    public function handle(Preferences $preferences): int
    {
        $deleted = 0;
        $companies = ReportExport::withoutGlobalScope('company')->distinct()->pluck('company_id');

        foreach ($companies as $companyId) {
            $days = max(1, $preferences->integer('reports_retention_days', (int) $companyId));

            ReportExport::withoutGlobalScope('company')
                ->where('company_id', $companyId)
                ->where('created_at', '<', now()->subDays($days))
                ->chunkById(200, function ($exports) use (&$deleted): void {
                    foreach ($exports as $export) {
                        if ($export->path !== null) {
                            Storage::disk($export->disk ?? 'local')->delete($export->path);
                        }
                        $export->delete();
                        $deleted++;
                    }
                });
        }

        $this->info("Exportaciones eliminadas: {$deleted}.");

        return self::SUCCESS;
    }
}
