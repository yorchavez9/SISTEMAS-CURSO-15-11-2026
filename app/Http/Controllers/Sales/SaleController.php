<?php

namespace App\Http\Controllers\Sales;

use App\Domain\Company\Settings\Preferences;
use App\Domain\Customers\Models\Customer;
use App\Domain\Sales\Actions\CollectPaymentAction;
use App\Domain\Sales\Actions\VoidSaleAction;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SaleStatus;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\PaymentMethod;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Models\SaleInstallment;
use App\Domain\Sales\Models\SaleItem;
use App\Domain\Sales\Services\PaymentMethodService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\CollectPaymentRequest;
use App\Http\Support\ListQuery;
use App\Models\User;
use App\Support\Dates;
use App\Support\FastListing;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Historial de ventas (pantalla 7), detalle, anulación y cobros.
 * Sin `sales.view.all` cada usuario ve solo sus ventas.
 */
class SaleController extends Controller
{
    public function index(Request $request): Response
    {
        $query = ListQuery::from($request, ['sale_number', 'total', 'issued_at'], 'sale_number', 'desc', ['kind', 'payment', 'status', 'from', 'to']);
        $user = $this->user($request);

        $sales = $this->visible($user)
            ->with(['customer:id,name,document_type,document_number', 'user:id,name'])
            ->when(DocumentKind::tryFrom((string) ($query->filters['kind'] ?? '')), fn (Builder $q, DocumentKind $k) => $q->where('document_kind', $k))
            ->when(($query->filters['payment'] ?? null) === 'por_cobrar', fn (Builder $q) => $q->where('status', SaleStatus::Completed)->where('balance', '>', 0))
            ->when(PaymentStatus::tryFrom((string) ($query->filters['payment'] ?? '')), fn (Builder $q, PaymentStatus $p) => $q->where('payment_status', $p))
            ->when(SaleStatus::tryFrom((string) ($query->filters['status'] ?? '')), fn (Builder $q, SaleStatus $s) => $q->where('status', $s))
            ->when($this->date($query->filters['from'] ?? null), fn (Builder $q, string $d) => $q->where('issued_at', '>=', $d.' 00:00:00'))
            ->when($this->date($query->filters['to'] ?? null), fn (Builder $q, string $d) => $q->where('issued_at', '<=', $d.' 23:59:59'))
            ->when($query->search, function (Builder $q) use ($query): void {
                $term = (string) $query->search;
                $number = (int) preg_replace('/\D/', '', $term);
                // Cada criterio usa su índice; se unen con UNION (ver FastListing).
                $branches = [
                    'sales_company_id_customer_id_index' => fn (Builder $b) => $b->whereIn('customer_id', Customer::query()->select('id')
                        ->where(fn (Builder $c) => $c->where('name', 'like', $query->likePattern())->orWhere('document_number', 'like', $term.'%'))),
                ];
                if ($number > 0) {
                    $branches['sales_company_id_sale_number_unique'] = fn (Builder $b) => $b->where('sale_number', $number);
                }
                FastListing::search($q, $branches);
            })
            ->orderBy('sales.'.$query->sort, $query->direction)
            ->orderBy('sales.id', $query->direction)
            ->pipe(fn (Builder $q) => FastListing::paginate($q, $query->perPage))
            ->withQueryString()
            ->through(fn (Sale $s) => [
                'id' => $s->id,
                'code' => $s->code(),
                'issued_at' => $s->issued_at->toIso8601String(),
                'document_kind' => $s->document_kind->value,
                'document_kind_label' => $s->document_kind->label(),
                'customer' => $s->customer?->name,
                'customer_document' => $s->customer?->document_number,
                'seller' => $s->user?->name,
                'payment_condition' => $s->payment_condition->label(),
                'total' => $s->total,
                'balance' => $s->balance,
                'status' => $s->status->value,
                'payment_status' => $s->payment_status->value,
                'document_status' => $s->document_status->value,
            ]);

        return Inertia::render('sales/index', [
            'sales' => $sales,
            'query' => $query->toArray(),
            'kinds' => DocumentKind::options(),
        ]);
    }

    public function show(Request $request, int $sale, PaymentMethodService $methods): Response
    {
        $user = $this->user($request);
        $model = $this->visible($user)
            ->with(['customer', 'user:id,name', 'establishment:id,name', 'warehouse:id,name', 'items', 'installments', 'payments.method', 'payments.user:id,name'])
            ->findOrFail($sale);

        return Inertia::render('sales/show', [
            'sale' => [
                'id' => $model->id,
                'code' => $model->code(),
                'issued_at' => $model->issued_at->toIso8601String(),
                'document_kind' => $model->document_kind->value,
                'document_kind_label' => $model->document_kind->label(),
                'document_status' => $model->document_status->value,
                'document_status_label' => $model->document_status->label(),
                'payment_condition' => $model->payment_condition->value,
                'payment_condition_label' => $model->payment_condition->label(),
                'status' => $model->status->value,
                'payment_status' => $model->payment_status->value,
                'currency' => $model->currency,
                'igv_rate' => $model->igv_rate,
                'customer' => [
                    'id' => $model->customer?->id,
                    'name' => $model->customer?->name,
                    'document' => $model->customer !== null ? $model->customer->document_type->shortLabel().' '.$model->customer->document_number : null,
                ],
                'seller' => $model->user?->name,
                'establishment' => $model->establishment?->name,
                'warehouse' => $model->warehouse?->name,
                'totals' => [
                    'op_gravadas' => $model->op_gravadas,
                    'op_exoneradas' => $model->op_exoneradas,
                    'op_inafectas' => $model->op_inafectas,
                    'op_exportacion' => $model->op_exportacion,
                    'total_discount' => $model->total_discount,
                    'global_discount' => $model->global_discount,
                    'igv' => $model->igv,
                    'icbper' => $model->icbper,
                    'total' => $model->total,
                    'paid' => $model->paid_amount,
                    'balance' => $model->balance,
                ],
                'notes' => $model->notes,
                'voided_at' => $model->voided_at?->toIso8601String(),
                'void_reason' => $model->void_reason,
                'items' => $model->items->map(fn (SaleItem $i) => [
                    'id' => $i->id,
                    'line' => $i->line_number,
                    'code' => $i->code,
                    'description' => $i->description,
                    'unit' => $i->unit_code,
                    'quantity' => $i->quantity,
                    'unit_price' => $i->unit_price,
                    'discount' => $i->discount_amount,
                    'base' => $i->base_amount,
                    'igv' => $i->igv_amount,
                    'icbper' => $i->icbper_amount,
                    'total' => $i->total,
                    'igv_affectation' => $i->igv_affectation,
                ]),
                'installments' => $model->installments->map(fn (SaleInstallment $q) => [
                    'number' => $q->number,
                    'due_date' => $q->due_date->toDateString(),
                    'amount' => $q->amount,
                    'paid' => $q->paid_amount,
                    'status' => $q->status,
                ]),
                'payments' => $model->payments->map(fn (Payment $p) => [
                    'id' => $p->id,
                    'method' => $p->method?->name,
                    'amount' => $p->amount,
                    'received' => $p->received_amount,
                    'change' => $p->change_amount,
                    'reference' => $p->reference,
                    'paid_at' => $p->paid_at->toIso8601String(),
                    'user' => $p->user?->name,
                    'status' => $p->status,
                ]),
            ],
            'paymentMethods' => array_values($methods->active()->map(fn (PaymentMethod $m) => [
                'id' => $m->id, 'name' => $m->name, 'gives_change' => $m->givesChange(), 'requires_reference' => $m->requires_reference,
            ])->all()),
            'voidReasonMinLength' => app(Preferences::class)->integer('sales_void_reason_min_length'),
            'document' => ($doc = $model->electronicDocument()->first()) === null ? null : [
                'id' => $doc->id,
                'number' => $doc->fullNumber(),
                'status' => $doc->status->value,
                'status_label' => $doc->status->label(),
            ],
            'can' => [
                'void' => $user->can('sales.void') && $model->status === SaleStatus::Completed,
                'collect' => $user->can('sales.collect') && $model->status === SaleStatus::Completed && BigDecimal::of($model->balance)->isPositive(),
                'guide' => $user->can('billing.guides') && $model->status !== SaleStatus::Voided,
            ],
        ]);
    }

    public function void(Request $request, int $sale, VoidSaleAction $action): RedirectResponse
    {
        abort_unless($request->user()?->can('sales.void'), 403);
        $min = app(Preferences::class)->integer('sales_void_reason_min_length');
        $validated = $request->validate(['reason' => ['required', 'string', 'min:'.$min, 'max:500']], [], ['reason' => 'motivo']);
        $model = $this->visible($this->user($request))->findOrFail($sale);

        $action->execute($this->user($request), $model, trim((string) $validated['reason']));
        $this->toast("Venta {$model->code()} anulada: se devolvió el stock y el dinero.");

        return back();
    }

    public function collect(CollectPaymentRequest $request, int $sale, CollectPaymentAction $action): RedirectResponse
    {
        $model = $this->visible($this->user($request))->findOrFail($sale);
        $payment = $action->execute($this->user($request), $model, $request->toData());
        $this->toast("Cobro de S/ {$payment->amount} registrado en {$model->code()}.");

        return back();
    }

    /**
     * @return Builder<Sale>
     */
    private function visible(User $user): Builder
    {
        return Sale::query()->when(! $user->can('sales.view.all'), fn (Builder $q) => $q->where('user_id', $user->id));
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
