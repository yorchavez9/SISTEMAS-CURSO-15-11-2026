<?php

namespace App\Console\Commands;

use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Services\FileRecoveryService;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use Illuminate\Console\Command;
use Throwable;

/**
 * Revisa los archivos fiscales de los comprobantes aceptados o anulados y
 * recupera los que faltan o están alterados (API y, para el CDR, SUNAT).
 */
class RecoverDocumentFiles extends Command
{
    protected $signature = 'billing:recover-files
        {--company= : RUC de una empresa (por defecto, todas)}
        {--since= : Solo comprobantes emitidos desde esta fecha (AAAA-MM-DD)}
        {--dry-run : Solo informa, no descarga}';

    protected $description = 'Recupera XML, CDR y PDF faltantes o alterados de los comprobantes';

    public function handle(CompanyContext $context, FileRecoveryService $recovery): int
    {
        $companies = Company::query()->when($this->option('company'), fn ($q, $ruc) => $q->where('ruc', $ruc))->get();
        $since = $this->option('since');
        $totals = ['documents' => 0, 'missing' => 0, 'recovered' => 0, 'failed' => 0];
        $dryRun = (bool) $this->option('dry-run');

        foreach ($companies as $company) {
            $context->run($company, function () use ($recovery, $since, $dryRun, &$totals, $company): void {
                ElectronicDocument::query()
                    ->whereNotNull('api_id')
                    ->whereIn('status', FileRecoveryService::STATUSES)
                    ->whereNotNull('accepted_at')
                    ->when(is_string($since) && $since !== '', fn ($q) => $q->whereDate('issue_date', '>=', $since))
                    ->chunkById(100, function ($documents) use ($recovery, $dryRun, &$totals, $company): void {
                        foreach ($documents as $document) {
                            $totals['documents']++;
                            try {
                                $result = $recovery->recover($document, $dryRun);
                            } catch (Throwable $e) {
                                report($e);
                                $this->error("{$company->ruc} {$document->fullNumber()}: {$e->getMessage()}");
                                $totals['failed']++;

                                continue;
                            }

                            if ($result['missing'] === []) {
                                continue;
                            }

                            $totals['missing'] += count($result['missing']);
                            $totals['recovered'] += count($result['recovered']);
                            $totals['failed'] += count($result['failed']);
                            $this->line(sprintf('%s %s: faltaban %s%s%s', $company->ruc, $document->fullNumber(), implode(', ', $result['missing']),
                                $result['recovered'] !== [] ? ' · recuperados: '.implode(', ', $result['recovered']) : '',
                                $result['failed'] !== [] ? ' · SIN RECUPERAR: '.implode(', ', $result['failed']) : ''));
                        }
                    });
            });
        }

        $this->info(sprintf('Comprobantes revisados: %d · archivos con problema: %d · recuperados: %d · sin recuperar: %d%s',
            $totals['documents'], $totals['missing'], $totals['recovered'], $totals['failed'], $dryRun ? ' (simulación)' : ''));

        return $totals['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
