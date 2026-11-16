<?php

namespace App\Domain\Reports\Reports;

use App\Domain\Reports\Support\ReportParameters;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Builder;

class PaymentsReport extends Report
{
    public function key(): string
    {
        return 'cobros';
    }

    public function title(): string
    {
        return 'Cobros por medio de pago';
    }

    public function description(): string
    {
        return 'Cada pago confirmado con su venta, cliente, medio y usuario.';
    }

    public function group(): string
    {
        return 'Ventas';
    }

    public function filters(): array
    {
        /** @var array<string, string> $methods */
        $methods = PaymentMethod::query()->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all();

        return [self::dateRange(), self::establishment(), self::select('medio', 'Medio de pago', $methods)];
    }

    public function columns(ReportParameters $parameters): array
    {
        return [
            ['key' => 'fecha', 'label' => 'Fecha', 'type' => 'datetime'],
            ['key' => 'venta', 'label' => 'Venta', 'type' => 'text'],
            ['key' => 'cliente', 'label' => 'Cliente', 'type' => 'text'],
            ['key' => 'medio', 'label' => 'Medio de pago', 'type' => 'text'],
            ['key' => 'referencia', 'label' => 'Referencia', 'type' => 'text'],
            ['key' => 'usuario', 'label' => 'Usuario', 'type' => 'text'],
            ['key' => 'monto', 'label' => 'Monto', 'type' => 'money', 'total' => true],
        ];
    }

    public function rows(ReportParameters $parameters): iterable
    {
        $query = Payment::query()
            ->with(['sale:id,sale_number,customer_id,establishment_id,document_kind', 'sale.customer:id,name', 'method:id,name', 'user:id,name'])
            ->where('status', 'confirmado')
            ->whereBetween('paid_at', [$parameters->start(), $parameters->end()])
            ->when($parameters->establishmentId !== null, fn (Builder $q) => $q->whereHas('sale', fn (Builder $s) => $s->where('establishment_id', $parameters->establishmentId)))
            ->when($parameters->value('medio') !== null, fn (Builder $q) => $q->where('payment_method_id', (int) $parameters->value('medio')));

        foreach ($query->lazyById(500) as $payment) {
            yield [
                'fecha' => $payment->paid_at->format('Y-m-d H:i'),
                'venta' => $payment->sale?->code(),
                'cliente' => $payment->sale?->customer?->name,
                'medio' => $payment->method?->name,
                'referencia' => $payment->reference,
                'usuario' => $payment->user?->name,
                'monto' => self::money($payment->amount),
            ];
        }
    }
}
