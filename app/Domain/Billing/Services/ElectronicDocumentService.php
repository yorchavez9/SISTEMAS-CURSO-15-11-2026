<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\DocumentFile;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Sales\Enums\DocumentStatus;
use App\Domain\Sales\Models\Sale;
use App\Integrations\SunatApi\BillingApi;
use App\Integrations\SunatApi\Exceptions\ApiUnavailableException;
use App\Integrations\SunatApi\Exceptions\ApiValidationException;
use App\Integrations\SunatApi\Exceptions\SunatApiException;
use App\Integrations\SunatApi\Mapping\RemoteDocument;
use App\Integrations\SunatApi\SunatApiClientFactory;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo de vida del comprobante frente a la API (docs/analisis/06 §5):
 *
 *   por_emitir ─issue→ enviando ─2xx→ registrado ─consulta→ aceptado | rechazado
 *                         ├─422→ error_validacion (corregir y reintentar)
 *                         └─timeout/5xx→ incierto (no se reintenta a ciegas)
 *
 * La reserva `por_emitir → enviando` es un compare-and-set: dos workers no
 * pueden emitir el mismo documento. Un POST de emisión NUNCA se repite
 * automáticamente salvo que la empresa haya configurado una cabecera de
 * idempotencia confirmada por el proveedor.
 */
class ElectronicDocumentService
{
    public function __construct(
        private readonly SunatApiClientFactory $factory,
        private readonly PayloadBuilder $payloads,
        private readonly Preferences $preferences,
        private readonly DocumentLogger $logger,
    ) {}

    public function issue(ElectronicDocument $document, ?User $user = null): ElectronicDocument
    {
        $claimed = ElectronicDocument::query()
            ->whereKey($document->id)
            ->whereIn('status', [ElectronicStatus::Pending->value, ElectronicStatus::ValidationError->value])
            // Nunca un segundo POST de algo que ya existe en la API (se corrige con PUT).
            ->whereNull('api_id')
            ->update([
                'status' => ElectronicStatus::Sending->value,
                'attempts' => $document->attempts + 1,
                'last_attempt_at' => now(),
            ]);

        $document->refresh();

        if ($claimed === 0) {
            return $document;
        }

        $resource = $document->document_type->resource();
        $payload = $this->payloads->build($document);
        $hash = hash('sha256', (string) json_encode($payload));
        $header = $this->preferences->string('billing_idempotency_header', $document->company_id);
        $headers = $header !== '' ? [$header => $document->idempotency_key] : [];

        $this->logger->log($document, 'intento_envio', "Envío a la API (intento {$document->attempts}).", context: [
            'recurso' => $resource,
            'payload_hash' => $hash,
            'cambio_payload' => $document->payload_hash !== null && $document->payload_hash !== $hash,
        ], user: $user);
        $document->payload_hash = $hash;

        try {
            $remote = $this->api($document)->create($resource, $payload, $headers);
        } catch (ApiValidationException $e) {
            return $this->fail($document, ElectronicStatus::ValidationError, $e->getMessage(), ['errores' => $e->errors], $user);
        } catch (ApiUnavailableException $e) {
            $document->forceFill([
                'status' => ElectronicStatus::Uncertain,
                'last_error' => $e->getMessage(),
                // Solo se reintenta solo si hay idempotencia confirmada (billing:track).
                'next_check_at' => $header !== '' ? $this->nextCheck($document, 0) : null,
            ])->save();
            $this->logger->log($document, 'timeout', 'Sin respuesta confiable de la API: el comprobante pudo haberse registrado. Verifícalo antes de reintentar.', 'warning', ['detalle' => $e->getMessage()], $user);
            $this->syncSale($document);

            return $document;
        } catch (SunatApiException $e) {
            // 401, 403, 404…: la API no registró el documento.
            return $this->fail($document, ElectronicStatus::Pending, $e->getMessage(), ['http' => $e->getCode()], $user);
        }

        $this->applyRemote($document, $remote, 'respuesta', $user);

        return $document;
    }

    /**
     * Consulta el estado en la API (#74, #95). Programa la siguiente consulta
     * con backoff o marca «requiere revisión» al agotar los intentos.
     */
    public function refresh(ElectronicDocument $document, ?User $user = null): ElectronicDocument
    {
        if ($document->api_id === null) {
            throw ValidationException::withMessages(['document' => 'El comprobante aún no tiene identificador en la API: no se puede consultar.']);
        }

        $document->status_checks++;

        try {
            $remote = $this->api($document)->show($document->document_type->resource(), $document->api_id);
        } catch (SunatApiException $e) {
            $this->logger->log($document, 'consulta', 'No se pudo consultar el estado: '.$e->getMessage(), 'warning', user: $user);
            $this->scheduleOrGiveUp($document);
            $document->save();

            return $document;
        }

        $this->applyRemote($document, $remote, 'consulta', $user);

        return $document;
    }

    /**
     * Tiempo real: tras registrar, consulta cada pocos segundos hasta que
     * SUNAT responda (aceptado, rechazado, anulado) o se cumpla la espera
     * configurada. Lo que quede pendiente lo sigue la consulta programada.
     */
    public function awaitFinal(ElectronicDocument $document): ElectronicDocument
    {
        $wait = $this->preferences->integer('billing_realtime_wait_seconds', $document->company_id);
        $every = max(1, $this->preferences->integer('billing_realtime_poll_seconds', $document->company_id));
        $attempts = intdiv($wait, $every);

        for ($i = 0; $i < $attempts; $i++) {
            // «pendiente» por diseño (resumen o envío manual) no se espera.
            if ($document->api_id === null || $document->status !== ElectronicStatus::Registered || $document->sunat_status === 'pendiente') {
                break;
            }
            Sleep::for($every)->seconds();
            $this->refresh($document);
        }

        return $document;
    }

    /** Envío manual a SUNAT (#66, #102) cuando la empresa no envía al crear. */
    public function sendToSunat(ElectronicDocument $document, User $user): ElectronicDocument
    {
        if ($document->api_id === null || $document->status !== ElectronicStatus::Registered) {
            throw ValidationException::withMessages(['document' => 'Solo se envían comprobantes registrados en la API y pendientes en SUNAT.']);
        }

        try {
            $remote = $this->api($document)->send($document->document_type->resource(), $document->api_id);
        } catch (SunatApiException $e) {
            throw ValidationException::withMessages(['document' => 'La API no aceptó el envío: '.$e->getMessage()]);
        }

        $this->applyRemote($document, $remote, 'envio_manual', $user);

        return $document;
    }

    /**
     * Resultado incierto: la persona verificó en la API que el documento NO
     * se registró y autoriza un nuevo intento.
     */
    public function releaseUncertain(ElectronicDocument $document, User $user): ElectronicDocument
    {
        if ($document->status !== ElectronicStatus::Uncertain && $document->status !== ElectronicStatus::NeedsReview) {
            throw ValidationException::withMessages(['document' => 'El comprobante no está en un estado incierto.']);
        }

        if ($document->api_id !== null) {
            throw ValidationException::withMessages(['document' => 'El comprobante ya está registrado en la API: consulta su estado en lugar de reemitir.']);
        }

        $document->forceFill(['status' => ElectronicStatus::Pending, 'next_check_at' => null])->save();
        $this->logger->log($document, 'reintento', 'Se confirmó que la API no registró el comprobante; queda listo para emitir.', 'warning', user: $user);

        return $document;
    }

    /**
     * Descarga y guarda XML, CDR y PDF según la preferencia de la empresa.
     *
     * @param  list<string>|null  $kinds  xml | cdr | pdf
     */
    public function downloadFiles(ElectronicDocument $document, ?array $kinds = null, ?string $pdfFormat = null): void
    {
        if ($document->api_id === null) {
            return;
        }

        $company = Company::query()->findOrFail($document->company_id);
        $kinds ??= $this->preferences->list('billing_download_files', $document->company_id);
        $pdfFormat ??= (string) $company->settingsOrDefault()->default_pdf_format;
        $param = $this->preferences->string('billing_pdf_format_param', $document->company_id);
        $resource = $document->document_type->resource();

        foreach ($kinds as $kind) {
            $fileKind = $kind === 'pdf' ? 'pdf_'.$pdfFormat : $kind;
            $extension = match ($kind) {
                'xml' => 'xml',
                'cdr' => 'zip',
                default => 'pdf',
            };

            try {
                $file = $this->api($document)->download($resource, $document->api_id, $kind, $kind === 'pdf' ? [$param => $pdfFormat] : []);
            } catch (SunatApiException $e) {
                $this->logger->log($document, 'descarga', "No se pudo descargar {$fileKind}: {$e->getMessage()}", 'warning');

                continue;
            }

            if ($file['content'] === '') {
                $this->logger->log($document, 'descarga', "La API devolvió {$fileKind} vacío.", 'warning');

                continue;
            }

            $suffix = $kind === 'pdf' ? '-'.$pdfFormat : ($kind === 'cdr' ? '-cdr' : '');
            $path = sprintf('companies/%s/cpe/%s/%s%s.%s', $company->uuid, $document->document_type->value, Str::slug($document->fullNumber()), $suffix, $extension);
            Storage::disk('local')->put($path, $file['content']);

            DocumentFile::query()->updateOrCreate(
                ['electronic_document_id' => $document->id, 'kind' => $fileKind],
                [
                    'uuid' => (string) Str::uuid(),
                    'disk' => 'local',
                    'path' => $path,
                    'mime' => $file['mime'],
                    'size' => strlen($file['content']),
                    'sha256' => hash('sha256', $file['content']),
                    'downloaded_at' => now(),
                ],
            );
            $this->logger->log($document, 'descarga', "Archivo {$fileKind} guardado (".strlen($file['content']).' bytes).');
        }
    }

    private function applyRemote(ElectronicDocument $document, RemoteDocument $remote, string $event, ?User $user): void
    {
        // Protección: al consultar un comprobante ya numerado, la API debe
        // devolver ese mismo comprobante. Si devuelve otro (p. ej. un ID de
        // otra cuenta o del simulador), no se toca y se pide revisión.
        if ($event !== 'respuesta' && $document->number !== null && $remote->number !== null
            && ($remote->number !== $document->number || ($remote->series !== null && $remote->series !== $document->series))) {
            $document->forceFill(['status' => ElectronicStatus::NeedsReview, 'next_check_at' => null])->save();
            $this->logger->log($document, 'revision', "La API devolvió otro comprobante ({$remote->series}-{$remote->number}) para el ID {$document->api_id}: no se aplicó. Revisa si este comprobante existe en la cuenta conectada.", 'error', user: $user);
            $this->syncSale($document);

            return;
        }

        $status = match ($remote->sunatStatus) {
            'aceptado' => ElectronicStatus::Accepted,
            'rechazado' => ElectronicStatus::Rejected,
            'anulado' => ElectronicStatus::Voided,
            default => ElectronicStatus::Registered,
        };

        $mismatch = $remote->total !== null
            && BigDecimal::of($remote->total)->minus($document->total)->abs()->isGreaterThan('0.01');

        $document->forceFill([
            'api_id' => $remote->apiId ?? $document->api_id,
            'series' => $remote->series ?? $document->series,
            'number' => $remote->number ?? $document->number,
            'status' => $status,
            'sunat_status' => $remote->sunatStatus ?? $document->sunat_status,
            'sunat_code' => $remote->sunatCode ?? $document->sunat_code,
            'sunat_description' => $remote->sunatDescription !== null ? mb_substr($remote->sunatDescription, 0, 1000) : $document->sunat_description,
            'sunat_notes' => $remote->notes !== [] ? $remote->notes : $document->sunat_notes,
            'api_totals' => $remote->total !== null ? ['total' => $remote->total] : $document->api_totals,
            'totals_mismatch' => $mismatch || $document->totals_mismatch,
            'last_error' => $status === ElectronicStatus::Rejected ? $remote->sunatDescription : null,
            'accepted_at' => $status === ElectronicStatus::Accepted ? ($document->accepted_at ?? now()) : $document->accepted_at,
        ]);

        // Pendiente en SUNAT por diseño (resumen diario o envío manual): no se
        // consulta hasta que salga el resumen o alguien pulse «Enviar».
        $waitsForUser = $document->sunat_status === 'pendiente' && in_array($document->send_mode, ['resumen', 'manual'], true);

        if ($status === ElectronicStatus::Registered && ! $waitsForUser) {
            $this->scheduleOrGiveUp($document);
        } else {
            $document->next_check_at = null;
        }

        try {
            $document->save();
        } catch (UniqueConstraintViolationException) {
            // La API devolvió un número o id ya usado por otro comprobante: no
            // se pisa nada; queda para revisión manual.
            $document->refresh();
            $document->forceFill([
                'status' => ElectronicStatus::NeedsReview,
                'next_check_at' => null,
                'last_error' => "La API devolvió un número o identificador ya registrado en el sistema ({$remote->series}-{$remote->number}, id {$remote->apiId}).",
            ])->save();
            $this->logger->log($document, $event, (string) $document->last_error, 'error', ['api_id' => $remote->apiId, 'serie' => $remote->series, 'numero' => $remote->number], $user);

            return;
        }

        $level = match ($status) {
            ElectronicStatus::Rejected => 'error',
            ElectronicStatus::Registered => 'info',
            default => $mismatch ? 'warning' : 'info',
        };
        $message = match ($status) {
            ElectronicStatus::Accepted => "Aceptado por SUNAT: {$document->fullNumber()}.",
            ElectronicStatus::Rejected => 'Rechazado por SUNAT'.($remote->sunatCode ? " ({$remote->sunatCode})" : '').': '.($remote->sunatDescription ?? 'sin detalle').'.',
            ElectronicStatus::Voided => 'La API informa que el comprobante está anulado.',
            default => "Registrado en la API como {$document->fullNumber()}; SUNAT: ".($remote->sunatStatus ?? 'sin estado').'.',
        };

        $this->logger->log($document, $event, $message.($mismatch ? " Total de la API ({$remote->total}) distinto del local ({$document->total})." : ''), $level, [
            'api_id' => $remote->apiId,
            'sunat_status' => $remote->sunatStatus,
            'sunat_codigo' => $remote->sunatCode,
            'notas' => $remote->notes,
        ], $user);

        $this->syncSale($document);

        if ($status === ElectronicStatus::Accepted) {
            // Notas: stock, deuda y devolución se aplican solo al aceptarse.
            app(NoteService::class)->applyEffects($document);
            $this->downloadFiles($document);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function fail(ElectronicDocument $document, ElectronicStatus $status, string $message, array $context, ?User $user): ElectronicDocument
    {
        $document->forceFill(['status' => $status, 'last_error' => mb_substr($message, 0, 1000)])->save();
        $this->logger->log($document, 'respuesta', $message, 'error', $context, $user);
        $this->syncSale($document);

        return $document;
    }

    private function scheduleOrGiveUp(ElectronicDocument $document): void
    {
        $max = $this->preferences->integer('billing_poll_max_attempts', $document->company_id);

        if ($document->status_checks >= $max) {
            $document->status = ElectronicStatus::NeedsReview;
            $document->next_check_at = null;
            $this->logger->log($document, 'consulta', "Se agotaron las {$max} consultas automáticas: revisa el comprobante en la API o en SUNAT.", 'warning');

            return;
        }

        $document->next_check_at = $this->nextCheck($document, $document->status_checks);
    }

    private function nextCheck(ElectronicDocument $document, int $checks): CarbonInterface
    {
        $initial = max(5, $this->preferences->integer('billing_poll_initial_seconds', $document->company_id));
        $seconds = (int) min(3600, $initial * (4 ** min($checks, 6)));

        return now()->addSeconds($seconds);
    }

    /** Refleja el estado del comprobante en la venta. */
    /**
     * Corrección de un comprobante rechazado o con error de validación
     * (F20). Solo datos que no cambian la venta: cliente, descripción,
     * unidad y códigos de los ítems, y el sustento de las notas.
     *
     * - Rechazado (existe en la API): PUT con las secciones cambiadas; la API
     *   lo reenvía a SUNAT. `revision` + 1.
     * - Error de validación (no existe en la API): se corrige y se vuelve a
     *   emitir con POST.
     *
     * @param  array{customer?: array{doc_type: string, doc_number: string, name: string, address: string|null}, items?: list<array{id: int, description: string, unit_code: string, code: string, sunat_product_code: string|null}>, reason_description?: string}  $changes
     */
    public function correct(ElectronicDocument $document, User $user, array $changes): ElectronicDocument
    {
        if ($document->document_type === ElectronicDocumentType::DispatchGuide) {
            throw ValidationException::withMessages(['document' => 'Las guías de remisión rechazadas se corrigen emitiendo una nueva guía.']);
        }

        $correctable = ($document->status === ElectronicStatus::Rejected && $document->api_id !== null)
            || ($document->status === ElectronicStatus::ValidationError && $document->api_id === null);

        if (! $correctable) {
            throw ValidationException::withMessages(['document' => "Solo se corrigen comprobantes rechazados o con error de validación (estado actual: {$document->status->label()})."]);
        }

        $sections = app(DocumentCorrector::class)->apply($document, $user, $changes);

        if ($sections === []) {
            throw ValidationException::withMessages(['document' => 'No hay cambios que enviar.']);
        }

        if ($document->api_id === null) {
            return $this->issue($document, $user);
        }

        $claimed = ElectronicDocument::query()->whereKey($document->id)
            ->where('status', ElectronicStatus::Rejected->value)
            ->update(['status' => ElectronicStatus::Sending->value, 'attempts' => $document->attempts + 1, 'last_attempt_at' => now()]);
        $document->refresh();

        if ($claimed === 0) {
            return $document;
        }

        $payload = $this->payloads->correction($document, $sections);
        $this->logger->log($document, 'intento_envio', 'Corrección enviada a la API (PUT, revisión '.$document->revision.'): '.implode(', ', $sections).'.', context: ['secciones' => $sections], user: $user);

        try {
            $remote = $this->api($document)->update($document->document_type->resource(), (int) $document->api_id, $payload);
        } catch (SunatApiException $e) {
            // Sigue rechazado en la API: se puede volver a corregir.
            $document->forceFill(['status' => ElectronicStatus::Rejected, 'last_error' => mb_substr($e->getMessage(), 0, 1000)])->save();
            $this->logger->log($document, 'respuesta', 'La API no aceptó la corrección: '.$e->getMessage(), 'error', $e instanceof ApiValidationException ? ['errores' => $e->errors] : [], $user);

            return $document;
        }

        $document->forceFill(['status_checks' => 0])->save();
        $this->applyRemote($document, $remote, 'corregido', $user);

        return $document;
    }

    /**
     * Elimina en la API una boleta no aceptada (#97). El comprobante queda
     * anulado en el sistema y la venta se puede anular en local.
     */
    public function deleteReceipt(ElectronicDocument $document, User $user): ElectronicDocument
    {
        $deletable = $document->document_type === ElectronicDocumentType::Receipt
            && $document->api_id !== null
            && ($document->status === ElectronicStatus::Rejected
                || ($document->status === ElectronicStatus::Registered && $document->sunat_status === 'pendiente'));

        if (! $deletable) {
            throw ValidationException::withMessages(['document' => 'Solo se eliminan boletas registradas en la API que SUNAT no aceptó (rechazadas o pendientes).']);
        }

        if ($document->batchItems()->where('result', '!=', 'rechazado')->whereHas('batch', fn ($q) => $q->whereNotIn('status', [ElectronicStatus::Rejected->value]))->exists()) {
            throw ValidationException::withMessages(['document' => 'La boleta está incluida en un resumen en curso: espera su resultado.']);
        }

        try {
            $this->api($document)->delete($document->document_type->resource(), (int) $document->api_id);
        } catch (SunatApiException $e) {
            throw ValidationException::withMessages(['document' => 'La API no eliminó la boleta: '.$e->getMessage()]);
        }

        $document->forceFill(['status' => ElectronicStatus::Voided, 'next_check_at' => null])->save();
        $this->logger->log($document, 'anulacion', 'Boleta eliminada en la API (no aceptada por SUNAT). La venta se puede anular en el sistema.', 'warning', user: $user);
        $this->syncSale($document);

        return $document;
    }

    /**
     * Estado confirmado por consultar-cpe: se aplica como una respuesta de la
     * API (efectos de notas, archivos, venta).
     */
    public function applyVerification(ElectronicDocument $document, RemoteDocument $remote, User $user): void
    {
        $this->applyRemote($document, $remote, 'verificacion', $user);
    }

    public function syncSale(ElectronicDocument $document): void
    {
        $sale = $document->source;

        if (! $sale instanceof Sale) {
            return;
        }

        $sale->forceFill(['document_status' => match ($document->status) {
            ElectronicStatus::Accepted => DocumentStatus::Issued,
            ElectronicStatus::Rejected, ElectronicStatus::ValidationError, ElectronicStatus::NeedsReview, ElectronicStatus::Uncertain => DocumentStatus::Failed,
            ElectronicStatus::Pending => DocumentStatus::Pending,
            ElectronicStatus::Voided => DocumentStatus::Voided,
            default => DocumentStatus::Sent,
        }])->save();
    }

    private function api(ElectronicDocument $document): BillingApi
    {
        if ($document->fromAnotherAccount()) {
            throw new SunatApiException(
                "Este comprobante se emitió con otra cuenta de la API ({$document->api_host}); no se puede consultar ni modificar con las credenciales actuales.",
                errorCode: 'otra_cuenta',
            );
        }

        return $this->factory->billingFor(Company::query()->findOrFail($document->company_id));
    }
}
