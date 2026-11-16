<?php

namespace App\Domain\Reports\Reports;

use App\Domain\Company\Support\CompanyContext;
use App\Domain\Reports\Support\ReportParameters;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\SaleStatus;
use App\Domain\Sales\Models\Sale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SalesReport extends Report
{
    public function key(): string
    {
        return 'ventas';
    }

    public function title(): string
    {
        return 'Ventas';
    }

    public function description(): string
    {
        return 'Cada venta con su comprobante, cliente, vendedor, importes y saldo.';
    }

    public function group(): string
    {
        return 'Ventas';
    }

    /** @var list<array{key: string, label: string, type: 'date_range'|'establishment'|'select'|'text'|'checkbox', options?: array<string, string>}>|null */
    private ?array $filterCache = null;

    public function filters(): array
    {
        return $this->filterCache ??= $this->buildFilters();
    }

    /**
     * @return list<array{key: string, label: string, type: 'date_range'|'establishment'|'select'|'text'|'checkbox', options?: array<string, string>}>
     */
    private function buildFilters(): array
    {
        $kinds = [];
        foreach (DocumentKind::cases() as $kind) {
            $kinds[$kind->value] = $kind->label();
        }
        $statuses = [];
        foreach (SaleStatus::cases() as $status) {
            $statuses[$status->value] = $status->label();
        }

        /** @var array<string, string> $sellers */
        $sellers = DB::table('company_user')->join('users', 'users.id', '=', 'company_user.user_id')
            ->where('company_user.company_id', app(CompanyContext::class)->companyOrFail()->id)
            ->orderBy('users.name')->pluck('users.name', 'users.id')->mapWithKeys(fn ($name, $id) => [(string) $id => (string) $name])->all();

        return [
            self::dateRange(),
            self::establishment(),
            self::select('tipo', 'Tipo', $kinds),
            self::select('estado', 'Estado', $statuses),
            self::select('vendedor', 'Vendedor', $sellers),
        ];
    }

    public function columns(ReportParameters $parameters): array
    {
        return [
            ['key' => 'fecha', 'label' => 'Fecha', 'type' => 'datetime'],
            ['key' => 'venta', 'label' => 'Venta', 'type' => 'text'],
            ['key' => 'comprobante', 'label' => 'Comprobante', 'type' => 'text'],
            ['key' => 'tipo', 'label' => 'Tipo', 'type' => 'text'],
            ['key' => 'cliente_doc', 'label' => 'Doc. cliente', 'type' => 'text'],
            ['key' => 'cliente', 'label' => 'Cliente', 'type' => 'text'],
            ['key' => 'vendedor', 'label' => 'Vendedor', 'type' => 'text'],
            ['key' => 'sucursal', 'label' => 'Sucursal', 'type' => 'text'],
            ['key' => 'condicion', 'label' => 'Condición', 'type' => 'text'],
            ['key' => 'estado', 'label' => 'Estado', 'type' => 'text'],
            ['key' => 'gravadas', 'label' => 'Op. gravadas', 'type' => 'money', 'total' => true],
            ['key' => 'igv', 'label' => 'IGV', 'type' => 'money', 'total' => true],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'total' => true],
            ['key' => 'pagado', 'label' => 'Pagado', 'type' => 'money', 'total' => true],
            ['key' => 'saldo', 'label' => 'Saldo', 'type' => 'money', 'total' => true],
        ];
    }

    public function rows(ReportParameters $parameters): iterable
    {
        $query = Sale::query()
            ->with(['customer:id,document_number,name', 'user:id,name', 'establishment:id,name', 'electronicDocument'])
            ->whereBetween('issued_at', [$parameters->start(), $parameters->end()])
            ->when($parameters->establishmentId !== null, fn (Builder $q) => $q->where('establishment_id', $parameters->establishmentId))
            ->when($parameters->value('tipo') !== null, fn (Builder $q) => $q->where('document_kind', $parameters->value('tipo')))
            ->when($parameters->value('estado') !== null, fn (Builder $q) => $q->where('status', $parameters->value('estado')))
            ->when($parameters->value('vendedor') !== null, fn (Builder $q) => $q->where('user_id', (int) $parameters->value('vendedor')));

        foreach ($query->lazyById(500) as $sale) {
            $document = $sale->electronicDocument;

            yield [
                'fecha' => $sale->issued_at->format('Y-m-d H:i'),
                'venta' => $sale->code(),
                'comprobante' => $document?->number !== null ? $document->fullNumber() : null,
                'tipo' => $sale->document_kind->label(),
                'cliente_doc' => $sale->customer?->document_number,
                'cliente' => $sale->customer?->name,
                'vendedor' => $sale->user?->name,
                'sucursal' => $sale->establishment?->name,
                'condicion' => $sale->payment_condition->label(),
                'estado' => $sale->status->label(),
                'gravadas' => self::money($sale->op_gravadas),
                'igv' => self::money($sale->igv),
                'total' => self::money($sale->total),
                'pagado' => self::money($sale->paid_amount),
                'saldo' => self::money($sale->balance),
            ];
        }
    }
}
