<?php

namespace App\Domain\Reports\Reports;

use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Reports\Support\ReportParameters;
use Illuminate\Database\Eloquent\Builder;

class KardexReport extends Report
{
    public function key(): string
    {
        return 'kardex';
    }

    public function title(): string
    {
        return 'Kardex';
    }

    public function description(): string
    {
        return 'Movimientos de inventario con saldo y costo promedio después de cada uno.';
    }

    public function group(): string
    {
        return 'Inventario';
    }

    public function permission(): string
    {
        return 'inventory.view';
    }

    public function filters(): array
    {
        $types = [];
        foreach (MovementType::cases() as $type) {
            $types[$type->value] = $type->label();
        }

        return [self::dateRange(), self::establishment(), self::text('producto', 'Código de producto'), self::select('tipo', 'Tipo de movimiento', $types)];
    }

    public function columns(ReportParameters $parameters): array
    {
        return [
            ['key' => 'fecha', 'label' => 'Fecha', 'type' => 'datetime'],
            ['key' => 'codigo', 'label' => 'Código', 'type' => 'text'],
            ['key' => 'producto', 'label' => 'Producto', 'type' => 'text'],
            ['key' => 'almacen', 'label' => 'Almacén', 'type' => 'text'],
            ['key' => 'tipo', 'label' => 'Movimiento', 'type' => 'text'],
            ['key' => 'cantidad', 'label' => 'Cantidad', 'type' => 'number'],
            ['key' => 'costo_unitario', 'label' => 'Costo unit.', 'type' => 'money'],
            ['key' => 'costo_total', 'label' => 'Costo total', 'type' => 'money'],
            ['key' => 'saldo', 'label' => 'Saldo', 'type' => 'number'],
            ['key' => 'costo_promedio', 'label' => 'Costo prom.', 'type' => 'money'],
            ['key' => 'detalle', 'label' => 'Detalle', 'type' => 'text'],
            ['key' => 'usuario', 'label' => 'Usuario', 'type' => 'text'],
        ];
    }

    public function rows(ReportParameters $parameters): iterable
    {
        $query = StockMovement::query()
            ->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'stock_movements.warehouse_id')
            ->leftJoin('users', 'users.id', '=', 'stock_movements.user_id')
            ->whereBetween('stock_movements.occurred_at', [$parameters->start(), $parameters->end()])
            ->when($parameters->establishmentId !== null, fn (Builder $q) => $q->where('warehouses.establishment_id', $parameters->establishmentId))
            ->when($parameters->value('producto') !== null, fn (Builder $q) => $q->where('products.code', $parameters->value('producto')))
            ->when($parameters->value('tipo') !== null, fn (Builder $q) => $q->where('stock_movements.type', $parameters->value('tipo')))
            ->select(['stock_movements.*', 'products.code as product_code', 'products.name as product_name', 'warehouses.name as warehouse_name', 'users.name as user_name']);

        foreach ($query->lazyById(1000, 'stock_movements.id', 'id') as $movement) {
            yield [
                'fecha' => $movement->occurred_at->format('Y-m-d H:i'),
                'codigo' => (string) $movement->getAttribute('product_code'),
                'producto' => (string) $movement->getAttribute('product_name'),
                'almacen' => (string) $movement->getAttribute('warehouse_name'),
                'tipo' => $movement->type->label(),
                'cantidad' => self::number($movement->quantity),
                'costo_unitario' => self::money($movement->unit_cost),
                'costo_total' => self::money($movement->total_cost),
                'saldo' => self::number($movement->balance_quantity),
                'costo_promedio' => self::money($movement->balance_avg_cost),
                'detalle' => $movement->notes,
                'usuario' => $movement->getAttribute('user_name') !== null ? (string) $movement->getAttribute('user_name') : null,
            ];
        }
    }
}
