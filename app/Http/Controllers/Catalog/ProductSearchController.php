<?php

namespace App\Http\Controllers\Catalog;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductPrice;
use App\Domain\Inventory\Models\ProductStock;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Búsqueda rápida de productos activos (JSON) para los selectores de
 * inventario y, más adelante, el punto de venta. Un código de barras exacto
 * tiene prioridad.
 */
class ProductSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['required', 'string', 'max:60'],
            'stock_only' => ['boolean'],
            'warehouse_id' => ['nullable', 'integer'],
            'price_list_id' => ['nullable', 'integer'],
        ]);

        $term = trim($request->string('q')->toString());
        $like = '%'.addcslashes($term, '%_\\').'%';

        $products = Product::query()
            ->with(['unit:id,sunat_code', 'images' => fn ($q) => $q->where('is_primary', true)])
            ->where('is_active', true)
            ->when($request->boolean('stock_only'), fn (Builder $q) => $q->where('tracks_stock', true))
            ->where(fn (Builder $q) => $q
                ->whereHas('barcodes', fn (Builder $q) => $q->where('barcode', $term))
                ->orWhere('code', $term)
                ->orWhere('code', 'like', $like)
                ->orWhere('name', 'like', $like))
            ->orderByRaw('case when code = ? then 0 else 1 end', [$term])
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'code', 'name', 'unit_id', 'sale_price', 'min_price', 'tracks_stock', 'igv_affectation', 'icbper_applies']);

        $stocks = $request->filled('warehouse_id')
            ? ProductStock::query()->where('warehouse_id', $request->integer('warehouse_id'))
                ->whereIn('product_id', $products->pluck('id'))->pluck('quantity', 'product_id')
            : collect();

        // Precio de la lista elegida (POS); sin precio en la lista, el de venta.
        $listPrices = $request->filled('price_list_id')
            ? ProductPrice::query()->where('price_list_id', $request->integer('price_list_id'))
                ->whereIn('product_id', $products->pluck('id'))->pluck('price', 'product_id')
            : collect();

        return response()->json(['results' => $products->map(fn (Product $p) => [
            'id' => $p->id,
            'code' => $p->code,
            'name' => $p->name,
            'unit' => $p->unit->sunat_code,
            'sale_price' => $p->sale_price,
            'price' => $listPrices->get($p->id) ?? $p->sale_price,
            'min_price' => $p->min_price,
            'igv_affectation' => $p->igv_affectation->value,
            'icbper' => $p->icbper_applies,
            'tracks_stock' => $p->tracks_stock,
            'stock' => $stocks->get($p->id),
            // Imagen principal (opcional).
            'image' => $p->images->first()?->url(),
        ])->values()]);
    }
}
