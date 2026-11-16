<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\BatchKind;
use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Jobs\IssueSunatBatchJob;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\SunatBatch;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Resumen diario de boletas «solo registro» (#135). La API toma todas las
 * boletas pendientes de la fecha; en local se registran como ítems para
 * reflejar el resultado en cada una.
 */
class DailySummaryService
{
    public function __construct(
        private readonly Preferences $preferences,
        private readonly CompanyContext $context,
        private readonly DocumentLogger $logger,
    ) {}

    /**
     * Boletas pendientes de resumen (aún no incluidas en uno vigente).
     *
     * @return Builder<ElectronicDocument>
     */
    public function pending(): Builder
    {
        return ElectronicDocument::query()
            ->where('document_type', ElectronicDocumentType::Receipt)
            ->where('send_mode', 'resumen')
            ->where('status', ElectronicStatus::Registered)
            ->whereDoesntHave('batchItems', fn (Builder $q) => $q->where('result', '!=', 'rechazado')
                ->whereHas('batch', fn (Builder $b) => $b->where('kind', BatchKind::Summary->value)
                    ->whereNotIn('status', [ElectronicStatus::Rejected->value])));
    }

    /**
     * @return list<string> fechas (Y-m-d) con boletas pendientes de resumen
     */
    public function pendingDates(): array
    {
        return array_values($this->pending()->orderBy('issue_date')->pluck('issue_date')
            ->map(fn ($d) => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : (string) $d)
            ->unique()->values()->all());
    }

    public function create(string $date, ?User $user = null): SunatBatch
    {
        $documents = $this->pending()->whereDate('issue_date', $date)->get();

        if ($documents->isEmpty()) {
            throw ValidationException::withMessages(['date' => "No hay boletas pendientes de resumen del {$date}."]);
        }

        $settings = $this->context->companyOrFail()->settingsOrDefault();

        $batch = DB::transaction(function () use ($documents, $date, $user, $settings): SunatBatch {
            $batch = SunatBatch::create([
                'kind' => BatchKind::Summary,
                'reference_date' => $date,
                'idempotency_key' => (string) Str::uuid(),
                'send_mode' => $settings->auto_send ? 'automatico' : 'manual',
                'status' => ElectronicStatus::Pending,
                'user_id' => $user?->id,
            ]);

            foreach ($documents as $document) {
                $batch->items()->create(['electronic_document_id' => $document->id]);
                $this->logger->log($document, 'lote', "Incluido en el resumen diario {$batch->code()}.", user: $user);
            }

            return $batch;
        });

        if ($this->preferences->boolean('billing_enabled')) {
            IssueSunatBatchJob::dispatch($batch->id, $batch->company_id);
        }

        return $batch;
    }
}
