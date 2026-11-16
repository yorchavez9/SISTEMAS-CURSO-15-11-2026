<?php

namespace App\Domain\Billing\Jobs;

use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Services\ElectronicDocumentService;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Emite un comprobante fuera de la transacción de la venta (el POS no
 * espera a SUNAT). Único por documento y sin reintentos automáticos: un
 * POST de emisión no se repite a ciegas (lo decide el servicio).
 */
class IssueElectronicDocumentJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function __construct(
        public readonly int $documentId,
        public readonly int $companyId,
    ) {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->documentId;
    }

    public function handle(CompanyContext $context, ElectronicDocumentService $service): void
    {
        $company = Company::query()->find($this->companyId);

        if ($company === null) {
            return;
        }

        $context->run($company, function () use ($service): void {
            $document = ElectronicDocument::query()->find($this->documentId);

            if ($document !== null) {
                $service->issue($document);
                // Como trabaja la API: registra y envía a SUNAT segundos después.
                $service->awaitFinal($document);
            }
        });
    }
}
