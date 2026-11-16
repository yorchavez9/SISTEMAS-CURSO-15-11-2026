<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Enums\TransferReason;
use App\Domain\Billing\Models\CpeVerification;
use App\Domain\Billing\Models\DocumentFile;
use App\Domain\Billing\Models\DocumentLog;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\ElectronicDocumentInstallment;
use App\Domain\Billing\Models\ElectronicDocumentItem;
use App\Domain\Billing\Services\ElectronicDocumentService;
use App\Domain\Billing\Services\FileRecoveryService;
use App\Domain\Billing\Services\GuideService;
use App\Domain\Billing\Services\VoidingService;
use App\Domain\Company\Settings\PreferenceCatalog;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Customers\Models\Customer;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Sales\Models\PaymentMethod;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Services\PaymentMethodService;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Models\User;
use App\Support\Dates;
use App\Support\FastListing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Facturación › Comprobantes (pantallas 8 y 9): listado, detalle con
 * bitácora y archivos, y acciones sobre la emisión.
 */
class ElectronicDocumentController extends Controller
{
    public function __construct(
        private readonly ElectronicDocumentService $service,
        private readonly FileRecoveryService $recovery,
    ) {}

    public function index(Request $request): Response
    {
        $query = ListQuery::from($request, ['issue_date', 'total', 'number'], 'issue_date', 'desc', ['status', 'type', 'from', 'to']);

        $documents = ElectronicDocument::query()
            ->when(ElectronicStatus::tryFrom((string) ($query->filters['status'] ?? '')), fn (Builder $q, ElectronicStatus $s) => $q->where('status', $s))
            ->when(($query->filters['status'] ?? null) === 'con_problemas', fn (Builder $q) => $q->whereIn('status', [
                ElectronicStatus::ValidationError, ElectronicStatus::Rejected, ElectronicStatus::Uncertain, ElectronicStatus::NeedsReview,
            ]))
            ->when(ElectronicDocumentType::tryFrom((string) ($query->filters['type'] ?? '')), fn (Builder $q, ElectronicDocumentType $t) => $q->where('document_type', $t))
            ->when(($query->filters['status'] ?? null) === 'devolucion_pendiente', fn (Builder $q) => $q->where('refund_status', 'pendiente'))
            ->when($this->date($query->filters['from'] ?? null), fn (Builder $q, string $d) => $q->whereDate('issue_date', '>=', $d))
            ->when($this->date($query->filters['to'] ?? null), fn (Builder $q, string $d) => $q->whereDate('issue_date', '<=', $d))
            ->when($query->search, function (Builder $q) use ($query): void {
                $term = (string) $query->search;
                $upper = mb_strtoupper(trim($term));
                if (preg_match('/^([A-Z0-9]{4})(?:-0*(\d{1,8}))?$/', $upper, $m) === 1 && preg_match('/[A-Z]/', $m[1]) === 1) {
                    $number = isset($m[2]) ? (int) $m[2] : null;
                    $q->where('series', $m[1])->when($number !== null, fn (Builder $q) => $q->where('number', $number));

                    return;
                }
                // Cada criterio usa su índice; se unen con UNION (ver FastListing).
                $branches = [
                    'edocs_customer_doc' => fn (Builder $b) => $b->where('customer_doc_number', 'like', $term.'%'),
                    'edocs_customer_name' => fn (Builder $b) => $b->where('customer_name', 'like', $upper.'%'),
                    // Mismo índice, otra rama: la clave no puede repetirse.
                    0 => fn (Builder $b) => $b->whereIn('customer_doc_number', Customer::query()->select('document_number')->where('name', 'like', $query->likePattern())),
                ];
                if (ctype_digit($term) && (int) $term > 0 && strlen($term) <= 8) {
                    $branches['edocs_company_number'] = fn (Builder $b) => $b->where('number', (int) $term);
                }
                FastListing::search($q, $branches);
            })
            ->orderBy('electronic_documents.'.$query->sort, $query->direction)
            ->orderBy('electronic_documents.id', $query->direction)
            ->pipe(fn (Builder $q) => FastListing::paginate($q, $query->perPage))
            ->withQueryString()
            ->through(fn (ElectronicDocument $d) => [
                'id' => $d->id,
                'type' => $d->document_type->value,
                'type_label' => $d->document_type->label(),
                'number' => $d->fullNumber(),
                'issue_date' => $d->issue_date->toDateString(),
                'customer' => $d->customer_name,
                'customer_document' => $d->customer_doc_number,
                'total' => $d->total,
                'status' => $d->status->value,
                'status_label' => $d->status->label(),
                'sunat_status' => $d->sunat_status,
                'totals_mismatch' => $d->totals_mismatch,
            ]);

        return Inertia::render('billing/index', [
            'documents' => $documents,
            'query' => $query->toArray(),
            'statuses' => ElectronicStatus::options(),
        ]);
    }

    public function show(Request $request, int $document): Response
    {
        $user = $this->user($request);
        $model = ElectronicDocument::query()->with(['items', 'installments', 'files', 'establishment:id,name', 'logs.user:id,name', 'source', 'related', 'notes', 'guide.source'])->findOrFail($document);
        $sale = $model->source instanceof Sale ? $model->source : null;

        return Inertia::render('billing/show', [
            'document' => [
                'id' => $model->id,
                'type' => $model->document_type->value,
                'type_label' => $model->document_type->label(),
                'number' => $model->fullNumber(),
                'issue_date' => $model->issue_date->toDateString(),
                'due_date' => $model->due_date?->toDateString(),
                'currency' => $model->currency,
                'operation_type' => $model->operation_type,
                'payment_condition' => $model->payment_condition,
                'customer' => [
                    'doc_type' => $model->customer_doc_type,
                    'doc_number' => $model->customer_doc_number,
                    'name' => $model->customer_name,
                    'address' => $model->customer_address,
                ],
                'establishment' => $model->establishment?->name,
                'totals' => [
                    'op_gravadas' => $model->op_gravadas,
                    'op_exoneradas' => $model->op_exoneradas,
                    'op_inafectas' => $model->op_inafectas,
                    'op_exportacion' => $model->op_exportacion,
                    'igv' => $model->igv,
                    'icbper' => $model->icbper,
                    'total_discount' => $model->total_discount,
                    'total' => $model->total,
                ],
                'api_total' => is_scalar($model->api_totals['total'] ?? null) ? (string) $model->api_totals['total'] : null,
                'totals_mismatch' => $model->totals_mismatch,
                'status' => $model->status->value,
                'status_label' => $model->status->label(),
                'sunat_status' => $model->sunat_status,
                'sunat_code' => $model->sunat_code,
                'sunat_description' => $model->sunat_description,
                'sunat_notes' => $model->sunat_notes ?? [],
                'last_error' => $model->last_error,
                'send_mode' => $model->send_mode,
                'api_id' => $model->api_id,
                'attempts' => $model->attempts,
                'status_checks' => $model->status_checks,
                'next_check_at' => $model->next_check_at?->toIso8601String(),
                'accepted_at' => $model->accepted_at?->toIso8601String(),
                'sale' => $sale === null ? null : ['id' => $sale->id, 'code' => $sale->code()],
                'related' => $model->related === null ? null : [
                    'id' => $model->related->id,
                    'number' => $model->related->fullNumber(),
                    'type_label' => $model->related->document_type->label(),
                ],
                'reason' => $model->reason_code === null ? null : [
                    'code' => $model->reason_code,
                    'description' => $model->reason_description,
                ],
                'refund' => $model->refund_mode === null ? null : [
                    'mode' => $model->refund_mode,
                    'status' => $model->refund_status,
                    'amount' => $model->refund_amount,
                ],
                'guide' => $model->guide === null ? null : [
                    'reason' => $model->guide->transfer_reason,
                    'reason_label' => TransferReason::tryFrom($model->guide->transfer_reason)?->label(),
                    'mode' => $model->guide->transport_mode,
                    'transfer_date' => $model->guide->transfer_date->toDateString(),
                    'delivery_to_carrier_date' => $model->guide->delivery_to_carrier_date?->toDateString(),
                    'weight' => $model->guide->total_weight.' '.$model->guide->weight_unit,
                    'packages' => $model->guide->packages,
                    'start' => trim($model->guide->start_ubigeo.' · '.$model->guide->start_address.($model->guide->start_cod_local ? ' (local '.$model->guide->start_cod_local.')' : '')),
                    'end' => trim($model->guide->end_ubigeo.' · '.$model->guide->end_address.($model->guide->end_cod_local ? ' (local '.$model->guide->end_cod_local.')' : '')),
                    'carrier' => $model->guide->carrier,
                    'vehicle' => $model->guide->vehicle,
                    'drivers' => $model->guide->drivers ?? [],
                    'm1l' => in_array(GuideService::M1L, $model->guide->indicators ?? [], true),
                    'source' => match (true) {
                        $model->guide->source instanceof Sale => ['type' => 'venta', 'id' => $model->guide->source->id, 'label' => $model->guide->source->code()],
                        $model->guide->source instanceof StockTransfer => ['type' => 'transferencia', 'id' => $model->guide->source->id, 'label' => $model->guide->source->code()],
                        default => null,
                    },
                ],
                'notes' => $model->notes->map(fn (ElectronicDocument $n) => [
                    'id' => $n->id,
                    'number' => $n->fullNumber(),
                    'type_label' => $n->document_type->label(),
                    'reason' => $n->reason_description,
                    'total' => $n->total,
                    'status' => $n->status->value,
                    'status_label' => $n->status->label(),
                ]),
                'items' => $model->items->map(fn (ElectronicDocumentItem $i) => [
                    'line' => $i->line_number, 'code' => $i->code, 'description' => $i->description, 'unit' => $i->unit_code,
                    'quantity' => $i->quantity, 'unit_price' => $i->unit_price, 'discount' => $i->discount,
                    'base' => $i->base, 'igv' => $i->igv, 'total' => $i->total, 'igv_affectation' => $i->igv_affectation,
                ]),
                'installments' => $model->installments->map(fn (ElectronicDocumentInstallment $q) => [
                    'number' => $q->number, 'amount' => $q->amount, 'due_date' => $q->due_date->toDateString(),
                ]),
                'files' => $model->files->sortBy('kind')->values()->map(fn (DocumentFile $f) => [
                    'id' => $f->id, 'kind' => $f->kind, 'size' => $f->size, 'downloaded_at' => $f->downloaded_at->toIso8601String(),
                ]),
                'logs' => $model->logs->map(fn (DocumentLog $l) => [
                    'id' => $l->id, 'event' => $l->event, 'level' => $l->level, 'message' => $l->message,
                    'user' => $l->user?->name, 'created_at' => $l->created_at?->toIso8601String(),
                ]),
            ],
            'pdfFormats' => array_map(
                fn (int|string $value, string $label) => ['value' => (string) $value, 'label' => $label],
                array_keys(PreferenceCatalog::definitions()['default_pdf_format']['options'] ?? []),
                array_values(PreferenceCatalog::definitions()['default_pdf_format']['options'] ?? []),
            ),
            'can' => [
                'issue' => $user->can('billing.issue') && $model->status->canIssue(),
                'refresh' => $model->api_id !== null && $model->status !== ElectronicStatus::Voided,
                'send' => $user->can('billing.issue') && $model->status === ElectronicStatus::Registered && $model->sunat_status === 'pendiente' && $model->send_mode === 'manual',
                'release' => $user->can('billing.retry') && in_array($model->status, [ElectronicStatus::Uncertain, ElectronicStatus::NeedsReview], true) && $model->api_id === null,
                'download' => $model->api_id !== null,
                'credit_note' => $user->can('billing.credit_note') && $model->status === ElectronicStatus::Accepted && $model->document_type->acceptsNotes(),
                'debit_note' => $user->can('billing.debit_note') && $model->status === ElectronicStatus::Accepted && $model->document_type->acceptsNotes(),
                'refund' => $user->can('sales.collect') && $model->refund_status === 'pendiente',
                'correct' => $user->can('billing.correct')
                    && $model->document_type !== ElectronicDocumentType::DispatchGuide
                    && (($model->status === ElectronicStatus::Rejected && $model->api_id !== null)
                        || ($model->status === ElectronicStatus::ValidationError && $model->api_id === null)),
                'verify' => $model->number !== null && $model->document_type !== ElectronicDocumentType::DispatchGuide,
                'recover_cdr' => $user->can('billing.retry') && $model->number !== null && $model->document_type !== ElectronicDocumentType::DispatchGuide,
                'delete_receipt' => $user->can('billing.void')
                    && $model->document_type === ElectronicDocumentType::Receipt
                    && $model->api_id !== null
                    && ($model->status === ElectronicStatus::Rejected
                        || ($model->status === ElectronicStatus::Registered && $model->sunat_status === 'pendiente')),
            ],
            'lastVerification' => ($v = CpeVerification::query()->where('electronic_document_id', $model->id)->latest('id')->first()) === null ? null : [
                'status_label' => CpeVerification::statusLabel($v->status),
                'status' => $v->status,
                'message' => $v->message,
                'created_at' => $v->created_at?->toIso8601String(),
            ],
            'voidPlan' => $user->can('billing.void') ? app(VoidingService::class)->plan($model) : null,
            'voidReasonMinLength' => app(Preferences::class)->integer('sales_void_reason_min_length'),
            'paymentMethods' => $model->refund_status === 'pendiente'
                ? array_values(app(PaymentMethodService::class)->active()
                    ->map(fn (PaymentMethod $m) => ['id' => $m->id, 'name' => $m->name])->all())
                : [],
        ]);
    }

    public function issue(Request $request, int $document): RedirectResponse
    {
        abort_unless($request->user()?->can('billing.issue'), 403);
        $model = ElectronicDocument::query()->findOrFail($document);
        $result = $this->service->issue($model, $this->user($request));
        $this->toast("Comprobante {$result->fullNumber()}: {$result->status->label()}.", $this->tone($result->status));

        return back();
    }

    public function refresh(Request $request, int $document): RedirectResponse
    {
        $model = ElectronicDocument::query()->findOrFail($document);
        $result = $this->service->refresh($model, $this->user($request));
        $this->toast("Estado actualizado: {$result->status->label()}.", $this->tone($result->status));

        return back();
    }

    public function send(Request $request, int $document): RedirectResponse
    {
        abort_unless($request->user()?->can('billing.issue'), 403);
        $model = ElectronicDocument::query()->findOrFail($document);
        $this->service->sendToSunat($model, $this->user($request));
        $this->toast("Comprobante {$model->fullNumber()} enviado a SUNAT.");

        return back();
    }

    public function release(Request $request, int $document): RedirectResponse
    {
        abort_unless($request->user()?->can('billing.retry'), 403);
        $model = ElectronicDocument::query()->findOrFail($document);
        $this->service->releaseUncertain($model, $this->user($request));
        $this->toast('El comprobante quedó listo para emitirse de nuevo.');

        return back();
    }

    /**
     * Descarga un archivo guardado o, si es un PDF en otro formato, lo trae
     * de la API y lo guarda (bajo demanda).
     */
    public function download(Request $request, int $document, string $kind): StreamedResponse|RedirectResponse
    {
        $model = ElectronicDocument::query()->findOrFail($document);
        $formats = array_keys(PreferenceCatalog::definitions()['default_pdf_format']['options'] ?? []);
        $request->merge(['kind' => $kind])->validate(['kind' => ['required', Rule::in(['xml', 'cdr', ...array_map(fn ($f) => 'pdf_'.$f, $formats)])]]);

        // Si falta, se borró del disco o está alterado, se recupera (API y,
        // para el CDR, SUNAT) antes de entregarlo.
        /** @var User $user */
        $user = $request->user();
        $file = $this->recovery->recoverKind($model, $kind, $user);

        if ($file === null) {
            $this->toast('La API no entregó el archivo. Revisa la bitácora del comprobante.', 'error');

            return back();
        }

        return Storage::disk($file->disk)->download($file->path, basename($file->path), array_filter(['Content-Type' => $file->mime]));
    }

    /**
     * @return 'success'|'error'|'warning'
     */
    private function tone(ElectronicStatus $status): string
    {
        return match ($status) {
            ElectronicStatus::Accepted, ElectronicStatus::Registered => 'success',
            ElectronicStatus::Rejected, ElectronicStatus::ValidationError => 'error',
            default => 'warning',
        };
    }

    private function date(?string $value): ?string
    {
        return Dates::strictString($value);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
