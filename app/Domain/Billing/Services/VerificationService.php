<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\CpeVerification;
use App\Domain\Billing\Models\DocumentFile;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Integrations\SunatApi\Exceptions\SunatApiException;
use App\Integrations\SunatApi\Mapping\RemoteDocument;
use App\Integrations\SunatApi\SunatApiClientFactory;
use App\Models\User;
use App\Rules\IdentityDocumentNumber;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Verificación en SUNAT (consultar-cpe) y recuperación del CDR
 * (consultar-cdr). Para comprobantes propios, si SUNAT confirma un estado
 * distinto al local, se aplica como una respuesta de la API (preferencia).
 */
class VerificationService
{
    public function __construct(
        private readonly SunatApiClientFactory $factory,
        private readonly CompanyContext $context,
        private readonly Preferences $preferences,
        private readonly DocumentLogger $logger,
        private readonly ElectronicDocumentService $documents,
    ) {}

    public function verifyOwn(ElectronicDocument $document, User $user): CpeVerification
    {
        if ($document->number === null) {
            throw ValidationException::withMessages(['document' => 'El comprobante aún no tiene número: no se puede verificar en SUNAT.']);
        }

        $company = $this->context->companyOrFail();
        $verification = $this->consult($user, [
            'issuer_ruc' => $company->ruc,
            'document_type' => $document->document_type->value,
            'series' => $document->series,
            'number' => $document->number,
            'issue_date' => $document->issue_date->toDateString(),
            'total' => $document->total,
        ], $document);

        $this->logger->log($document, 'verificacion', 'Verificación en SUNAT: '.CpeVerification::statusLabel($verification->status).($verification->message ? " ({$verification->message})" : '').'.', $verification->status === 'no_existe' ? 'warning' : 'info', user: $user);

        $remoteStatus = match ($verification->status) {
            'aceptado' => 'aceptado',
            'anulado' => 'anulado',
            default => null,
        };

        if ($remoteStatus !== null && $remoteStatus !== $document->sunat_status && $this->preferences->boolean('billing_verify_updates_status')) {
            $this->documents->applyVerification($document, new RemoteDocument(
                apiId: $document->api_id,
                series: $document->series,
                number: $document->number,
                sunatStatus: $remoteStatus,
                sunatCode: null,
                sunatDescription: $verification->message,
                notes: [],
                total: null,
            ), $user);
        }

        return $verification;
    }

    /**
     * Comprobante de un tercero (p. ej. proveedor antes de pagar).
     *
     * @param  array<string, mixed>  $input
     */
    public function verifyExternal(User $user, array $input): CpeVerification
    {
        $data = Validator::make($input, [
            'issuer_ruc' => ['required', 'string', new IdentityDocumentNumber(IdentityDocumentType::Ruc)],
            'document_type' => ['required', Rule::in(['01', '03', '07', '08'])],
            'series' => ['required', 'string', 'regex:/^[A-Z0-9]{4}$/'],
            'number' => ['required', 'integer', 'min:1', 'max:99999999'],
            'issue_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'total' => ['required', 'numeric', 'min:0', 'max:999999999', 'decimal:0,2'],
        ], [], ['issuer_ruc' => 'RUC del emisor', 'document_type' => 'tipo', 'series' => 'serie', 'number' => 'número', 'issue_date' => 'fecha de emisión', 'total' => 'importe total'])->validate();

        return $this->consult($user, [
            'issuer_ruc' => (string) $data['issuer_ruc'],
            'document_type' => (string) $data['document_type'],
            'series' => mb_strtoupper((string) $data['series']),
            'number' => (int) $data['number'],
            'issue_date' => (string) $data['issue_date'],
            'total' => (string) BigDecimal::of((string) $data['total'])->toScale(2, RoundingMode::HalfUp),
        ], null);
    }

    /**
     * Recupera el CDR archivado en SUNAT (#204) y reemplaza el guardado.
     */
    public function recoverCdr(ElectronicDocument $document, ?User $user = null): DocumentFile
    {
        if ($document->number === null) {
            throw ValidationException::withMessages(['document' => 'El comprobante aún no tiene número.']);
        }

        $company = $this->context->companyOrFail();

        try {
            $file = $this->factory->verificationFor($company)->cdr([
                'ruc_emisor' => $company->ruc,
                'tipo_doc' => $document->document_type->value,
                'serie' => $document->series,
                'correlativo' => (string) $document->number,
            ]);
        } catch (SunatApiException $e) {
            throw ValidationException::withMessages(['document' => 'SUNAT no entregó el CDR: '.$e->getMessage()]);
        }

        if ($file['content'] === '') {
            throw ValidationException::withMessages(['document' => 'SUNAT devolvió un CDR vacío.']);
        }

        $path = sprintf('companies/%s/cpe/%s/%s-cdr.zip', $company->uuid, $document->document_type->value, Str::slug($document->fullNumber()));
        Storage::disk('local')->put($path, $file['content']);

        $stored = DocumentFile::query()->updateOrCreate(
            ['electronic_document_id' => $document->id, 'kind' => 'cdr'],
            ['uuid' => (string) Str::uuid(), 'disk' => 'local', 'path' => $path, 'mime' => $file['mime'], 'size' => strlen($file['content']), 'sha256' => hash('sha256', $file['content']), 'downloaded_at' => now()],
        );
        $this->logger->log($document, 'descarga', 'CDR recuperado de SUNAT (consultar-cdr, '.strlen($file['content']).' bytes).', user: $user);

        return $stored;
    }

    /**
     * @param  array{issuer_ruc: string, document_type: string, series: string, number: int, issue_date: string, total: string}  $params
     */
    private function consult(User $user, array $params, ?ElectronicDocument $document): CpeVerification
    {
        $company = Company::query()->findOrFail($this->context->companyOrFail()->id);

        try {
            $remote = $this->factory->verificationFor($company)->cpe([
                'ruc_emisor' => $params['issuer_ruc'],
                'tipo_doc' => $params['document_type'],
                'serie' => $params['series'],
                'correlativo' => $params['number'],
                'fecha_emision' => $params['issue_date'],
                'monto_total' => $params['total'],
            ]);
        } catch (SunatApiException $e) {
            throw ValidationException::withMessages(['document' => 'No se pudo consultar a SUNAT: '.$e->getMessage()]);
        }

        return CpeVerification::create($params + [
            'electronic_document_id' => $document?->id,
            'user_id' => $user->id,
            'status' => $remote->status,
            'message' => $remote->message !== null ? mb_substr($remote->message, 0, 500) : null,
            'details' => array_filter(['estado_ruc' => $remote->rucStatus, 'condicion_domicilio' => $remote->rucCondition, 'respuesta' => $remote->raw], fn ($v) => $v !== null && $v !== []),
        ]);
    }
}
