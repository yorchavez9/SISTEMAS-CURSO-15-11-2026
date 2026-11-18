<?php

namespace App\Domain\Reports\Services;

use App\Domain\Billing\Enums\BatchKind;
use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\SunatBatch;
use App\Domain\Cash\Models\CashSession;
use App\Domain\Catalog\Models\Product;
use App\Domain\Company\Models\Certificate;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Inventory\Models\ProductStock;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Sales\Enums\SaleStatus;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\Sale;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Indicadores del panel (docs/analisis/04 §5.1). Todo se calcula en MySQL
 * por empresa y, opcionalmente, por sucursal; el resultado se cachea los
 * segundos configurados en Preferencias › Panel.
 *
 * Ventas = suma de `sales.total` no anuladas (incluye devoluciones parciales:
 * su efecto va por las notas de crédito). Ingresos = pagos confirmados.
 */
class DashboardQueryService
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly Preferences $preferences,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function data(?int $establishmentId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $company = $this->context->companyOrFail();
        $ttl = $this->preferences->integer('dashboard_cache_seconds');
        $key = sprintf('dashboard:%d:%s:%s:%s', $company->id, $establishmentId ?? 'todas', $from->toDateString(), $to->toDateString());

        $build = fn (): array => $this->build($establishmentId, $from, $to);

        return $ttl > 0 ? Cache::remember($key, $ttl, $build) : $build();
    }

    /**
     * @return array<string, mixed>
     */
    private function build(?int $establishmentId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $today = CarbonImmutable::today();
        $start = $from->startOfDay();
        $end = $to->endOfDay();

        // Periodo anterior del mismo largo, justo antes del rango.
        $days = (int) $start->diffInDays($end->startOfDay()) + 1;
        $previousEnd = $start->subDay()->endOfDay();
        $previousStart = $previousEnd->subDays($days - 1)->startOfDay();
        $income = fn (CarbonImmutable $a, CarbonImmutable $b) => $this->money(Payment::query()
            ->where('status', 'confirmado')
            ->whereBetween('paid_at', [$a, $b])
            ->when($establishmentId !== null, fn (Builder $q) => $q->whereHas('sale', fn (Builder $s) => $this->scopeSales($s, $establishmentId)))
            ->sum('amount'));

        return [
            'kpis' => [
                'today' => $this->salesTotal($establishmentId, $today->startOfDay(), $today->endOfDay()),
                'week' => $this->salesTotal($establishmentId, $today->startOfWeek(), $today->endOfDay()),
                'month' => $this->salesTotal($establishmentId, $today->startOfMonth(), $today->endOfDay()),
                'range' => $this->salesTotal($establishmentId, $start, $end),
                'income' => $income($start, $end),
                // Comparación con el periodo anterior (mismo número de días).
                'previous' => [
                    'from' => $previousStart->toDateString(),
                    'to' => $previousEnd->toDateString(),
                    'range' => $this->salesTotal($establishmentId, $previousStart, $previousEnd),
                    'income' => $income($previousStart, $previousEnd),
                ],
                'receivable' => $this->money($this->sales($establishmentId)->where('balance', '>', 0)->where('status', '!=', SaleStatus::Voided->value)->sum('balance')),
                'documents' => $this->documentCounts($establishmentId, $start, $end),
            ],
            'daily' => $this->daily($establishmentId, $to),
            // Mismo número de días, inmediatamente antes (para superponer).
            'dailyPrevious' => $this->daily($establishmentId, $to->subDays(max(7, $this->preferences->integer('dashboard_daily_days')))),
            'byMethod' => $this->byMethod($establishmentId, $start, $end),
            'byEstablishment' => $establishmentId === null ? $this->byEstablishment($start, $end) : [],
            'byKind' => $this->byKind($establishmentId, $start, $end),
            'topProducts' => $this->topProducts($establishmentId, $start, $end),
            'recentSales' => $this->recentSales($establishmentId),
            'alerts' => $this->alerts($establishmentId),
            'generatedAt' => now()->toIso8601String(),
        ];
    }

    /**
     * @return Builder<Sale>
     */
    private function sales(?int $establishmentId): Builder
    {
        return $this->scopeSales(Sale::query(), $establishmentId);
    }

    /**
     * Ventas para agregados: índice de cobertura forzado (solo MySQL).
     *
     * @return Builder<Sale>
     */
    private function salesAgg(?int $establishmentId): Builder
    {
        return $this->cover($this->sales($establishmentId), 'sales_dash_cover');
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function cover(Builder $query, string $index): Builder
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $query->getQuery()->forceIndex($index);
        }

        return $query;
    }

    /**
     * @param  Builder<Sale>  $query
     * @return Builder<Sale>
     */
    private function scopeSales(Builder $query, ?int $establishmentId): Builder
    {
        return $query->when($establishmentId !== null, fn (Builder $q) => $q->where('establishment_id', $establishmentId));
    }

    /**
     * @return array{total: string, count: int}
     */
    private function salesTotal(?int $establishmentId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = $this->salesAgg($establishmentId)
            ->where('status', '!=', SaleStatus::Voided->value)
            ->whereBetween('issued_at', [$from, $to])
            ->selectRaw('count(*) as c, coalesce(sum(total), 0) as t')
            ->first();

        return ['total' => $this->money($row?->getAttribute('t')), 'count' => (int) $row?->getAttribute('c')];
    }

    /**
     * @return array{accepted_invoices: int, accepted_receipts: int, pending: int, rejected: int}
     */
    private function documentCounts(?int $establishmentId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $base = fn () => $this->cover(ElectronicDocument::query(), 'edocs_status_cover')->currentAccount()->when($establishmentId !== null, fn (Builder $q) => $q->where('establishment_id', $establishmentId));

        return [
            'accepted_invoices' => $base()->where('document_type', ElectronicDocumentType::Invoice)->where('status', ElectronicStatus::Accepted)->whereBetween('issue_date', [$from->toDateString(), $to->toDateString()])->count(),
            'accepted_receipts' => $base()->where('document_type', ElectronicDocumentType::Receipt)->where('status', ElectronicStatus::Accepted)->whereBetween('issue_date', [$from->toDateString(), $to->toDateString()])->count(),
            'pending' => $base()->whereIn('status', [ElectronicStatus::Pending, ElectronicStatus::Sending, ElectronicStatus::Registered, ElectronicStatus::Uncertain, ElectronicStatus::NeedsReview])->count(),
            'rejected' => $base()->whereIn('status', [ElectronicStatus::Rejected, ElectronicStatus::ValidationError])->count(),
        ];
    }

    /**
     * Ventas por día de los últimos N días (preferencia), incluidos los días sin ventas.
     *
     * @return list<array{date: string, total: string, count: int}>
     */
    private function daily(?int $establishmentId, CarbonImmutable $to): array
    {
        $days = max(7, $this->preferences->integer('dashboard_daily_days'));
        $from = $to->subDays($days - 1)->startOfDay();

        $rows = $this->salesAgg($establishmentId)
            ->where('status', '!=', SaleStatus::Voided->value)
            ->whereBetween('issued_at', [$from, $to->endOfDay()])
            ->selectRaw('date(issued_at) as d, count(*) as c, coalesce(sum(total), 0) as t')
            ->groupByRaw('date(issued_at)')
            ->get()
            ->keyBy(fn ($r) => substr((string) $r->getAttribute('d'), 0, 10));

        $series = [];
        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $row = $rows->get($day->toDateString());
            $series[] = [
                'date' => $day->toDateString(),
                'total' => $this->money($row?->getAttribute('t')),
                'count' => (int) $row?->getAttribute('c'),
            ];
        }

        return $series;
    }

    /**
     * @return list<array{label: string, total: string}>
     */
    private function byMethod(?int $establishmentId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->ranked(Payment::query()
            ->join('payment_methods', 'payment_methods.id', '=', 'payments.payment_method_id')
            ->where('payments.status', 'confirmado')
            ->whereBetween('payments.paid_at', [$from, $to])
            ->when($establishmentId !== null, fn (Builder $q) => $q->whereHas('sale', fn (Builder $s) => $this->scopeSales($s, $establishmentId)))
            ->groupBy('payment_methods.name')
            ->selectRaw('payment_methods.name as label, sum(payments.amount) as total')
            ->get());
    }

    /**
     * @return list<array{label: string, total: string}>
     */
    private function byEstablishment(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->ranked($this->cover(Sale::query(), 'sales_dash_cover')
            ->join('establishments', 'establishments.id', '=', 'sales.establishment_id')
            ->where('sales.status', '!=', SaleStatus::Voided->value)
            ->whereBetween('sales.issued_at', [$from, $to])
            ->groupBy('establishments.name')
            ->selectRaw('establishments.name as label, sum(sales.total) as total')
            ->get());
    }

    /**
     * @return list<array{label: string, total: string}>
     */
    private function byKind(?int $establishmentId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $labels = ['factura' => 'Factura', 'boleta' => 'Boleta', 'nota_venta' => 'Nota de venta'];

        return array_map(fn (array $r) => ['label' => $labels[$r['label']] ?? $r['label'], 'total' => $r['total']], $this->ranked($this->salesAgg($establishmentId)
            ->where('status', '!=', SaleStatus::Voided->value)
            ->whereBetween('issued_at', [$from, $to])
            ->groupBy('document_kind')
            ->selectRaw('document_kind as label, sum(total) as total')
            ->get()));
    }

    /**
     * @return list<array{product_id: int, code: string, name: string, quantity: string, total: string}>
     */
    private function topProducts(?int $establishmentId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $limit = max(1, $this->preferences->integer('dashboard_top_products'));

        $mysql = DB::connection()->getDriverName() === 'mysql';
        $rows = DB::table($mysql ? DB::raw('sales force index (sales_dash_cover)') : 'sales')
            ->join($mysql ? DB::raw('sale_items force index (sale_items_top_cover)') : 'sale_items', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.company_id', $this->context->companyOrFail()->id)
            ->where('sales.status', '!=', SaleStatus::Voided->value)
            ->whereBetween('sales.issued_at', [$from, $to])
            ->when($establishmentId !== null, fn ($q) => $q->where('sales.establishment_id', $establishmentId))
            ->groupBy('sale_items.product_id', 'sale_items.code')
            ->selectRaw('sale_items.product_id, sale_items.code, sum(sale_items.quantity) as qty, sum(sale_items.total) as amount')
            ->orderByDesc('amount')
            ->limit($limit)
            ->get();
        $names = Product::query()->whereIn('id', $rows->pluck('product_id'))->pluck('name', 'id')->all();

        return array_values($rows
            ->map(fn ($r) => [
                'product_id' => (int) $r->product_id,
                'code' => (string) $r->code,
                'name' => (string) ($names[(int) $r->product_id] ?? $r->code),
                'quantity' => (string) BigDecimal::of((string) $r->qty)->toScale(4, RoundingMode::HalfUp),
                'total' => $this->money($r->amount),
            ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentSales(?int $establishmentId): array
    {
        return array_values($this->sales($establishmentId)
            ->with('customer:id,name')
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (Sale $s) => [
                'id' => $s->id,
                'code' => $s->code(),
                'customer' => $s->customer?->name,
                'kind' => $s->document_kind->label(),
                'total' => $s->total,
                'status' => $s->status->value,
                'document_status' => $s->document_status->value,
                'issued_at' => $s->issued_at->toIso8601String(),
            ])->all());
    }

    /**
     * Alertas accionables; cada una con su enlace de destino (lado del cliente).
     *
     * @return list<array{key: string, level: 'warning'|'critical', title: string, detail: string}>
     */
    private function alerts(?int $establishmentId): array
    {
        $alerts = [];

        $warehouses = Warehouse::query()->when($establishmentId !== null, fn (Builder $q) => $q->where('establishment_id', $establishmentId))->pluck('id');
        $lowStock = ProductStock::query()->whereIn('warehouse_id', $warehouses)->where('min_stock', '>', 0)->whereColumn('quantity', '<', 'min_stock')->count();
        if ($lowStock > 0) {
            $alerts[] = ['key' => 'stock', 'level' => 'warning', 'title' => "{$lowStock} producto(s) bajo el stock mínimo", 'detail' => 'Revisa Inventario › Stock con el filtro «solo bajo mínimo».'];
        }

        $hours = max(1, $this->preferences->integer('dashboard_cash_open_alert_hours'));
        $oldSessions = CashSession::query()->where('status', CashSession::OPEN)->where('opened_at', '<', now()->subHours($hours))->count();
        if ($oldSessions > 0) {
            $alerts[] = ['key' => 'cash', 'level' => 'warning', 'title' => "{$oldSessions} turno(s) de caja abiertos hace más de {$hours} h", 'detail' => 'Ciérralos con su arqueo en Caja.'];
        }

        $problems = ElectronicDocument::query()->whereIn('status', [ElectronicStatus::Rejected, ElectronicStatus::ValidationError, ElectronicStatus::NeedsReview, ElectronicStatus::Uncertain])->count();
        if ($problems > 0) {
            $alerts[] = ['key' => 'documents', 'level' => 'critical', 'title' => "{$problems} comprobante(s) con problemas", 'detail' => 'Rechazados, con error, inciertos o por revisar: Comprobantes › «Con problemas».'];
        }

        $alertDays = $this->preferences->integer('void_alert_days');
        $summaryLate = ElectronicDocument::query()->where('document_type', ElectronicDocumentType::Receipt)->where('send_mode', 'resumen')
            ->where('status', ElectronicStatus::Registered)->whereDate('issue_date', '<=', now()->subDays($alertDays)->toDateString())->count();
        if ($summaryLate > 0) {
            $alerts[] = ['key' => 'summary', 'level' => 'critical', 'title' => "{$summaryLate} boleta(s) sin resumen diario hace {$alertDays} días o más", 'detail' => 'El plazo de SUNAT es de 7 días: envíalas en Bajas y resúmenes.'];
        }

        $refunds = ElectronicDocument::query()->where('refund_status', 'pendiente')->count();
        if ($refunds > 0) {
            $alerts[] = ['key' => 'refunds', 'level' => 'warning', 'title' => "{$refunds} devolución(es) de dinero pendiente(s)", 'detail' => 'Comprobantes › «Devoluciones pendientes».'];
        }

        $failedBatches = SunatBatch::query()->whereIn('kind', [BatchKind::Voiding->value, BatchKind::SummaryVoiding->value, BatchKind::Summary->value])
            ->whereIn('status', [ElectronicStatus::Rejected, ElectronicStatus::ValidationError, ElectronicStatus::NeedsReview])->count();
        if ($failedBatches > 0) {
            $alerts[] = ['key' => 'batches', 'level' => 'critical', 'title' => "{$failedBatches} baja(s) o resumen(es) con problemas", 'detail' => 'Revísalos en Bajas y resúmenes.'];
        }

        $certificate = Certificate::query()->whereNotNull('valid_until')->latest('valid_until')->first();
        if ($certificate !== null && $certificate->valid_until !== null && $certificate->valid_until->lessThan(now()->addDays(30))) {
            $alerts[] = ['key' => 'certificate', 'level' => $certificate->valid_until->isPast() ? 'critical' : 'warning', 'title' => 'El certificado digital vence el '.$certificate->valid_until->format('d/m/Y'), 'detail' => 'Súbelo de nuevo en Configuración › Certificado.'];
        }

        return $alerts;
    }

    /**
     * @param  iterable<Model>  $rows
     * @return list<array{label: string, total: string}>
     */
    private function ranked(iterable $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            $result[] = ['label' => (string) $row->getAttribute('label'), 'total' => $this->money($row->getAttribute('total'))];
        }

        usort($result, fn (array $a, array $b) => BigDecimal::of($b['total'])->compareTo($a['total']));

        return $result;
    }

    private function money(mixed $value): string
    {
        return (string) BigDecimal::of(is_numeric($value) ? (string) $value : '0')->toScale(2, RoundingMode::HalfUp);
    }
}
