<?php

namespace App\Domain\Reports\Reports;

use App\Domain\Inventory\Models\ProductStock;
use App\Domain\Reports\Support\ReportParameters;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;

class InventoryReport extends Report
{
    public function key(): string
    {
        return 'inventario';
    }

    public function title(): string
    {
        return 'Stock valorizado';
    }

    public function description(): string
    {
        return 'Stock actual por almacén al costo promedio, con el mínimo configurado.';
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
        return [self::establishment(), self::checkbox('bajo_minimo', 'Solo bajo el mínimo')];
    }

    public function columns(ReportParameters $parameters): array
    {
        return [
            ['key' => 'codigo', 'label' => 'Código', 'type' => 'text'],
            ['key' => 'producto', 'label' => 'Producto', 'type' => 'text'],
            ['key' => 'almacen', 'label' => 'Almacén', 'type' => 'text'],
            ['key' => 'cantidad', 'label' => 'Cantidad', 'type' => 'number'],
            ['key' => 'minimo', 'label' => 'Mínimo', 'type' => 'number'],
            ['key' => 'costo', 'label' => 'Costo promedio', 'type' => 'money'],
            ['key' => 'valor', 'label' => 'Valor', 'type' => 'money', 'total' => true],
        ];
    }

    public function rows(ReportParameters $parameters): iterable
    {
        $query = ProductStock::query()
            ->join('products', 'products.id', '=', 'product_stocks.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'product_stocks.warehouse_id')
            ->when($parameters->establishmentId !== null, fn (Builder $q) => $q->where('warehouses.establishment_id', $parameters->establishmentId))
            ->when($parameters->flag('bajo_minimo'), fn (Builder $q) => $q->where('product_stocks.min_stock', '>', 0)->whereColumn('product_stocks.quantity', '<', 'product_stocks.min_stock'))
            ->select(['product_stocks.id', 'product_stocks.quantity', 'product_stocks.min_stock', 'product_stocks.avg_cost', 'products.code as product_code', 'products.name as product_name', 'warehouses.name as warehouse_name']);

        foreach ($query->lazyById(1000, 'product_stocks.id', 'id') as $stock) {
            yield [
                'codigo' => (string) $stock->getAttribute('product_code'),
                'producto' => (string) $stock->getAttribute('product_name'),
                'almacen' => (string) $stock->getAttribute('warehouse_name'),
                'cantidad' => self::number($stock->quantity),
                'minimo' => self::number($stock->min_stock),
                'costo' => self::money($stock->avg_cost),
                'valor' => (string) BigDecimal::of((string) $stock->quantity)->multipliedBy((string) $stock->avg_cost)->toScale(2, RoundingMode::HalfUp),
            ];
        }
    }
}
