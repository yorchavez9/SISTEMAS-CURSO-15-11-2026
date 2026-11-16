<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\CreditNoteReason;
use App\Domain\Billing\Enums\DebitNoteReason;
use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\ElectronicDocumentItem;
use App\Domain\Cash\Enums\CashMovementType;
use App\Domain\Cash\Services\CashSessionService;
use App\Domain\Catalog\Enums\IgvAffectation;
use App\Domain\Catalog\Models\Product;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SaleStatus;
use App\Domain\Sales\Models\PaymentMethod;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Models\SaleInstallment;
use App\Domain\Sales\Support\SaleCalculator;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Notas de crédito y débito (docs/analisis/08 F21–F22).
 *
 * - Solo sobre facturas o boletas ACEPTADAS, misma moneda, serie de nota
 *   con la misma letra inicial que el documento afectado (FC/BC, FD/BD).
 * - Topes: la suma de las NC no supera el total del documento; las
 *   cantidades no superan lo vendido menos lo ya devuelto.
 * - Los efectos (stock, deuda, devolución de dinero) se aplican cuando
 *   SUNAT acepta la nota, una sola vez.
 */
class NoteService
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly Preferences $preferences,
        private readonly SaleCalculator $calculator,
        private readonly DocumentLogger $logger,
        private readonly InventoryService $inventory,
        private readonly CashSessionService $cash,
    ) {}

    /**
     * @param  list<array{source_item_id?: int|null, description?: string|null, quantity?: string|null, unit_price?: string|null, affectation?: string|null}>  $lines
     */
    public function create(
        User $user,
        ElectronicDocument $affected,
        ElectronicDocumentType $type,
        string $reasonCode,
        ?string $reasonDescription,
        array $lines,
        ?string $refundMode = null,
    ): ElectronicDocument {
        if (! $type->isNote()) {
            throw new InvalidArgumentException('Tipo de nota no válido.');
        }

        if (! $affected->document_type->acceptsNotes() || $affected->status !== ElectronicStatus::Accepted) {
            throw ValidationException::withMessages(['document' => 'Solo se emiten notas sobre facturas o boletas aceptadas por SUNAT.']);
        }

        $reason = $this->reason($type, $reasonCode);

        return DB::transaction(function () use ($user, $affected, $type, $reason, $reasonDescription, $lines, $refundMode): ElectronicDocument {
            ElectronicDocument::query()->lockForUpdate()->findOrFail($affected->id);
            $affected->load('items');

            $prepared = $this->prepareLines($affected, $reason, $lines);
            $totals = $this->totals($affected, $reason, $prepared);
            $this->guardCreditLimit($affected, $type, $totals['total']);

            $series = $this->series($affected, $type);
            $settings = $this->context->companyOrFail()->settingsOrDefault();

            $note = ElectronicDocument::create([
                'uuid' => (string) Str::uuid(),
                'establishment_id' => $affected->establishment_id,
                'document_series_id' => $series->id,
                'related_document_id' => $affected->id,
                'reason_code' => $reason->value,
                'reason_description' => mb_substr(filled($reasonDescription) ? (string) $reasonDescription : $reason->label(), 0, 250),
                'refund_mode' => $type === ElectronicDocumentType::CreditNote
                    ? ($refundMode ?? $this->preferences->string('credit_note_refund_default'))
                    : null,
                'document_type' => $type,
                'series' => $series->series,
                'issue_date' => now()->toDateString(),
                'currency' => $affected->currency,
                'operation_type' => $affected->operation_type,
                'payment_condition' => 'contado',
                'customer_doc_type' => $affected->customer_doc_type,
                'customer_doc_number' => $affected->customer_doc_number,
                'customer_name' => $affected->customer_name,
                'customer_address' => $affected->customer_address,
                'op_gravadas' => $totals['op_gravadas'],
                'op_exoneradas' => $totals['op_exoneradas'],
                'op_inafectas' => $totals['op_inafectas'],
                'op_exportacion' => $totals['op_exportacion'],
                'op_gratuitas' => '0.00',
                'total_discount' => '0.00',
                'igv' => $totals['igv'],
                'icbper' => $totals['icbper'],
                'total' => $totals['total'],
                'idempotency_key' => (string) Str::uuid(),
                'send_mode' => $settings->auto_send ? 'automatico' : 'manual',
                'status' => ElectronicStatus::Pending,
            ]);

            foreach ($totals['lines'] as $index => $line) {
                $note->items()->create($line + ['line_number' => $index + 1]);
            }

            $this->logger->log($note, 'creado', "{$type->label()} {$series->series} ({$reason->value} · {$reason->label()}) sobre {$affected->fullNumber()}.", user: $user);
            $this->logger->log($affected, 'nota', "Se registró {$type->label()} {$series->series} por S/ {$note->total} ({$reason->label()}).", user: $user);

            return $note;
        });
    }

    /**
     * Efectos de una nota aceptada (una sola vez).
     */
    public function applyEffects(ElectronicDocument $note): void
    {
        if (! $note->document_type->isNote() || $note->status !== ElectronicStatus::Accepted) {
            return;
        }

        DB::transaction(function () use ($note): void {
            $locked = ElectronicDocument::query()->lockForUpdate()->findOrFail($note->id);

            if ($locked->effects_applied_at !== null) {
                return;
            }

            $affected = ElectronicDocument::query()->with('items')->findOrFail((int) $locked->related_document_id);
            $sale = $affected->source instanceof Sale ? Sale::query()->lockForUpdate()->find($affected->source->id) : null;

            if ($locked->document_type === ElectronicDocumentType::CreditNote) {
                $this->applyCreditNote($locked, $affected, $sale);
            } else {
                $this->applyDebitNote($locked, $sale);
            }

            $locked->forceFill(['effects_applied_at' => now()])->save();
        });
    }

    /**
     * Paga la devolución pendiente de una NC desde el turno de caja del usuario.
     */
    public function refund(User $user, ElectronicDocument $note, PaymentMethod $method): ElectronicDocument
    {
        return DB::transaction(function () use ($user, $note, $method): ElectronicDocument {
            $locked = ElectronicDocument::query()->lockForUpdate()->findOrFail($note->id);

            if ($locked->refund_status !== 'pendiente') {
                throw ValidationException::withMessages(['refund' => 'La nota no tiene una devolución pendiente.']);
            }

            $current = $this->cash->currentFor($user)
                ?? throw ValidationException::withMessages(['refund' => 'Abre tu turno de caja para devolver el dinero.']);
            $session = $this->cash->lockOpen($current);
            $amount = BigDecimal::of((string) $locked->refund_amount);

            if ($method->affects_cash && ! $this->preferences->boolean('cash_allow_overdraw')
                && $amount->isGreaterThan($this->cash->expectedCash($session))) {
                throw ValidationException::withMessages(['refund' => 'No hay suficiente efectivo en caja: disponible S/ '.$this->cash->expectedCash($session).'.']);
            }

            $this->cash->record($session, CashMovementType::SaleRefund, $method, $amount->negated(), "Devolución {$locked->fullNumber()}", $user, $locked);
            $locked->forceFill(['refund_status' => 'pagado'])->save();
            $this->logger->log($locked, 'devolucion', "Devolución de S/ {$amount} pagada con {$method->name} en el turno {$session->code()}.", user: $user);

            return $locked;
        });
    }

    /**
     * Cantidad ya devuelta (NC por ítem no fallidas) de cada ítem del documento.
     *
     * @return array<int, string>
     */
    public function returnedQuantities(ElectronicDocument $affected): array
    {
        $rows = ElectronicDocumentItem::query()
            ->whereIn('electronic_document_id', ElectronicDocument::query()
                ->where('related_document_id', $affected->id)
                ->where('document_type', ElectronicDocumentType::CreditNote)
                ->whereIn('reason_code', [CreditNoteReason::ItemReturn->value, CreditNoteReason::TotalReturn->value, CreditNoteReason::Cancellation->value, CreditNoteReason::RucError->value])
                ->whereNotIn('status', $this->failedStatuses())
                ->select('id'))
            ->whereNotNull('source_item_id')
            ->get(['source_item_id', 'quantity']);

        $returned = [];
        foreach ($rows as $row) {
            $key = (int) $row->source_item_id;
            $returned[$key] = (string) BigDecimal::of($returned[$key] ?? '0')->plus($row->quantity);
        }

        return $returned;
    }

    /** Total ya acreditado (NC no fallidas) sobre el documento. */
    public function creditedTotal(ElectronicDocument $affected): string
    {
        $sum = ElectronicDocument::query()
            ->where('related_document_id', $affected->id)
            ->where('document_type', ElectronicDocumentType::CreditNote)
            ->whereNotIn('status', $this->failedStatuses())
            ->sum('total');

        return (string) BigDecimal::of((string) ($sum ?: '0'))->toScale(2, RoundingMode::HalfUp);
    }

    private function reason(ElectronicDocumentType $type, string $code): CreditNoteReason|DebitNoteReason
    {
        $enabledKey = $type === ElectronicDocumentType::CreditNote ? 'credit_note_reasons' : 'debit_note_reasons';
        $reason = $type === ElectronicDocumentType::CreditNote ? CreditNoteReason::tryFrom($code) : DebitNoteReason::tryFrom($code);

        if ($reason === null || ! in_array($code, $this->preferences->list($enabledKey), true)) {
            throw ValidationException::withMessages(['reason_code' => 'Motivo no válido o no habilitado para la empresa.']);
        }

        return $reason;
    }

    /**
     * Normaliza las líneas según el modo del motivo.
     *
     * @param  list<array{source_item_id?: int|null, description?: string|null, quantity?: string|null, unit_price?: string|null, affectation?: string|null}>  $lines
     * @return list<array{source: ElectronicDocumentItem|null, description: string, quantity: string, unit_price: string, affectation: string, unit: string}>
     */
    private function prepareLines(ElectronicDocument $affected, CreditNoteReason|DebitNoteReason $reason, array $lines): array
    {
        if ($reason->mode() === 'total') {
            if (BigDecimal::of($this->creditedTotal($affected))->isPositive()) {
                throw ValidationException::withMessages(['reason_code' => 'El documento ya tiene notas de crédito: una anulación o devolución total ya no aplica. Usa una nota por ítem.']);
            }

            return array_values($affected->items->map(fn (ElectronicDocumentItem $i) => [
                'source' => $i,
                'description' => $i->description,
                'quantity' => $i->quantity,
                'unit_price' => $i->unit_price,
                'affectation' => $i->igv_affectation,
                'unit' => $i->unit_code,
            ])->all());
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Agrega al menos una línea.']);
        }

        $prepared = [];
        $returned = $this->returnedQuantities($affected);
        $isReturn = $reason === CreditNoteReason::ItemReturn;

        foreach ($lines as $index => $line) {
            $quantity = BigDecimal::of($line['quantity'] ?? '1');
            $price = BigDecimal::of($line['unit_price'] ?? '0');

            if ($quantity->isLessThanOrEqualTo(0) || $price->isLessThanOrEqualTo(0)) {
                throw ValidationException::withMessages(["lines.{$index}" => 'Cantidad y precio deben ser mayores que cero.']);
            }

            if ($reason->mode() === 'items') {
                $source = $affected->items->firstWhere('id', $line['source_item_id'] ?? 0)
                    ?? throw ValidationException::withMessages(["lines.{$index}.source_item_id" => 'El ítem no pertenece al documento afectado.']);
                $available = BigDecimal::of($source->quantity)->minus($isReturn ? ($returned[$source->id] ?? '0') : '0');

                if ($quantity->isGreaterThan($available)) {
                    throw ValidationException::withMessages(["lines.{$index}.quantity" => "«{$source->description}»: como máximo {$available->strippedOfTrailingZeros()}."]);
                }

                if ($price->isGreaterThan($source->unit_price)) {
                    throw ValidationException::withMessages(["lines.{$index}.unit_price" => "«{$source->description}»: el precio no puede superar el original (S/ ".BigDecimal::of($source->unit_price)->toScale(2, RoundingMode::HalfUp).').']);
                }

                $prepared[] = [
                    'source' => $source,
                    'description' => filled($line['description'] ?? null) ? mb_substr((string) $line['description'], 0, 500) : $source->description,
                    'quantity' => (string) $quantity,
                    'unit_price' => (string) $price,
                    'affectation' => $source->igv_affectation,
                    'unit' => $source->unit_code,
                ];

                continue;
            }

            $affectation = $line['affectation'] ?? $affected->items->first()->igv_affectation ?? IgvAffectation::Taxed->value;

            if (IgvAffectation::tryFrom((string) $affectation) === null || blank($line['description'] ?? null)) {
                throw ValidationException::withMessages(["lines.{$index}" => 'Indica la descripción y una afectación válida.']);
            }

            $prepared[] = [
                'source' => null,
                'description' => mb_substr((string) $line['description'], 0, 500),
                'quantity' => (string) $quantity,
                'unit_price' => (string) $price,
                'affectation' => (string) $affectation,
                'unit' => 'ZZ',
            ];
        }

        return $prepared;
    }

    /**
     * En modo total se copian los importes del documento; en los demás se
     * calculan con SaleCalculator.
     *
     * @param  list<array{source: ElectronicDocumentItem|null, description: string, quantity: string, unit_price: string, affectation: string, unit: string}>  $prepared
     * @return array{lines: list<array<string, mixed>>, op_gravadas: string, op_exoneradas: string, op_inafectas: string, op_exportacion: string, igv: string, icbper: string, total: string}
     */
    private function totals(ElectronicDocument $affected, CreditNoteReason|DebitNoteReason $reason, array $prepared): array
    {
        if ($reason->mode() === 'total') {
            return [
                'lines' => array_values($affected->items->map(fn (ElectronicDocumentItem $i) => [
                    'product_id' => $i->product_id, 'source_item_id' => $i->id, 'code' => $i->code, 'description' => $i->description,
                    'unit_code' => $i->unit_code, 'sunat_product_code' => $i->sunat_product_code, 'quantity' => $i->quantity,
                    'unit_price' => $i->unit_price, 'unit_value' => $i->unit_value, 'igv_affectation' => $i->igv_affectation,
                    'discount' => $i->discount, 'base' => $i->base, 'igv' => $i->igv, 'icbper_applies' => $i->icbper_applies,
                    'icbper' => $i->icbper, 'total' => $i->total,
                ])->all()),
                'op_gravadas' => $affected->op_gravadas,
                'op_exoneradas' => $affected->op_exoneradas,
                'op_inafectas' => $affected->op_inafectas,
                'op_exportacion' => $affected->op_exportacion,
                'igv' => $affected->igv,
                'icbper' => $affected->icbper,
                'total' => $affected->total,
            ];
        }

        $settings = $this->context->companyOrFail()->settingsOrDefault();
        $calc = $this->calculator->calculate(
            (string) $settings->igv_rate,
            (string) $settings->icbper_amount,
            array_map(fn (array $l) => [
                'quantity' => $l['quantity'],
                'unit_price' => $l['unit_price'],
                'affectation' => IgvAffectation::from($l['affectation']),
            ], $prepared),
            '0',
            $this->preferences->string('ivap_rate'),
        );

        $lines = [];
        foreach ($calc->lines as $index => $line) {
            $source = $prepared[$index]['source'];
            $lines[] = [
                'product_id' => $source?->product_id,
                'source_item_id' => $source?->id,
                'code' => $source !== null ? $source->code : 'NOTA-'.($index + 1),
                'description' => $prepared[$index]['description'],
                'unit_code' => $prepared[$index]['unit'],
                'sunat_product_code' => $source?->sunat_product_code,
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice,
                'unit_value' => $line->unitValue,
                'igv_affectation' => $prepared[$index]['affectation'],
                'discount' => '0',
                'base' => $line->base,
                'igv' => $line->igv,
                'icbper_applies' => false,
                'icbper' => '0',
                'total' => $line->total,
            ];
        }

        return [
            'lines' => $lines,
            'op_gravadas' => $calc->opGravadas,
            'op_exoneradas' => $calc->opExoneradas,
            'op_inafectas' => $calc->opInafectas,
            'op_exportacion' => $calc->opExportacion,
            'igv' => $calc->igv,
            'icbper' => $calc->icbper,
            'total' => $calc->total,
        ];
    }

    private function guardCreditLimit(ElectronicDocument $affected, ElectronicDocumentType $type, string $total): void
    {
        if ($type !== ElectronicDocumentType::CreditNote) {
            return;
        }

        $available = BigDecimal::of($affected->total)->minus($this->creditedTotal($affected));

        if (BigDecimal::of($total)->isGreaterThan($available)) {
            throw ValidationException::withMessages(['lines' => "Las notas de crédito no pueden superar el total del documento: disponible S/ {$available}."]);
        }
    }

    private function series(ElectronicDocument $affected, ElectronicDocumentType $type): DocumentSeries
    {
        $letter = substr($affected->series, 0, 1);

        return DocumentSeries::query()
            ->where('establishment_id', $affected->establishment_id)
            ->where('document_type', $type->seriesType())
            ->where('is_active', true)
            ->where('series', 'like', $letter.'%')
            ->orderByDesc('is_default')
            ->orderBy('series')
            ->first()
            ?? throw ValidationException::withMessages([
                'document' => "La sucursal no tiene una serie activa de {$type->label()} que empiece con «{$letter}» (p. ej. {$letter}".($type === ElectronicDocumentType::CreditNote ? 'C01' : 'D01').'). Créala en Configuración › Series.',
            ]);
    }

    private function applyCreditNote(ElectronicDocument $note, ElectronicDocument $affected, ?Sale $sale): void
    {
        $reason = CreditNoteReason::from((string) $note->reason_code);
        $note->load('items');

        // 1) Stock: solo los motivos configurados y productos con control de stock.
        if ($sale !== null && in_array($reason->value, $this->preferences->list('credit_note_stock_reasons'), true)) {
            $this->restock($note, $sale);
        }

        // 2) Estado de la venta.
        if ($sale !== null) {
            if ($reason->cancelsSale()) {
                $sale->forceFill(['status' => SaleStatus::Voided, 'voided_at' => now(), 'void_reason' => "{$reason->label()} ({$note->fullNumber()})"])->save();
            } elseif ($reason === CreditNoteReason::TotalReturn) {
                $sale->forceFill(['status' => SaleStatus::Returned])->save();
            } elseif ($reason === CreditNoteReason::ItemReturn) {
                $fully = $affected->items->every(fn (ElectronicDocumentItem $i) => BigDecimal::of($this->returnedQuantities($affected)[$i->id] ?? '0')->isGreaterThanOrEqualTo($i->quantity));
                $sale->forceFill(['status' => $fully ? SaleStatus::Returned : SaleStatus::PartiallyReturned])->save();
            }
        }

        // 3) Dinero: reducir la deuda y/o devolver.
        $total = BigDecimal::of($note->total);
        $credit = BigDecimal::zero();
        $mode = (string) $note->refund_mode;

        if ($sale !== null && in_array($mode, ['automatico', 'saldo'], true)) {
            $balance = BigDecimal::of($sale->balance);
            $credit = $balance->isLessThan($total) ? $balance : $total;

            if ($credit->isPositive()) {
                $this->reduceInstallments($sale, $credit);
                $newBalance = $balance->minus($credit);
                $sale->forceFill([
                    'balance' => (string) $newBalance,
                    'payment_status' => $newBalance->isZero() ? PaymentStatus::Paid : PaymentStatus::Partial,
                ])->save();
            }
        }

        $refund = match ($mode) {
            'automatico' => $total->minus($credit),
            'efectivo' => $total,
            default => BigDecimal::zero(),
        };

        $note->forceFill([
            'refund_amount' => (string) $refund->toScale(2),
            'refund_status' => $refund->isPositive() ? 'pendiente' : 'no_aplica',
        ]);

        $this->logger->log($note, 'efectos', sprintf(
            'Efectos aplicados: deuda reducida en S/ %s; devolución %s.',
            $credit->toScale(2),
            $refund->isPositive() ? 'pendiente de S/ '.$refund->toScale(2) : 'no aplica',
        ));
    }

    private function applyDebitNote(ElectronicDocument $note, ?Sale $sale): void
    {
        if ($sale === null) {
            return;
        }

        $amount = BigDecimal::of($note->total);
        $number = (int) SaleInstallment::query()->where('sale_id', $sale->id)->max('number') + 1;

        $sale->installments()->create([
            'number' => $number,
            'due_date' => now()->addDays($this->preferences->integer('debit_note_due_days'))->toDateString(),
            'amount' => (string) $amount,
        ]);

        $balance = BigDecimal::of($sale->balance)->plus($amount);
        $sale->forceFill([
            'balance' => (string) $balance,
            'payment_status' => BigDecimal::of($sale->paid_amount)->isPositive() ? PaymentStatus::Partial : PaymentStatus::Pending,
        ])->save();

        $this->logger->log($note, 'efectos', "Se agregó una cuota por cobrar de S/ {$amount} a la venta {$sale->code()}.");
    }

    private function restock(ElectronicDocument $note, Sale $sale): void
    {
        $warehouse = Warehouse::withTrashed()->findOrFail($sale->warehouse_id);
        $lines = [];

        foreach ($note->items as $item) {
            $productId = $item->product_id ?? $this->productFromSaleLine($item, $sale);
            $product = $productId !== null ? Product::withTrashed()->find($productId) : null;

            if ($product === null || ! $product->tracks_stock) {
                continue;
            }

            // Reingresa al costo con que salió en la venta.
            $cost = StockMovement::query()
                ->where('source_type', $sale->getMorphClass())->where('source_id', $sale->id)
                ->where('product_id', $product->id)->where('type', MovementType::Sale)
                ->value('unit_cost');

            $lines[] = ['product' => $product, 'quantity' => $item->quantity, 'unit_cost' => $cost !== null ? (string) $cost : null];
        }

        if ($lines !== []) {
            $this->inventory->move($warehouse, MovementType::SaleReturn, $lines, $note, null, "Nota de crédito {$note->fullNumber()}");
        }
    }

    /**
     * Respaldo para comprobantes creados sin product_id: el ítem del documento
     * afectado tiene el mismo número de línea que el ítem de la venta.
     */
    private function productFromSaleLine(ElectronicDocumentItem $item, Sale $sale): ?int
    {
        $source = $item->source_item_id !== null ? ElectronicDocumentItem::query()->find($item->source_item_id) : null;

        if ($source === null) {
            return null;
        }

        $productId = $sale->items()->where('line_number', $source->line_number)->value('product_id');

        return $productId !== null ? (int) $productId : null;
    }

    private function reduceInstallments(Sale $sale, BigDecimal $credit): void
    {
        $remaining = $credit;

        foreach ($sale->installments()->where('status', '!=', 'pagada')->orderByDesc('number')->get() as $installment) {
            if (! $remaining->isPositive()) {
                break;
            }

            $pending = BigDecimal::of($installment->amount)->minus($installment->paid_amount);
            $applied = $remaining->isGreaterThan($pending) ? $pending : $remaining;
            $newAmount = BigDecimal::of($installment->amount)->minus($applied);

            $installment->update([
                'amount' => (string) $newAmount,
                'status' => BigDecimal::of($installment->paid_amount)->isGreaterThanOrEqualTo($newAmount) ? 'pagada' : $installment->status,
            ]);
            $remaining = $remaining->minus($applied);
        }
    }

    /**
     * Notas que no existen para SUNAT. Una con error de validación sigue
     * contando: se puede reintentar.
     *
     * @return list<string>
     */
    private function failedStatuses(): array
    {
        return [ElectronicStatus::Rejected->value, ElectronicStatus::Voided->value];
    }
}
