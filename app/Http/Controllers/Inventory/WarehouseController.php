<?php

namespace App\Http\Controllers\Inventory;

use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Inventory\Models\ProductStock;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\WarehouseService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Inventario › Almacenes (por sucursal). */
class WarehouseController extends Controller
{
    public function __construct(private readonly WarehouseService $warehouses) {}

    public function index(): Response
    {
        $values = ProductStock::query()
            ->groupBy('warehouse_id')
            ->select('warehouse_id', DB::raw('sum(quantity * avg_cost) as value'), DB::raw('sum(case when quantity <> 0 then 1 else 0 end) as products'))
            ->get()->keyBy('warehouse_id');

        return Inertia::render('inventory/warehouses', [
            'warehouses' => Warehouse::query()->with('establishment:id,cod_local,name')->orderBy('establishment_id')->orderBy('name')->get()
                ->map(fn (Warehouse $w) => [
                    'id' => $w->id,
                    'name' => $w->name,
                    'establishment_id' => $w->establishment_id,
                    'establishment' => $w->establishment === null ? null : "{$w->establishment->cod_local} · {$w->establishment->name}",
                    'is_default' => $w->is_default,
                    'is_active' => $w->is_active,
                    'products' => (int) ($values->get($w->id)?->getAttribute('products') ?? 0),
                    'value' => number_format((float) ($values->get($w->id)?->getAttribute('value') ?? 0), 2, '.', ''),
                ]),
            'establishments' => Establishment::query()->where('is_active', true)->orderBy('cod_local')->get(['id', 'cod_local', 'name'])
                ->map(fn (Establishment $e) => ['id' => $e->id, 'label' => "{$e->cod_local} · {$e->name}"]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->warehouses->save($this->user($request), null, $this->validated($request));
        $this->toast('Almacén creado.');

        return back();
    }

    public function update(Request $request, int $warehouse): RedirectResponse
    {
        $this->warehouses->save($this->user($request), Warehouse::query()->findOrFail($warehouse), $this->validated($request));
        $this->toast('Almacén actualizado.');

        return back();
    }

    public function makeDefault(Request $request, int $warehouse): RedirectResponse
    {
        $this->authorizeManage($request);
        $this->warehouses->setDefault($this->user($request), Warehouse::query()->findOrFail($warehouse));
        $this->toast('Almacén predeterminado actualizado.');

        return back();
    }

    public function destroy(Request $request, int $warehouse): RedirectResponse
    {
        $this->authorizeManage($request);
        $this->warehouses->delete($this->user($request), Warehouse::query()->findOrFail($warehouse));
        $this->toast('Almacén eliminado.');

        return back();
    }

    /**
     * @return array{establishment_id: int, name: string, is_active: bool}
     */
    private function validated(Request $request): array
    {
        $this->authorizeManage($request);
        $request->validate([
            'establishment_id' => ['required', 'integer', Rule::exists('establishments', 'id')->where('company_id', app(CompanyContext::class)->id())],
            'name' => ['required', 'string', 'max:100'],
            'is_active' => ['boolean'],
        ], [], ['establishment_id' => 'sucursal', 'name' => 'nombre']);

        return [
            'establishment_id' => $request->integer('establishment_id'),
            'name' => $request->string('name')->trim()->toString(),
            'is_active' => $request->boolean('is_active', true),
        ];
    }

    private function authorizeManage(Request $request): void
    {
        abort_unless($request->user()?->can('inventory.warehouses'), 403);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
