<?php

namespace App\Http\Controllers\Inventory;

use App\Domain\Inventory\Enums\AdjustmentKind;
use App\Domain\Inventory\Models\InventoryAdjustment;
use App\Domain\Inventory\Models\InventoryAdjustmentItem;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\AdjustmentService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreAdjustmentRequest;
use App\Http\Support\ListQuery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Inventario › Ajustes (entradas, salidas y conteos). */
class AdjustmentController extends Controller
{
    public function __construct(private readonly AdjustmentService $adjustments) {}

    public function index(Request $request): Response
    {
        $query = ListQuery::from($request, ['number'], 'number', 'desc', ['status', 'kind']);

        $adjustments = InventoryAdjustment::query()
            ->with(['warehouse:id,name', 'creator:id,name'])
            ->withCount('items')
            ->when($query->filters['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s))
            ->when(AdjustmentKind::tryFrom((string) ($query->filters['kind'] ?? '')), fn (Builder $q, AdjustmentKind $k) => $q->where('kind', $k))
            ->when($query->search, fn (Builder $q) => $q->where('notes', 'like', $query->likePattern()))
            ->orderBy('number', $query->direction)
            ->paginate($query->perPage)
            ->withQueryString()
            ->through(fn (InventoryAdjustment $a) => [
                'id' => $a->id,
                'code' => $a->code(),
                'kind' => $a->kind->value,
                'kind_label' => $a->kind->label(),
                'reason' => $a->kind->reasons()[$a->reason] ?? $a->reason,
                'warehouse' => $a->warehouse?->name,
                'status' => $a->status,
                'items_count' => (int) $a->getAttribute('items_count'),
                'creator' => $a->creator?->name,
                'created_at' => $a->created_at?->toIso8601String(),
            ]);

        return Inertia::render('inventory/adjustments/index', [
            'adjustments' => $adjustments,
            'query' => $query->toArray(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('inventory/adjustments/create', [
            'warehouses' => $this->warehouseOptions(),
            'kinds' => AdjustmentKind::options(),
        ]);
    }

    public function store(StoreAdjustmentRequest $request): RedirectResponse
    {
        $adjustment = $this->adjustments->create(
            $this->user($request),
            Warehouse::query()->findOrFail($request->integer('warehouse_id')),
            AdjustmentKind::from($request->string('kind')->toString()),
            $request->string('reason')->toString(),
            $request->filled('notes') ? $request->string('notes')->trim()->toString() : null,
            $request->items(),
            $request->wantsApproval(),
        );

        $this->toast($adjustment->fresh()?->status === 'aprobado'
            ? "Ajuste {$adjustment->code()} aprobado: el stock se actualizó."
            : "Ajuste {$adjustment->code()} registrado. Queda pendiente de aprobación.");

        return to_route('inventory.adjustments.show', $adjustment->id);
    }

    public function show(int $adjustment): Response
    {
        $model = InventoryAdjustment::query()
            ->with(['warehouse:id,name', 'creator:id,name', 'approver:id,name', 'items.product:id,code,name'])
            ->findOrFail($adjustment);

        return Inertia::render('inventory/adjustments/show', [
            'adjustment' => [
                'id' => $model->id,
                'code' => $model->code(),
                'kind' => $model->kind->value,
                'kind_label' => $model->kind->label(),
                'reason' => $model->kind->reasons()[$model->reason] ?? $model->reason,
                'warehouse' => $model->warehouse?->name,
                'status' => $model->status,
                'notes' => $model->notes,
                'creator' => $model->creator?->name,
                'created_at' => $model->created_at?->toIso8601String(),
                'approver' => $model->approver?->name,
                'approved_at' => $model->approved_at?->toIso8601String(),
                'items' => $model->items->map(fn (InventoryAdjustmentItem $i) => [
                    'id' => $i->id,
                    'code' => $i->product?->code,
                    'name' => $i->product?->name,
                    'quantity' => $i->quantity,
                    'unit_cost' => $i->unit_cost,
                    'system_quantity' => $i->system_quantity,
                    'difference' => $i->difference,
                ]),
            ],
        ]);
    }

    public function approve(Request $request, int $adjustment): RedirectResponse
    {
        abort_unless($request->user()?->can('inventory.approve'), 403);
        $model = InventoryAdjustment::query()->findOrFail($adjustment);
        $this->adjustments->approve($this->user($request), $model);
        $this->toast("Ajuste {$model->code()} aprobado: el stock se actualizó.");

        return back();
    }

    public function cancel(Request $request, int $adjustment): RedirectResponse
    {
        abort_unless($request->user()?->can('inventory.adjust'), 403);
        $model = InventoryAdjustment::query()->findOrFail($adjustment);
        $this->adjustments->cancel($this->user($request), $model);
        $this->toast("Ajuste {$model->code()} anulado.");

        return back();
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    private function warehouseOptions(): array
    {
        return array_values(Warehouse::query()->with('establishment:id,cod_local,name')->where('is_active', true)->orderBy('name')->get()
            ->map(fn (Warehouse $w) => ['id' => $w->id, 'label' => "{$w->name} ({$w->establishment?->cod_local})"])->all());
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
