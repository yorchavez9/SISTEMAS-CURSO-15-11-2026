<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\BatchKind;
use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Jobs\IssueSunatBatchJob;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\SunatBatch;
use App\Domain\Billing\Models\SunatBatchItem;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Sales\Actions\VoidSaleAction;
use App\Domain\Sales\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Elige y ejecuta la vía de anulación (docs/analisis/08 F23):
 *
 * | Documento               | Estado      | Plazo        | Vía                        |
 * |-------------------------|-------------|--------------|----------------------------|
 * | Factura, NC, ND (F…)    | aceptado    | ≤ plazo      | Comunicación de baja (RA)  |
 * | Boleta y sus notas (B…) | aceptado    | ≤ plazo      | Resumen de anulación (RC)  |
 * | Factura o boleta        | aceptado    | > plazo      | Nota de crédito motivo 01  |
 * | Cualquiera              | no aceptado | —            | Anulación local            |
 *
 * El plazo es una preferencia (`void_deadline_days`, hoy 7 días).
 */
class VoidingService
{
    public function __construct(
        private readonly Preferences $preferences,
        private readonly CompanyContext $context,
        private readonly DocumentLogger $logger,
    ) {}

    /**
     * @return array{route: 'baja'|'resumen_anulacion'|'nota_credito'|'local'|'no_disponible', message: string, deadline: string, days_left: int, alert: bool}
     */
    public function plan(ElectronicDocument $document): array
    {
        $days = $this->preferences->integer('void_deadline_days');
        $deadline = $document->issue_date->copy()->addDays($days);
        $daysLeft = (int) now()->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false);
        $elapsed = (int) $document->issue_date->copy()->startOfDay()->diffInDays(now()->startOfDay());
        $base = ['deadline' => $deadline->toDateString(), 'days_left' => $daysLeft, 'alert' => $elapsed >= $this->preferences->integer('void_alert_days')];

        if ($document->status === ElectronicStatus::Voided) {
            return ['route' => 'no_disponible', 'message' => 'El comprobante ya está anulado.'] + $base;
        }

        if ($document->document_type === ElectronicDocumentType::DispatchGuide && ! $document->status->allowsLocalVoid()) {
            return ['route' => 'no_disponible', 'message' => 'La colección de la API no incluye la baja de guías de remisión: si el traslado no se realizó, emite una nueva guía o gestiónalo en SUNAT.'] + $base;
        }

        if ($document->status->allowsLocalVoid()) {
            return ['route' => 'local', 'message' => 'El comprobante no existe para SUNAT: se anula solo en el sistema.'] + $base;
        }

        if ($document->status !== ElectronicStatus::Accepted) {
            return ['route' => 'no_disponible', 'message' => "El comprobante está «{$document->status->label()}»: espera a que SUNAT responda."] + $base;
        }

        if ($this->hasActiveVoid($document)) {
            return ['route' => 'no_disponible', 'message' => 'Ya hay una anulación en proceso para este comprobante.'] + $base;
        }

        if ($daysLeft >= 0) {
            $boleta = str_starts_with($document->series, 'B');

            return [
                'route' => $boleta ? 'resumen_anulacion' : 'baja',
                'message' => $boleta
                    ? "Se anulará con un resumen diario de anulación (RC). Plazo hasta el {$deadline->format('d/m/Y')}."
                    : "Se enviará una comunicación de baja (RA). Plazo hasta el {$deadline->format('d/m/Y')}.",
            ] + $base;
        }

        if ($document->document_type->acceptsNotes()) {
            return ['route' => 'nota_credito', 'message' => "Venció el plazo de {$days} días: se anula con una nota de crédito por anulación de la operación (motivo 01)."] + $base;
        }

        return ['route' => 'no_disponible', 'message' => "Venció el plazo de {$days} días para dar de baja esta nota."] + $base;
    }

    /**
     * Ejecuta la vía local o crea el lote de baja/resumen. La vía «nota de
     * crédito» se hace desde el asistente de notas.
     */
    public function request(User $user, ElectronicDocument $document, string $reason): ?SunatBatch
    {
        $plan = $this->plan($document);

        if ($plan['route'] === 'local') {
            $this->voidLocally($user, $document, $reason);

            return null;
        }

        if (! in_array($plan['route'], ['baja', 'resumen_anulacion'], true)) {
            throw ValidationException::withMessages(['document' => $plan['message']]);
        }

        $kind = BatchKind::from($plan['route']);
        $settings = $this->context->companyOrFail()->settingsOrDefault();

        $batch = DB::transaction(function () use ($user, $document, $reason, $kind, $settings): SunatBatch {
            ElectronicDocument::query()->lockForUpdate()->findOrFail($document->id);

            if ($this->hasActiveVoid($document)) {
                throw ValidationException::withMessages(['document' => 'Ya hay una anulación en proceso para este comprobante.']);
            }

            $batch = SunatBatch::create([
                'kind' => $kind,
                'reference_date' => $document->issue_date->toDateString(),
                'idempotency_key' => (string) Str::uuid(),
                'send_mode' => $settings->auto_send ? 'automatico' : 'manual',
                'status' => ElectronicStatus::Pending,
                'user_id' => $user->id,
            ]);
            $batch->items()->create(['electronic_document_id' => $document->id, 'reason' => mb_substr($reason, 0, 250)]);
            $this->logger->log($document, 'anulacion', "Anulación solicitada por {$kind->label()} ({$batch->code()}): {$reason}.", 'warning', user: $user);

            return $batch;
        });

        if ($this->preferences->boolean('billing_enabled')) {
            IssueSunatBatchJob::dispatch($batch->id, $batch->company_id);
        }

        return $batch;
    }

    private function voidLocally(User $user, ElectronicDocument $document, string $reason): void
    {
        $sale = $document->source;

        if ($sale instanceof Sale) {
            app(VoidSaleAction::class)->execute($user, $sale, $reason);

            return;
        }

        $document->forceFill(['status' => ElectronicStatus::Voided, 'next_check_at' => null])->save();
        $this->logger->log($document, 'anulacion', "Anulado en el sistema: no existía en SUNAT. {$reason}", 'warning', user: $user);
    }

    private function hasActiveVoid(ElectronicDocument $document): bool
    {
        return SunatBatchItem::query()
            ->where('electronic_document_id', $document->id)
            ->whereHas('batch', fn ($q) => $q->whereIn('kind', [BatchKind::Voiding->value, BatchKind::SummaryVoiding->value])
                ->whereNotIn('status', [ElectronicStatus::Rejected->value, ElectronicStatus::Voided->value]))
            ->where('result', '!=', 'rechazado')
            ->exists();
    }
}
