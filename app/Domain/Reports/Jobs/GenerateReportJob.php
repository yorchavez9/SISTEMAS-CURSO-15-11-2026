<?php

namespace App\Domain\Reports\Jobs;

use App\Domain\Company\Models\Company;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Reports\Fiscal\FiscalReportService;
use App\Domain\Reports\Models\ReportExport;
use App\Domain\Reports\ReportRegistry;
use App\Domain\Reports\Services\ReportTooLargeException;
use App\Domain\Reports\Services\ReportWriter;
use App\Domain\Reports\Support\ReportParameters;
use App\Integrations\SunatApi\Exceptions\SunatApiException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Genera el archivo de una exportación. Un solo intento: si falla, queda en
 * «error» con un mensaje claro y el usuario puede pedirla otra vez.
 */
class GenerateReportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $exportId, public readonly int $companyId)
    {
        $this->afterCommit();
    }

    public function handle(CompanyContext $context, ReportRegistry $registry, ReportWriter $writer, Preferences $preferences, FiscalReportService $fiscal): void
    {
        $company = Company::query()->find($this->companyId);

        if ($company === null) {
            return;
        }

        $context->run($company, function () use ($company, $registry, $writer, $preferences, $fiscal): void {
            $export = ReportExport::query()->find($this->exportId);

            if ($export === null || $export->status !== ReportExport::PENDING) {
                return;
            }

            $export->forceFill(['status' => ReportExport::PROCESSING, 'started_at' => now()])->save();
            $disk = Storage::disk('local');
            $path = sprintf('companies/%s/reports/%s.%s', $company->uuid, $export->uuid, $export->format);

            if (str_starts_with($export->report, FiscalReportService::EXPORT_PREFIX)) {
                $this->fromApi($export, $fiscal, $path);

                return;
            }

            $report = $registry->find($export->report);

            try {
                if ($report === null) {
                    throw new ReportTooLargeException('El reporte ya no existe.');
                }

                $disk->makeDirectory(dirname($path));
                $parameters = ReportParameters::fromArray($export->parameters);
                $rows = $export->format === 'pdf'
                    ? $writer->pdf($report, $parameters, $disk->path($path), max(1, $preferences->integer('reports_pdf_max_rows')))
                    : $writer->xlsx($report, $parameters, $disk->path($path));

                $export->forceFill([
                    'status' => ReportExport::READY,
                    'rows' => $rows,
                    'disk' => 'local',
                    'path' => $path,
                    'size' => $disk->size($path),
                    'finished_at' => now(),
                ])->save();
            } catch (Throwable $e) {
                $disk->delete($path);

                if (! $e instanceof ReportTooLargeException) {
                    report($e);
                }

                $export->forceFill([
                    'status' => ReportExport::FAILED,
                    'error' => $e instanceof ReportTooLargeException ? $e->getMessage() : 'No se pudo generar el reporte. Inténtalo de nuevo; si persiste, avisa al administrador.',
                    'finished_at' => now(),
                ])->save();
            }
        });
    }

    /**
     * Archivo generado por la API (Registro de Ventas, ZIP contable).
     */
    private function fromApi(ReportExport $export, FiscalReportService $fiscal, string $path): void
    {
        $disk = Storage::disk('local');

        try {
            $disk->makeDirectory(dirname($path));
            $file = $fiscal->download($export, $disk->path($path));

            $export->forceFill([
                'status' => ReportExport::READY,
                'disk' => 'local',
                'path' => $path,
                'size' => $file['size'],
                'finished_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            $disk->delete($path);

            if (! $e instanceof SunatApiException) {
                report($e);
            }

            $export->forceFill([
                'status' => ReportExport::FAILED,
                'error' => $e instanceof SunatApiException ? mb_substr('La API no entregó el archivo: '.$e->getMessage(), 0, 500) : 'No se pudo descargar el archivo de la API.',
                'finished_at' => now(),
            ])->save();
        }
    }
}
