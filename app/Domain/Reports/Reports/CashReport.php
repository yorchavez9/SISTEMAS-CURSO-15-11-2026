<?php

namespace App\Domain\Reports\Reports;

use App\Domain\Cash\Models\CashSession;
use App\Domain\Reports\Support\ReportParameters;
use Illuminate\Database\Eloquent\Builder;

class CashReport extends Report
{
    public function key(): string
    {
        return 'caja';
    }

    public function title(): string
    {
        return 'Turnos de caja';
    }

    public function description(): string
    {
        return 'Aperturas y cierres con el efectivo esperado, el contado y la diferencia.';
    }

    public function group(): string
    {
        return 'Caja';
    }

    public function permission(): string
    {
        return 'cash.view.all';
    }

    public function filters(): array
    {
        return [self::dateRange(), self::establishment(), self::select('estado', 'Estado', [CashSession::OPEN => 'Abierta', CashSession::CLOSED => 'Cerrada'])];
    }

    public function columns(ReportParameters $parameters): array
    {
        return [
            ['key' => 'caja', 'label' => 'Caja', 'type' => 'text'],
            ['key' => 'apertura', 'label' => 'Apertura', 'type' => 'datetime'],
            ['key' => 'abrio', 'label' => 'Abrió', 'type' => 'text'],
            ['key' => 'cierre', 'label' => 'Cierre', 'type' => 'datetime'],
            ['key' => 'cerro', 'label' => 'Cerró', 'type' => 'text'],
            ['key' => 'monto_apertura', 'label' => 'Fondo inicial', 'type' => 'money'],
            ['key' => 'esperado', 'label' => 'Esperado', 'type' => 'money', 'total' => true],
            ['key' => 'contado', 'label' => 'Contado', 'type' => 'money', 'total' => true],
            ['key' => 'diferencia', 'label' => 'Diferencia', 'type' => 'money', 'total' => true],
            ['key' => 'motivo', 'label' => 'Motivo de la diferencia', 'type' => 'text'],
            ['key' => 'estado', 'label' => 'Estado', 'type' => 'text'],
        ];
    }

    public function rows(ReportParameters $parameters): iterable
    {
        $query = CashSession::query()
            ->with(['register:id,name,establishment_id', 'opener:id,name', 'closer:id,name'])
            ->whereBetween('opened_at', [$parameters->start(), $parameters->end()])
            ->when($parameters->establishmentId !== null, fn (Builder $q) => $q->whereHas('register', fn (Builder $r) => $r->where('establishment_id', $parameters->establishmentId)))
            ->when($parameters->value('estado') !== null, fn (Builder $q) => $q->where('status', $parameters->value('estado')));

        foreach ($query->lazyById(500) as $session) {
            yield [
                'caja' => $session->register?->name,
                'apertura' => $session->opened_at->format('Y-m-d H:i'),
                'abrio' => $session->opener?->name,
                'cierre' => $session->closed_at?->format('Y-m-d H:i'),
                'cerro' => $session->closer?->name,
                'monto_apertura' => self::money($session->opening_amount),
                'esperado' => $session->expected_cash !== null ? self::money($session->expected_cash) : null,
                'contado' => $session->counted_cash !== null ? self::money($session->counted_cash) : null,
                'diferencia' => $session->difference !== null ? self::money($session->difference) : null,
                'motivo' => $session->difference_reason,
                'estado' => $session->isOpen() ? 'Abierta' : 'Cerrada',
            ];
        }
    }
}
