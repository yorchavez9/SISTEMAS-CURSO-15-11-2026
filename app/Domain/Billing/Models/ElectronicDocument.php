<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Company\Concerns\BelongsToCompany;
use App\Domain\Company\Models\ApiIntegration;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Support\CompanyContext;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Comprobante electrónico. Congela cliente, ítems y totales al crearse.
 *
 * @property int $id
 * @property string $uuid
 * @property int $company_id
 * @property int $establishment_id
 * @property int|null $document_series_id
 * @property string|null $source_type
 * @property int|null $source_id
 * @property int|null $related_document_id
 * @property string|null $reason_code
 * @property string|null $reason_description
 * @property string|null $refund_mode efectivo|saldo|ninguno
 * @property string|null $refund_status no_aplica|pendiente|pagado
 * @property string|null $refund_amount
 * @property CarbonInterface|null $effects_applied_at
 * @property ElectronicDocumentType $document_type
 * @property string $series
 * @property int|null $number
 * @property CarbonInterface $issue_date
 * @property CarbonInterface|null $due_date
 * @property string $currency
 * @property string $operation_type
 * @property string $payment_condition
 * @property string $customer_doc_type
 * @property string $customer_doc_number
 * @property string $customer_name
 * @property string|null $customer_address
 * @property string $op_gravadas
 * @property string $op_exoneradas
 * @property string $op_inafectas
 * @property string $op_exportacion
 * @property string $op_gratuitas
 * @property string $total_discount
 * @property string $igv
 * @property string $icbper
 * @property string $total
 * @property array<string, mixed>|null $api_totals
 * @property bool $totals_mismatch
 * @property int|null $api_id
 * @property string|null $api_host
 * @property string $idempotency_key
 * @property string|null $payload_hash
 * @property int $revision
 * @property string $send_mode automatico|manual|resumen
 * @property ElectronicStatus $status
 * @property string|null $sunat_status
 * @property string|null $sunat_code
 * @property string|null $sunat_description
 * @property list<string>|null $sunat_notes
 * @property string|null $last_error
 * @property int $attempts
 * @property int $status_checks
 * @property CarbonInterface|null $last_attempt_at
 * @property CarbonInterface|null $next_check_at
 * @property CarbonInterface|null $accepted_at
 * @property CarbonInterface|null $created_at
 */
class ElectronicDocument extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected static function booted(): void
    {
        // Cuenta/servidor de la API en que se emite (el api_id solo vale ahí).
        static::creating(function (self $document): void {
            if ($document->api_host === null) {
                $document->api_host = ApiIntegration::hostFor((int) $document->company_id);
            }
        });
    }

    /**
     * Solo los comprobantes de la cuenta de la API conectada ahora
     * (más los que aún no tienen cuenta, p. ej. sin integración).
     *
     * @param  Builder<self>  $query
     */
    public function scopeCurrentAccount(Builder $query): void
    {
        $companyId = app(CompanyContext::class)->id();
        $host = $companyId !== null ? ApiIntegration::hostFor($companyId) : null;

        $query->where(fn (Builder $q) => $q
            ->whereNull('electronic_documents.api_host')
            ->when($host !== null, fn (Builder $q) => $q->orWhere('electronic_documents.api_host', $host)));
    }

    /**
     * ¿Se emitió en otra cuenta/servidor de la API distinta a la conectada?
     */
    public function fromAnotherAccount(): bool
    {
        return $this->api_host !== null
            && $this->api_host !== ApiIntegration::hostFor((int) $this->company_id);
    }

    protected function casts(): array
    {
        return [
            'document_type' => ElectronicDocumentType::class,
            'status' => ElectronicStatus::class,
            'issue_date' => 'date',
            'due_date' => 'date',
            'op_gravadas' => 'decimal:2',
            'op_exoneradas' => 'decimal:2',
            'op_inafectas' => 'decimal:2',
            'op_exportacion' => 'decimal:2',
            'op_gratuitas' => 'decimal:2',
            'total_discount' => 'decimal:2',
            'igv' => 'decimal:2',
            'icbper' => 'decimal:2',
            'total' => 'decimal:2',
            'api_totals' => 'array',
            'totals_mismatch' => 'boolean',
            'sunat_notes' => 'array',
            'last_attempt_at' => 'datetime',
            'next_check_at' => 'datetime',
            'accepted_at' => 'datetime',
            'effects_applied_at' => 'datetime',
            'refund_amount' => 'decimal:2',
        ];
    }

    /** F001-00000123, o F001-(pendiente) mientras la API no asigna el número. */
    public function fullNumber(): string
    {
        return $this->series.'-'.($this->number !== null ? str_pad((string) $this->number, 8, '0', STR_PAD_LEFT) : '(por asignar)');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Documento afectado (solo notas).
     *
     * @return BelongsTo<ElectronicDocument, $this>
     */
    public function related(): BelongsTo
    {
        return $this->belongsTo(self::class, 'related_document_id');
    }

    /**
     * Notas emitidas sobre este documento.
     *
     * @return HasMany<ElectronicDocument, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(self::class, 'related_document_id')->orderBy('id');
    }

    /**
     * @return HasMany<ElectronicDocumentItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ElectronicDocumentItem::class)->orderBy('line_number');
    }

    /**
     * @return HasMany<ElectronicDocumentInstallment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(ElectronicDocumentInstallment::class)->orderBy('number');
    }

    /**
     * Datos de traslado (solo guías de remisión).
     *
     * @return HasOne<DispatchGuide, $this>
     */
    public function guide(): HasOne
    {
        return $this->hasOne(DispatchGuide::class);
    }

    /**
     * @return HasMany<SunatBatchItem, $this>
     */
    public function batchItems(): HasMany
    {
        return $this->hasMany(SunatBatchItem::class);
    }

    /**
     * @return HasMany<DocumentLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(DocumentLog::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<DocumentFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(DocumentFile::class);
    }

    /**
     * @return BelongsTo<Establishment, $this>
     */
    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }
}
