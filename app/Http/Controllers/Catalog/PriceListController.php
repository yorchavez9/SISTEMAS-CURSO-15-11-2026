<?php

namespace App\Http\Controllers\Catalog;

use App\Domain\Catalog\Models\PriceList;
use App\Domain\Catalog\Models\ProductPrice;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Customers\Models\Customer;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Listas de precios adicionales al precio base del producto.
 */
class PriceListController extends Controller
{
    public function index(): Response
    {
        $products = ProductPrice::query()->selectRaw('price_list_id, count(*) as total')->groupBy('price_list_id')->pluck('total', 'price_list_id');
        $customers = Customer::query()->whereNotNull('price_list_id')->selectRaw('price_list_id, count(*) as total')->groupBy('price_list_id')->pluck('total', 'price_list_id');

        return Inertia::render('price-lists/index', [
            'priceLists' => PriceList::query()->orderBy('name')->get()->map(fn (PriceList $list) => [
                'id' => $list->id,
                'name' => $list->name,
                'is_active' => $list->is_active,
                'products_count' => (int) ($products[$list->id] ?? 0),
                'customers_count' => (int) ($customers[$list->id] ?? 0),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        PriceList::create($this->validated($request, null));
        $this->toast('Lista de precios creada. Asigna precios desde cada producto.');

        return back();
    }

    public function update(Request $request, int $priceList): RedirectResponse
    {
        $model = PriceList::query()->findOrFail($priceList);
        $model->update($this->validated($request, $model));
        $this->toast('Lista de precios actualizada.');

        return back();
    }

    public function destroy(Request $request, int $priceList): RedirectResponse
    {
        abort_unless($request->user()?->can('products.prices'), 403);
        $model = PriceList::query()->findOrFail($priceList);

        // Los clientes que la usaban vuelven al precio base.
        Customer::query()->where('price_list_id', $model->id)->update(['price_list_id' => null]);
        $model->delete();
        $this->toast('Lista de precios eliminada.');

        return back();
    }

    /**
     * @return array{name: string, is_active: bool}
     */
    private function validated(Request $request, ?PriceList $priceList): array
    {
        abort_unless($request->user()?->can('products.prices'), 403);

        $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('price_lists', 'name')
                ->where('company_id', app(CompanyContext::class)->id())->whereNull('deleted_at')->ignore($priceList?->id)],
            'is_active' => ['boolean'],
        ], ['name.unique' => 'Ya existe una lista con ese nombre.'], ['name' => 'nombre']);

        return ['name' => $request->string('name')->trim()->toString(), 'is_active' => $request->boolean('is_active', true)];
    }
}
