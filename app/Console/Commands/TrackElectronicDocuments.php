<?php

namespace App\Console\Commands;

use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\SunatBatch;
use App\Domain\Billing\Services\BatchService;
use App\Domain\Billing\Services\ElectronicDocumentService;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use Illuminate\Console\Command;
use Throwable;

/**
 * Seguimiento programado (cada minuto): consulta el estado de los
 * comprobantes registrados cuya próxima consulta venció y reintenta los
 * inciertos SOLO si la empresa configuró una cabecera de idempotencia.
 */
class TrackElectronicDocuments extends Command
{
    protected $signature = 'billing:track {--limit=100 : Máximo de comprobantes por ejecución}';

    protected $description = 'Consulta el estado de los comprobantes pendientes en la API SUNAT';

    public function handle(CompanyContext $context, ElectronicDocumentService $service, Preferences $preferences, BatchService $batchService): int
    {
        $due = ElectronicDocument::withoutGlobalScope('company')
            ->whereIn('status', [ElectronicStatus::Registered->value, ElectronicStatus::Uncertain->value])
            ->whereNotNull('next_check_at')
            ->where('next_check_at', '<=', now())
            ->orderBy('next_check_at')
            ->limit((int) $this->option('limit'))
            ->get(['id', 'company_id']);

        $processed = 0;

        foreach ($due->groupBy('company_id') as $companyId => $documents) {
            $company = Company::query()->find($companyId);

            if ($company === null) {
                continue;
            }

            $context->run($company, function () use ($documents, $service, $preferences, $company, &$processed): void {
                foreach ($documents as $row) {
                    $document = ElectronicDocument::query()->find($row->id);

                    if ($document === null) {
                        continue;
                    }

                    // Emitido con otra cuenta de la API: su ID no existe aquí.
                    if ($document->fromAnotherAccount()) {
                        $document->forceFill(['next_check_at' => null])->save();

                        continue;
                    }

                    try {
                        if ($document->status === ElectronicStatus::Uncertain) {
                            if ($document->api_id === null && $preferences->string('billing_idempotency_header', $company->id) !== '') {
                                $document->forceFill(['status' => ElectronicStatus::Pending])->save();
                                $service->issue($document);
                            }
                        } else {
                            $service->refresh($document);
                        }
                        $processed++;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });
        }

        // Bajas y resúmenes con ticket pendiente.
        $batches = SunatBatch::withoutGlobalScope('company')
            ->where('status', ElectronicStatus::Registered->value)
            ->whereNotNull('next_check_at')
            ->where('next_check_at', '<=', now())
            ->orderBy('next_check_at')
            ->limit((int) $this->option('limit'))
            ->get(['id', 'company_id']);

        foreach ($batches->groupBy('company_id') as $companyId => $rows) {
            $company = Company::query()->find($companyId);

            if ($company === null) {
                continue;
            }

            $context->run($company, function () use ($rows, $batchService, &$processed): void {
                foreach ($rows as $row) {
                    $batch = SunatBatch::query()->find($row->id);

                    try {
                        if ($batch !== null) {
                            $batchService->refresh($batch);
                            $processed++;
                        }
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });
        }

        $this->info("Comprobantes procesados: {$processed}");

        return self::SUCCESS;
    }
}
