<?php

namespace App\Http\Controllers\Inventory;

use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Catalog\Models\Product;
use App\Domain\Inventory\Models\InventoryAdjustment;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Sales\Models\Sale;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Inventario › Kardex de un producto (movimientos con saldo). */
class KardexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $request->validate([
            'product' => ['nullable', 'integer'],
            'warehouse' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $product = $request->filled('product')
            ? Product::withTrashed()->with('unit:id,sunat_code')->find($request->integer('product'))
            : null;
        $warehouses = Warehouse::withTrashed()->orderBy('name')->get(['id', 'name', 'is_active']);
        $warehouseId = $request->filled('warehouse') ? $request->integer('warehouse') : null;

        $movements = $product === null ? null : StockMovement::query()
            ->with(['user:id,name', 'warehouse:id,name', 'source'])
            ->where('product_id', $product->id)
            ->when($warehouseId, fn ($q, int $id) => $q->where('warehouse_id', $id))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('occurred_at', '>=', $request->string('from')->toString()))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('occurred_at', '<=', $request->string('to')->toString()))
            ->orderByDesc('id')
            ->paginate(in_array($request->integer('per_page'), [15, 25, 50], true) ? $request->integer('per_page') : 25)
            ->withQueryString()
            ->through(fn (StockMovement $m) => [
                'id' => $m->id,
                'occurred_at' => $m->occurred_at->toIso8601String(),
                'warehouse' => $m->warehouse?->name,
                'type' => $m->type->value,
                'type_label' => $m->type->label(),
                'quantity' => $m->quantity,
                'unit_cost' => $m->unit_cost,
                'balance_quantity' => $m->balance_quantity,
                'balance_avg_cost' => $m->balance_avg_cost,
                'source' => $this->sourceLabel($m),
                'notes' => $m->notes,
                'user' => $m->user?->name,
            ]);

        return Inertia::render('inventory/kardex', [
            'product' => $product === null ? null : ['id' => $product->id, 'code' => $product->code, 'name' => $product->name, 'unit' => $product->unit->sunat_code],
            'movements' => $movements,
            'warehouses' => $warehouses->map(fn (Warehouse $w) => ['id' => $w->id, 'label' => $w->name]),
            'filters' => [
                'warehouse' => $warehouseId,
                'from' => $request->input('from'),
                'to' => $request->input('to'),
            ],
        ]);
    }

    private function sourceLabel(StockMovement $movement): ?string
    {
        $source = $movement->source;

        return match (true) {
            $source instanceof InventoryAdjustment, $source instanceof StockTransfer, $source instanceof Sale => $source->code(),
            $source instanceof ElectronicDocument => $source->fullNumber(),
            default => null,
        };
    }
}
