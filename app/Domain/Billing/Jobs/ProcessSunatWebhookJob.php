<?php

namespace App\Domain\Billing\Jobs;

use App\Domain\Billing\Models\WebhookEvent;
use App\Domain\Billing\Services\WebhookService;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessSunatWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $eventId, public readonly int $companyId) {}

    public function handle(CompanyContext $context, WebhookService $service): void
    {
        $company = Company::query()->find($this->companyId);

        if ($company === null) {
            return;
        }

        $context->run($company, function () use ($service): void {
            $event = WebhookEvent::query()->find($this->eventId);

            if ($event !== null && $event->processed_at === null) {
                $service->process($event);
            }
        });
    }
}
