<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\BatchKind;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\SunatBatch;
use App\Domain\Billing\Models\SunatBatchItem;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Sales\Actions\VoidSaleAction;
use App\Domain\Sales\Models\Sale;
use App\Integrations\SunatApi\BatchApi;
use App\Integrations\SunatApi\Exceptions\ApiUnavailableException;
use App\Integrations\SunatApi\Exceptions\ApiValidationException;
use App\Integrations\SunatApi\Exceptions\SunatApiException;
use App\Integrations\SunatApi\Mapping\RemoteBatch;
use App\Integrations\SunatApi\SunatApiClientFactory;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Envío y seguimiento de bajas (RA) y resúmenes (RC). Mismas reglas que los
 * comprobantes: reserva compare-and-set, sin reintentos a ciegas, consulta
 * por ticket con backoff y efectos aplicados una sola vez al aceptarse.
 */
class BatchService
{
    public function __construct(
        private readonly SunatApiClientFactory $factory,
        private readonly Preferences $preferences,
        private readonly DocumentLogger $logger,
        private readonly ElectronicDocumentService $documents,
        private readonly VoidSaleAction $voidSale,
    ) {}

    public function issue(SunatBatch $batch, ?User $user = null): SunatBatch
    {
        $claimed = SunatBatch::query()->whereKey($batch->id)
            ->whereIn('status', [ElectronicStatus::Pending->value, ElectronicStatus::ValidationError->value])
            ->update(['status' => ElectronicStatus::Sending->value, 'attempts' => $batch->attempts + 1]);
        $batch->refresh();

        if ($claimed === 0) {
            return $batch;
        }

        $header = $this->preferences->string('billing_idempotency_header', $batch->company_id);

        try {
            $remote = $this->api($batch)->create($batch->kind->resource(), $this->payload($batch), $header !== '' ? [$header => $batch->idempotency_key] : []);
        } catch (ApiValidationException $e) {
            return $this->fail($batch, ElectronicStatus::ValidationError, $e->getMessage(), $user);
        } catch (ApiUnavailableException $e) {
            $batch->forceFill(['status' => ElectronicStatus::Uncertain, 'last_error' => $e->getMessage()])->save();
            $this->logItems($batch, 'timeout', "{$batch->kind->label()}: sin respuesta confiable de la API. Verifícalo antes de reintentar.", 'warning', $user);

            return $batch;
        } catch (SunatApiException $e) {
            return $this->fail($batch, ElectronicStatus::Pending, $e->getMessage(), $user);
        }

        $this->apply($batch, $remote, $user);

        return $batch;
    }

    public function refresh(SunatBatch $batch, ?User $user = null): SunatBatch
    {
        if ($batch->api_id === null) {
            throw ValidationException::withMessages(['batch' => 'El lote aún no está registrado en la API.']);
        }

        $batch->status_checks++;

        try {
            $remote = $this->api($batch)->status($batch->kind->resource(), $batch->api_id);
        } catch (SunatApiException $e) {
            $batch->last_error = $e->getMessage();
            $this->schedule($batch);
            $batch->save();

            return $batch;
        }

        $this->apply($batch, $remote, $user);

        return $batch;
    }

    public function send(SunatBatch $batch, User $user): SunatBatch
    {
        if ($batch->api_id === null || $batch->status !== ElectronicStatus::Registered) {
            throw ValidationException::withMessages(['batch' => 'Solo se envían lotes registrados en la API y pendientes en SUNAT.']);
        }

        try {
            $remote = $this->api($batch)->send($batch->kind->resource(), $batch->api_id);
        } catch (SunatApiException $e) {
            throw ValidationException::withMessages(['batch' => 'La API no aceptó el envío: '.$e->getMessage()]);
        }

        $this->apply($batch, $remote, $user);

        return $batch;
    }

    /**
     * Cuerpo según la colección: RA (#145), RC de anulación (#136) y RC de
     * envío (#135). `enviar_automatico:false` en modo manual (#137, #148).
     *
     * @return array<string, mixed>
     */
    public function payload(SunatBatch $batch): array
    {
        $batch->loadMissing('items.document');
        $payload = match ($batch->kind) {
            BatchKind::Voiding => [
                'fecha_generacion' => $batch->reference_date->toDateString(),
                'fecha_comunicacion' => now()->toDateString(),
                'detalles' => array_values($batch->items->map(fn (SunatBatchItem $i) => [
                    'tipo_documento' => $i->document->document_type->value,
                    'serie' => $i->document->series,
                    'correlativo' => (string) $i->document->number,
                    'motivo' => (string) $i->reason,
                ])->all()),
            ],
            BatchKind::SummaryVoiding => [
                'fecha_resumen' => $batch->reference_date->toDateString(),
                'anular' => array_values($batch->items->map(fn (SunatBatchItem $i) => [
                    'id' => $i->document->api_id,
                    'motivo' => (string) $i->reason,
                ])->all()),
            ],
            BatchKind::Summary => ['fecha_resumen' => $batch->reference_date->toDateString()],
        };

        if ($batch->send_mode === 'manual') {
            $payload['enviar_automatico'] = false;
        }

        return $payload;
    }

    private function apply(SunatBatch $batch, RemoteBatch $remote, ?User $user): void
    {
        $status = match ($remote->sunatStatus) {
            'aceptado' => ElectronicStatus::Accepted,
            'rechazado' => ElectronicStatus::Rejected,
            default => ElectronicStatus::Registered,
        };

        $batch->forceFill([
            'api_id' => $remote->apiId ?? $batch->api_id,
            'ticket' => $remote->ticket ?? $batch->ticket,
            'status' => $status,
            'sunat_status' => $remote->sunatStatus ?? $batch->sunat_status,
            'sunat_code' => $remote->sunatCode ?? $batch->sunat_code,
            'sunat_description' => $remote->sunatDescription !== null ? mb_substr($remote->sunatDescription, 0, 1000) : $batch->sunat_description,
            'last_error' => $status === ElectronicStatus::Rejected ? $remote->sunatDescription : null,
            'accepted_at' => $status === ElectronicStatus::Accepted ? ($batch->accepted_at ?? now()) : $batch->accepted_at,
        ]);

        if ($status === ElectronicStatus::Registered) {
            $this->schedule($batch);
        } else {
            $batch->next_check_at = null;
        }

        $batch->save();

        $message = match ($status) {
            ElectronicStatus::Accepted => "{$batch->kind->label()} {$batch->code()} aceptado por SUNAT.",
            ElectronicStatus::Rejected => "{$batch->kind->label()} {$batch->code()} rechazado: ".($remote->sunatDescription ?? 'sin detalle').'.',
            default => "{$batch->kind->label()} {$batch->code()} registrado".($remote->ticket ? " (ticket {$remote->ticket})" : '').'; esperando a SUNAT.',
        };
        $this->logItems($batch, 'lote', $message, $status === ElectronicStatus::Rejected ? 'error' : 'info', $user);

        if ($status === ElectronicStatus::Accepted) {
            $this->applyEffects($batch, $remote, $user);
        }

        if ($status === ElectronicStatus::Rejected) {
            $batch->items()->update(['result' => 'rechazado', 'result_message' => $remote->sunatDescription !== null ? mb_substr($remote->sunatDescription, 0, 500) : null]);
        }
    }

    /**
     * Efectos del lote aceptado, una sola vez: anula los documentos (y sus
     * ventas) o los da por aceptados (resumen de envío).
     */
    private function applyEffects(SunatBatch $batch, RemoteBatch $remote, ?User $user): void
    {
        DB::transaction(function () use ($batch, $remote, $user): void {
            $locked = SunatBatch::query()->lockForUpdate()->findOrFail($batch->id);

            if ($locked->effects_applied_at !== null) {
                return;
            }

            foreach ($locked->items()->with('document')->get() as $item) {
                $document = $item->document;
                $remoteItem = $this->remoteItem($remote, $document);
                $accepted = $remoteItem === null || $remoteItem['status'] === null || $remoteItem['status'] === 'aceptado' || $remoteItem['status'] === 'anulado';

                $item->update([
                    'result' => $accepted ? 'aceptado' : 'rechazado',
                    'result_message' => $remoteItem['message'] ?? null,
                ]);

                if (! $accepted) {
                    $this->logger->log($document, 'lote', "SUNAT no aceptó este comprobante dentro de {$locked->code()}: ".($remoteItem['message'] ?? 'sin detalle').'.', 'error', user: $user);

                    continue;
                }

                if ($locked->kind->voids()) {
                    $this->voidDocument($document, $item, $locked, $user);
                } else {
                    $document->forceFill([
                        'status' => ElectronicStatus::Accepted,
                        'sunat_status' => 'aceptado',
                        'accepted_at' => $document->accepted_at ?? now(),
                        'next_check_at' => null,
                    ])->save();
                    $this->logger->log($document, 'lote', "Aceptado por SUNAT en el resumen {$locked->code()}.", user: $user);
                    $this->documents->syncSale($document);
                }
            }

            $locked->forceFill(['effects_applied_at' => now()])->save();
        });

        // Archivos de las boletas del resumen (fuera de la transacción).
        if ($batch->kind === BatchKind::Summary) {
            foreach ($batch->items()->with('document')->where('result', 'aceptado')->get() as $item) {
                $this->documents->downloadFiles($item->document);
            }
        }
    }

    private function voidDocument(ElectronicDocument $document, SunatBatchItem $item, SunatBatch $batch, ?User $user): void
    {
        $document->forceFill(['status' => ElectronicStatus::Voided, 'sunat_status' => 'anulado', 'next_check_at' => null])->save();
        $this->logger->log($document, 'anulacion', "Anulado ante SUNAT por {$batch->kind->label()} {$batch->code()}: {$item->reason}.", 'warning', user: $user);

        $sale = $document->source;

        if ($sale instanceof Sale) {
            $this->voidSale->afterFiscalVoid($sale, $document, (string) $item->reason, $user);

            return;
        }

        if ($document->document_type->isNote() && $document->effects_applied_at !== null) {
            // Los efectos de una nota anulada (stock, deuda, devolución) no se revierten solos.
            $this->logger->log($document, 'anulacion', 'La nota ya había aplicado sus efectos (stock, deuda o devolución): revísalos y corrígelos con un ajuste si corresponde.', 'warning', user: $user);
        }
    }

    /**
     * @return array{api_id: int|null, series: string|null, number: int|null, status: string|null, message: string|null}|null
     */
    private function remoteItem(RemoteBatch $remote, ElectronicDocument $document): ?array
    {
        foreach ($remote->items as $item) {
            if (($item['api_id'] !== null && $item['api_id'] === $document->api_id)
                || ($item['series'] === $document->series && $item['number'] === $document->number)) {
                return $item;
            }
        }

        return null;
    }

    private function fail(SunatBatch $batch, ElectronicStatus $status, string $message, ?User $user): SunatBatch
    {
        $batch->forceFill(['status' => $status, 'last_error' => mb_substr($message, 0, 1000)])->save();
        $this->logItems($batch, 'lote', "{$batch->kind->label()}: {$message}", 'error', $user);

        return $batch;
    }

    private function logItems(SunatBatch $batch, string $event, string $message, string $level, ?User $user): void
    {
        foreach ($batch->items()->with('document')->get() as $item) {
            $this->logger->log($item->document, $event, $message, $level, user: $user);
        }
    }

    private function schedule(SunatBatch $batch): void
    {
        $max = $this->preferences->integer('billing_poll_max_attempts', $batch->company_id);

        if ($batch->status_checks >= $max) {
            $batch->status = ElectronicStatus::NeedsReview;
            $batch->next_check_at = null;

            return;
        }

        $batch->next_check_at = $this->nextCheck($batch);
    }

    private function nextCheck(SunatBatch $batch): CarbonInterface
    {
        $initial = max(5, $this->preferences->integer('billing_poll_initial_seconds', $batch->company_id));

        return now()->addSeconds((int) min(3600, $initial * (4 ** min($batch->status_checks, 6))));
    }

    private function api(SunatBatch $batch): BatchApi
    {
        return $this->factory->batchesFor(Company::query()->findOrFail($batch->company_id));
    }
}
