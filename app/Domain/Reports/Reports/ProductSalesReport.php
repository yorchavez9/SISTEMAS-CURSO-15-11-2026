<?php

namespace App\Domain\Reports\Reports;

use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Reports\Support\ReportParameters;
use App\Domain\Sales\Enums\SaleStatus;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Models\SaleItem;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;

/**
 * Productos vendidos con margen. El costo es el de salida del kardex (costo
 * promedio al momento de la venta); los servicios sin stock no tienen costo.
 * No descuenta devoluciones por nota de crédito.
 */
class ProductSalesReport extends Report
{
    public function key(): string
    {
        return 'productos';
    }

    public function title(): string
    {
        return 'Productos vendidos y margen';
    }

    public function description(): string
    {
        return 'Cantidad, importe, costo de salida y margen por producto. Ordena por más o menos vendidos.';
    }

    public function group(): string
    {
        return 'Ventas';
    }

    public function filters(): array
    {
        return [
            self::dateRange(),
            self::establishment(),
            self::select('orden', 'Orden', ['mas' => 'Más vendidos primero', 'menos' => 'Menos vendidos primero']),
        ];
    }

    public function columns(ReportParameters $parameters): array
    {
        return [
            ['key' => 'codigo', 'label' => 'Código', 'type' => 'text'],
            ['key' => 'producto', 'label' => 'Producto', 'type' => 'text'],
            ['key' => 'cantidad', 'label' => 'Cantidad', 'type' => 'number'],
            ['key' => 'base', 'label' => 'Valor de venta', 'type' => 'money', 'total' => true],
            ['key' => 'total', 'label' => 'Importe con IGV', 'type' => 'money', 'total' => true],
            ['key' => 'costo', 'label' => 'Costo', 'type' => 'money', 'total' => true],
            ['key' => 'margen', 'label' => 'Margen', 'type' => 'money', 'total' => true],
            ['key' => 'margen_pct', 'label' => 'Margen %', 'type' => 'percent'],
        ];
    }

    public function rows(ReportParameters $parameters): iterable
    {
        $sales = fn (Builder $q) => $q
            ->where('sales.status', '!=', SaleStatus::Voided->value)
            ->whereBetween('sales.issued_at', [$parameters->start(), $parameters->end()])
            ->when($parameters->establishmentId !== null, fn (Builder $b) => $b->where('sales.establishment_id', $parameters->establishmentId));

        $items = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->tap($sales)
            ->groupBy('sale_items.product_id', 'sale_items.code', 'sale_items.description')
            ->selectRaw('sale_items.product_id as product_id, sale_items.code as code, sale_items.description as description, sum(sale_items.quantity) as qty, sum(sale_items.base_amount) as base, sum(sale_items.total) as amount')
            ->orderBy('amount', $parameters->value('orden') === 'menos' ? 'asc' : 'desc')
            ->get();

        $costs = StockMovement::query()
            ->join('sales', 'sales.id', '=', 'stock_movements.source_id')
            ->where('stock_movements.source_type', (new Sale)->getMorphClass())
            ->where('stock_movements.type', MovementType::Sale->value)
            ->tap($sales)
            ->groupBy('stock_movements.product_id')
            ->selectRaw('stock_movements.product_id as product_id, sum(abs(stock_movements.total_cost)) as cost')
            ->pluck('cost', 'product_id');

        foreach ($items as $item) {
            $base = BigDecimal::of(self::money($item->getAttribute('base')));
            $cost = $costs->get((int) $item->getAttribute('product_id'));
            $margin = $cost !== null ? $base->minus(self::money($cost)) : null;

            yield [
                'codigo' => (string) $item->getAttribute('code'),
                'producto' => (string) $item->getAttribute('description'),
                'cantidad' => self::number($item->getAttribute('qty')),
                'base' => (string) $base,
                'total' => self::money($item->getAttribute('amount')),
                'costo' => $cost !== null ? self::money($cost) : null,
                'margen' => $margin !== null ? (string) $margin : null,
                'margen_pct' => $margin !== null && $base->isPositive() ? (string) $margin->multipliedBy(100)->dividedBy($base, 2, RoundingMode::HalfUp) : null,
            ];
        }
    }
}
