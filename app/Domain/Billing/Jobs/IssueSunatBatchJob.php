<?php

namespace App\Domain\Billing\Jobs;

use App\Domain\Billing\Models\SunatBatch;
use App\Domain\Billing\Services\BatchService;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Envía una baja o un resumen. Único por lote, sin reintentos automáticos.
 */
class IssueSunatBatchJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function __construct(
        public readonly int $batchId,
        public readonly int $companyId,
    ) {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return 'batch-'.$this->batchId;
    }

    public function handle(CompanyContext $context, BatchService $service): void
    {
        $company = Company::query()->find($this->companyId);

        if ($company === null) {
            return;
        }

        $context->run($company, function () use ($service): void {
            $batch = SunatBatch::query()->find($this->batchId);

            if ($batch !== null) {
                $service->issue($batch);
            }
        });
    }
}
