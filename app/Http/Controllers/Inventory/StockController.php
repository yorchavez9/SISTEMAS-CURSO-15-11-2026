<?php

namespace App\Http\Controllers\Inventory;

use App\Domain\Catalog\Models\Category;
use App\Domain\Inventory\Models\ProductStock;
use App\Domain\Inventory\Models\Warehouse;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Inventario › Stock actual por producto y almacén. */
class StockController extends Controller
{
    public function index(Request $request): Response
    {
        $query = ListQuery::from($request, ['name', 'quantity', 'value'], 'name', filterKeys: ['warehouse', 'category', 'low']);

        $stocks = ProductStock::query()
            ->join('products', 'products.id', '=', 'product_stocks.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'product_stocks.warehouse_id')
            ->whereNull('products.deleted_at')
            ->select([
                'product_stocks.*', 'products.code', 'products.name', 'products.category_id',
                'warehouses.name as warehouse_name',
                DB::raw('product_stocks.quantity * product_stocks.avg_cost as value'),
            ])
            ->when($query->search, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('products.name', 'like', $query->likePattern())
                ->orWhere('products.code', 'like', $query->likePattern())))
            ->when($query->filters['warehouse'] ?? null, fn (Builder $q, string $w) => $q->where('product_stocks.warehouse_id', (int) $w))
            ->when($query->filters['category'] ?? null, fn (Builder $q, string $c) => $q->where(fn (Builder $q) => $q
                ->where('products.category_id', (int) $c)
                ->orWhereIn('products.category_id', Category::query()->where('parent_id', (int) $c)->select('id'))))
            ->when(($query->filters['low'] ?? null) === '1', fn (Builder $q) => $q
                ->where('product_stocks.min_stock', '>', 0)
                ->whereColumn('product_stocks.quantity', '<=', 'product_stocks.min_stock'))
            ->orderBy(match ($query->sort) {
                'quantity' => 'product_stocks.quantity',
                'value' => 'value',
                default => 'products.name',
            }, $query->direction)
            ->paginate($query->perPage)
            ->withQueryString()
            ->through(fn (ProductStock $s) => [
                'id' => $s->id,
                'product_id' => $s->product_id,
                'code' => $s->getAttribute('code'),
                'name' => $s->getAttribute('name'),
                'warehouse' => $s->getAttribute('warehouse_name'),
                'quantity' => $s->quantity,
                'min_stock' => $s->min_stock,
                'avg_cost' => $s->avg_cost,
                'value' => number_format((float) $s->getAttribute('value'), 2, '.', ''),
                'low' => (float) $s->min_stock > 0 && (float) $s->quantity <= (float) $s->min_stock,
            ]);

        return Inertia::render('inventory/stock', [
            'stocks' => $stocks,
            'query' => $query->toArray(),
            'warehouses' => Warehouse::query()->with('establishment:id,cod_local')->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Warehouse $w) => ['id' => $w->id, 'label' => $w->name]),
            'categories' => Category::query()->whereNull('parent_id')->orderBy('name')->get(['id', 'name'])
                ->map(fn (Category $c) => ['id' => $c->id, 'label' => $c->name]),
            'totals' => [
                'value' => number_format((float) ProductStock::query()->sum(DB::raw('quantity * avg_cost')), 2, '.', ''),
                'low' => ProductStock::query()->where('min_stock', '>', 0)->whereColumn('quantity', '<=', 'min_stock')->count(),
            ],
        ]);
    }

    public function updateMin(Request $request, int $stock): RedirectResponse
    {
        abort_unless($request->user()?->can('inventory.adjust'), 403);
        $request->validate(['min_stock' => ['required', 'numeric', 'min:0', 'max:99999999']], [], ['min_stock' => 'stock mínimo']);

        ProductStock::query()->findOrFail($stock)->update(['min_stock' => number_format((float) $request->input('min_stock'), 4, '.', '')]);
        $this->toast('Stock mínimo actualizado.');

        return back();
    }
}
